<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

/**
 * Importação em massa de artigos via CSV. Formato documentado em zbx.faq.admin.php
 * (seção "Importar CSV") e no README — colunas: title, content, content_type, categoria,
 * tags, grupos, status. Uma linha ruim não aborta o lote inteiro: cada linha é inserida em
 * sua própria transação, e erros são reportados por linha no retorno.
 *
 * CSRF habilitado (não chama disableCsrfValidation): só pode ser atingida via fetch() a
 * partir de zbx.faq.admin, que embute o token gerado para 'zbx.faq.admin.article.import'.
 */
class FaqAdminArticleImport extends CController {

    use FaqPermission;

    private const MAX_MB   = 5;
    private const MAX_ROWS = 1000;

    private const CONTENT_TYPE_MAP = [
        'texto' => 0, 'plain' => 0, 'txt' => 0,
        'markdown' => 1, 'md' => 1,
        'html' => 2,
    ];

    protected function checkInput(): bool {
        return $this->validateInput(['delimiter' => 'string']);
    }

    protected function checkPermissions(): bool {
        return $this->isSuperAdmin();
    }

    protected function doAction(): void {
        if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $this->fail('Nenhum arquivo CSV recebido.');
            return;
        }

        $fileSize = (int)$_FILES['csv_file']['size'];
        if ($fileSize > self::MAX_MB * 1024 * 1024) {
            $this->fail('Arquivo excede ' . self::MAX_MB . 'MB.');
            return;
        }

        $raw = file_get_contents($_FILES['csv_file']['tmp_name']);
        if ($raw === false || $raw === '') {
            $this->fail('Arquivo vazio ou ilegível.');
            return;
        }

        // Excel no Windows costuma exportar CSV em Windows-1252, não UTF-8 — sem isso,
        // acento vira caractere quebrado em vez de erro visível.
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $converted = @mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            if ($converted !== false) {
                $raw = $converted;
            }
        }
        // Remove BOM UTF-8, se presente.
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

        $delimiter = $this->getInput('delimiter', ',');
        if (!in_array($delimiter, [',', ';', "\t"], true)) {
            $delimiter = ',';
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $header = fgetcsv($stream, 0, $delimiter);
        if (!$header) {
            fclose($stream);
            $this->fail('Não foi possível ler o cabeçalho do CSV.');
            return;
        }

        $colIndex = [];
        foreach ($header as $i => $colName) {
            $colIndex[mb_strtolower(trim($colName))] = $i;
        }

        foreach (['title', 'content', 'categoria'] as $required) {
            if (!isset($colIndex[$required])) {
                fclose($stream);
                $this->fail("Coluna obrigatória ausente no CSV: \"{$required}\".");
                return;
            }
        }

        $categories = $this->loadCategoryNameMap();
        $groupMap   = $this->loadUserGroupNameMap();

        $created = 0;
        $errors  = [];
        $rowNum  = 1; // linha 1 = cabeçalho
        $userId  = $this->getCurrentUserId();

        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rowNum++;

            if ($rowNum - 1 > self::MAX_ROWS) {
                $errors[] = ['row' => $rowNum, 'message' => 'Limite de ' . self::MAX_ROWS . ' linhas por importação atingido — restante ignorado.'];
                break;
            }

            // fgetcsv devolve [null] pra linha totalmente vazia — pula sem contar como erro.
            if ($row === [null] || $row === ['']) {
                continue;
            }

            $get = function (string $col) use ($row, $colIndex): string {
                $i = $colIndex[$col] ?? null;
                return $i !== null && isset($row[$i]) ? trim((string)$row[$i]) : '';
            };

            $title    = $get('title');
            $content  = $get('content');
            $catName  = $get('categoria');

            if ($title === '' || $content === '') {
                $errors[] = ['row' => $rowNum, 'message' => 'title e content são obrigatórios.'];
                continue;
            }
            if (mb_strlen($title) > 500) {
                $errors[] = ['row' => $rowNum, 'message' => 'title excede 500 caracteres.'];
                continue;
            }

            $categoryId = $categories[mb_strtolower($catName)] ?? null;
            if ($categoryId === null) {
                $errors[] = ['row' => $rowNum, 'message' => "Categoria \"{$catName}\" não encontrada — crie-a antes de importar."];
                continue;
            }

            $contentTypeRaw = mb_strtolower($get('content_type'));
            $contentType    = self::CONTENT_TYPE_MAP[$contentTypeRaw] ?? 1;

            $tagNames = array_values(array_filter(array_map('trim', explode('|', $get('tags')))));

            $groupNames = array_values(array_filter(array_map('trim', explode('|', $get('grupos')))));
            $groupIds   = [];
            $badGroup   = null;
            foreach ($groupNames as $gName) {
                if (!isset($groupMap[mb_strtolower($gName)])) {
                    $badGroup = $gName;
                    break;
                }
                $groupIds[] = $groupMap[mb_strtolower($gName)];
            }
            if ($badGroup !== null) {
                $errors[] = ['row' => $rowNum, 'message' => "Grupo \"{$badGroup}\" não encontrado."];
                continue;
            }

            $statusRaw = mb_strtolower($get('status'));
            $publish   = in_array($statusRaw, ['publicado', 'published'], true);
            $now       = time();

            DBstart();
            $ok = true;
            try {
                $articleId = $this->nextId('zbx_faq_article', 'articleid');
                $sql = 'INSERT INTO zbx_faq_article' .
                    ' (articleid,categoryid,title,content,content_type,status,created_by,created_at,updated_by,updated_at';
                $vals = $articleId . ',' . $categoryId . ',' . zbx_dbstr($title) . ',' . zbx_dbstr($content) . ',' .
                    $contentType . ',' . ($publish ? 2 : 0) . ',' . $userId . ',' . $now . ',' . $userId . ',' . $now;
                if ($publish) {
                    $sql   .= ',published_by,published_at';
                    $vals  .= ',' . $userId . ',' . $now;
                }
                $sql .= ') VALUES (' . $vals . ')';
                DBexecute($sql);

                $this->applyTagsAndGroups($articleId, $tagNames, $groupIds ?: null);
            } catch (\Exception $e) {
                $ok = false;
                $errors[] = ['row' => $rowNum, 'message' => 'Falha ao salvar: ' . $e->getMessage()];
            }
            DBend($ok);

            if ($ok) {
                $created++;
            }
        }

        fclose($stream);

        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode([
                'success' => true,
                'created' => $created,
                'errors'  => $errors,
            ])
        ]));
    }

    private function fail(string $message): void {
        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode(['success' => false, 'error' => $message])
        ]));
    }

    /** @return array<string,int> nome da categoria (lowercase) => categoryid */
    private function loadCategoryNameMap(): array {
        $map = [];
        $res = DBselect('SELECT categoryid, name FROM zbx_faq_category');
        while ($row = DBfetch($res)) {
            $map[mb_strtolower($row['name'])] = (int)$row['categoryid'];
        }
        return $map;
    }

    /** @return array<string,int> nome do grupo (lowercase) => usrgrpid */
    private function loadUserGroupNameMap(): array {
        $map = [];
        $res = DBselect('SELECT usrgrpid, name FROM usrgrp');
        while ($row = DBfetch($res)) {
            $map[mb_strtolower($row['name'])] = (int)$row['usrgrpid'];
        }
        return $map;
    }
}
