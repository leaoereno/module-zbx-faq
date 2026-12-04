<?php declare(strict_types = 1);

namespace Modules\ZbxFaq\Actions;

trait FaqPermission {

    protected function getCurrentUserId(): int {
        return (int)\CWebUser::$data['userid'];
    }

    /**
     * Token CSRF para uma action específica, para views que fazem fetch() manual em vez de
     * <form> nativo do Zabbix (que embutiria o campo automaticamente). O valor é determinístico
     * a partir do secret da sessão + nome da action (CCsrfTokenHelper::get), então pode ser
     * gerado em qualquer página desde que o usuário já esteja autenticado.
     */
    protected function csrfToken(string $action): string {
        return \CCsrfTokenHelper::get($action);
    }

    protected function getCurrentUserType(): int {
        // getUserType() já resolve isso a partir da sessão, sem query — não reimplementar via SQL.
        return $this->getUserType();
    }

    protected function isSuperAdmin(): bool {
        return $this->getCurrentUserType() === USER_TYPE_SUPER_ADMIN;
    }

    protected function isAdminOrAbove(): bool {
        return $this->getCurrentUserType() >= USER_TYPE_ZABBIX_ADMIN;
    }

    protected function getCurrentUserGroups(): array {
        $result = DBselect('SELECT usrgrpid FROM users_groups WHERE userid=' . $this->getCurrentUserId());
        $groups = [];
        while ($row = DBfetch($result)) { $groups[] = (int)$row['usrgrpid']; }
        return $groups;
    }

    protected function canViewArticle(int $articleId): bool {
        if ($this->isSuperAdmin()) return true;
        $cnt = DBfetch(DBselect('SELECT COUNT(*) AS cnt FROM zbx_faq_article_group WHERE articleid=' . $articleId));
        if ((int)$cnt['cnt'] === 0) return true;
        $row = DBfetch(DBselect(
            'SELECT ag.article_groupid FROM zbx_faq_article_group ag' .
            ' JOIN users_groups ug ON ug.usrgrpid=ag.usrgrpid' .
            ' WHERE ag.articleid=' . $articleId . ' AND ug.userid=' . $this->getCurrentUserId()
        ));
        return (bool)$row;
    }

    protected function canReviewArticle(int $articleId): bool {
        if ($this->isSuperAdmin()) return true;
        if (!$this->isAdminOrAbove()) return false;
        $cnt = DBfetch(DBselect('SELECT COUNT(*) AS cnt FROM zbx_faq_article_group WHERE articleid=' . $articleId));
        if ((int)$cnt['cnt'] === 0) return true;
        $userGroups = $this->getCurrentUserGroups();
        if (!$userGroups) return false;
        $row = DBfetch(DBselect(
            'SELECT ag.article_groupid FROM zbx_faq_article_group ag' .
            ' WHERE ag.articleid=' . $articleId . ' AND ag.usrgrpid IN (' . implode(',', $userGroups) . ')'
        ));
        return (bool)$row;
    }

    /**
     * Pode visualizar/baixar as mídias de um artigo? Mesmo critério de FaqView::doAction():
     * SuperAdmin sempre; autor sempre (mesmo rascunho); Admin com permissão de revisão no
     * grupo do artigo; qualquer usuário autenticado se o artigo estiver publicado e visível
     * para ele (canViewArticle).
     */
    protected function canServeArticleMedia(int $articleId): bool {
        if ($this->isSuperAdmin()) return true;

        $article = DBfetch(DBselect('SELECT created_by, status FROM zbx_faq_article WHERE articleid=' . $articleId));
        if (!$article) return false;

        if ((int)$article['created_by'] === $this->getCurrentUserId()) return true;
        if ($this->isAdminOrAbove() && $this->canReviewArticle($articleId)) return true;

        return (int)$article['status'] === 2 && $this->canViewArticle($articleId);
    }

    /**
     * Pode anexar/remover mídia de um artigo? Mais restrito que canServeArticleMedia:
     * apenas SuperAdmin, o autor, ou um revisor com permissão sobre o grupo do artigo.
     * Evita que qualquer usuário autenticado faça upload/delete em artigo de terceiros
     * só adivinhando o articleid/mediaid (IDOR).
     */
    protected function canModifyArticleMedia(int $articleId): bool {
        if ($this->isSuperAdmin()) return true;

        $article = DBfetch(DBselect('SELECT created_by FROM zbx_faq_article WHERE articleid=' . $articleId));
        if (!$article) return false;

        if ((int)$article['created_by'] === $this->getCurrentUserId()) return true;

        return $this->isAdminOrAbove() && $this->canReviewArticle($articleId);
    }

    /**
     * Sanitiza HTML de artigos (content_type=2) antes de renderizar: remove tags fora da
     * whitelist (strip_tags, que NÃO remove atributos) e, via DOMDocument, remove todo
     * atributo que não seja href/src/alt/title/class/open — eliminando on*="" e similares — além
     * de bloquear esquemas perigosos (javascript:, data:, vbscript:, file:) em href/src.
     * <style>/<details>/<summary> são permitidos (artigos vêm só de autores/revisores
     * internos, não de usuário anônimo); o conteúdo de <style> ainda passa por um filtro
     * de padrões perigosos (url(javascript:...), @import, expression()).
     */
    protected function sanitizeFaqHtml(string $html): string {
        $allowedTags  = ['h1','h2','h3','h4','p','strong','em','ul','ol','li','a','br','hr',
            'table','thead','tbody','tr','th','td','code','pre','blockquote','img','span','div',
            'style','details','summary'];
        $allowedAttrs = ['href', 'src', 'alt', 'title', 'class', 'open'];

        $html = strip_tags($html, '<' . implode('><', $allowedTags) . '>');
        if (trim($html) === '') {
            return '';
        }

        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="utf-8"?><div id="faq-sanitize-root">' . $html . '</div>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();

        $root = $doc->getElementById('faq-sanitize-root');
        if (!$root) {
            return '';
        }

        $xpath = new \DOMXPath($doc);
        foreach ($xpath->query('.//*', $root) as $el) {
            /** @var \DOMElement $el */
            foreach (iterator_to_array($el->attributes ?? []) as $attr) {
                $name   = strtolower($attr->name);
                $remove = !in_array($name, $allowedAttrs, true);
                if (!$remove && in_array($name, ['href', 'src'], true)
                        && preg_match('/^\s*(javascript|data|vbscript|file)\s*:/i', $attr->value)) {
                    $remove = true;
                }
                if ($remove) {
                    $el->removeAttribute($attr->name);
                }
            }

            if (strtolower($el->nodeName) === 'style') {
                $css = $el->textContent;
                if (preg_match('/(javascript|vbscript)\s*:|@import|expression\s*\(/i', $css)) {
                    $el->nodeValue = '';
                }
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    protected function nextId(string $table, string $field): int {
        $row = DBfetch(DBselect('SELECT MAX(' . $field . ') AS maxid FROM ' . $table));
        return $row ? (int)$row['maxid'] + 1 : 1;
    }

    // ── Notificações ──────────────────────────────────────────────────────

    protected function sendFaqNotification(int $toUserId, string $subject, string $message, string $icon = '📋', string $color = '#c44b4b'): void {
        try {
            $mt = DBfetch(DBselect(
                "SELECT mediatypeid FROM media_type WHERE name='FAQ Notifications' AND status=0"
            ));
            if (!$mt) return;

            $mediatypeId = (int)$mt['mediatypeid'];
            $media = DBfetch(DBselect(
                'SELECT sendto FROM media WHERE userid=' . $toUserId .
                ' AND mediatypeid=' . $mediatypeId . ' AND active=0'
            ));
            if (!$media) return;

            $htmlBody = $this->buildEmailHtml($subject, $message, $icon, $color);

            $uid       = uniqid('faqm_', true);
            $emlFile   = sys_get_temp_dir() . '/' . $uid . '.eml';
            $subjectB64 = '=?UTF-8?B?' . base64_encode(mb_substr($subject, 0, 255)) . '?=';

            $eml  = 'From: FAQ Zabbix NOC <rafaelereno@gmail.com>' . "\r\n";
            $eml .= 'To: ' . $media['sendto'] . "\r\n";
            $eml .= 'Subject: ' . $subjectB64 . "\r\n";
            $eml .= 'MIME-Version: 1.0' . "\r\n";
            $eml .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";
            $eml .= 'Content-Transfer-Encoding: base64' . "\r\n";
            $eml .= "\r\n";
            $eml .= chunk_split(base64_encode($htmlBody));

            file_put_contents($emlFile, $eml);

            $cmd = 'curl -s --url "smtp://192.168.0.150:25"'
                . ' --mail-from "rafaelereno@gmail.com"'
                . ' --mail-rcpt ' . escapeshellarg($media['sendto'])
                . ' --upload-file ' . escapeshellarg($emlFile)
                . ' 2>&1';

            exec($cmd);
            @unlink($emlFile);


        }
        catch (\Exception $e) {
            error_log('FAQ Notification error: ' . $e->getMessage());
        }
    }

    private function buildEmailHtml(string $subject, string $message, string $icon, string $color): string {
        $msgHtml     = nl2br(htmlspecialchars($message, ENT_QUOTES));
        $subjectHtml = htmlspecialchars($subject, ENT_QUOTES);
        $colorHtml   = htmlspecialchars($color, ENT_QUOTES);
        return '<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . $subjectHtml . '</title></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,Helvetica,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:40px 0">
  <tr><td align="center">
    <table width="580" cellpadding="0" cellspacing="0"
           style="background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.12)">
      <tr>
        <td style="background:' . $colorHtml . ';padding:28px 36px;text-align:center">
          <div style="font-size:48px;line-height:1;margin-bottom:12px">' . $icon . '</div>
          <h1 style="margin:0;color:#fff;font-size:18px;font-weight:700">' . $subjectHtml . '</h1>
        </td>
      </tr>
      <tr>
        <td style="padding:32px 36px">
          <p style="margin:0;color:#444;font-size:15px;line-height:1.7">' . $msgHtml . '</p>
        </td>
      </tr>
      <tr><td style="padding:0 36px"><hr style="border:none;border-top:1px solid #ececec;margin:0"></td></tr>
      <tr>
        <td style="padding:20px 36px;background:#fafafa;text-align:center">
          <p style="margin:0;color:#aaa;font-size:12px;line-height:1.5">
            Notifica&ccedil;&atilde;o autom&aacute;tica do m&oacute;dulo <strong style="color:#888">FAQ</strong> &mdash; Zabbix NOC<br>
            N&atilde;o responda este e-mail.
          </p>
        </td>
      </tr>
    </table>
    <p style="margin:16px 0 0;color:#bbb;font-size:11px">Zabbix 7.0 &bull; FAQ Module v2.1.0</p>
  </td></tr>
</table>
</body>
</html>';
    }

    protected function notifyArticleAuthor(int $articleId, string $subject, string $message, string $icon = '📋', string $color = '#c44b4b'): void {
        $article = DBfetch(DBselect('SELECT created_by FROM zbx_faq_article WHERE articleid=' . $articleId));
        if ($article) {
            $this->sendFaqNotification((int)$article['created_by'], $subject, $message, $icon, $color);
        }
    }

    protected function notifyArticleAdmins(int $articleId, string $subject, string $message, string $icon = '📋', string $color = '#c44b4b'): void {
        $grpRes = DBselect('SELECT usrgrpid FROM zbx_faq_article_group WHERE articleid=' . $articleId);
        $groups = [];
        while ($g = DBfetch($grpRes)) { $groups[] = (int)$g['usrgrpid']; }
        if (!$groups) return;
        $userRes = DBselect(
            'SELECT DISTINCT ug.userid FROM users_groups ug' .
            ' JOIN users u ON u.userid=ug.userid JOIN role r ON r.roleid=u.roleid' .
            ' WHERE ug.usrgrpid IN (' . implode(',', $groups) . ') AND r.type >= 2'
        );
        while ($u = DBfetch($userRes)) {
            $this->sendFaqNotification((int)$u['userid'], $subject, $message, $icon, $color);
        }
    }

    // ── Helpers de categoria ──────────────────────────────────────────────

    protected function buildCategoryTree(int $parentId = 0, int $depth = 0): array {
        $result = DBselect(
            'SELECT categoryid, name, parent_id FROM zbx_faq_category WHERE ' .
            ($parentId === 0 ? 'parent_id IS NULL' : 'parent_id=' . $parentId) .
            ' ORDER BY sort_order, name'
        );
        $nodes = [];
        while ($row = DBfetch($result)) {
            $row['depth']    = $depth;
            $row['children'] = $this->buildCategoryTree((int)$row['categoryid'], $depth + 1);
            $nodes[] = $row;
        }
        return $nodes;
    }

    protected function flatCategoryTree(int $excludeId = 0, int $parentId = 0, int $depth = 0): array {
        $result = DBselect(
            'SELECT categoryid, name FROM zbx_faq_category WHERE ' .
            ($parentId === 0 ? 'parent_id IS NULL' : 'parent_id=' . $parentId) .
            ' ORDER BY sort_order, name'
        );
        $flat = [];
        while ($row = DBfetch($result)) {
            if ($excludeId > 0 && (int)$row['categoryid'] === $excludeId) continue;
            $row['depth'] = $depth;
            $row['label'] = str_repeat('— ', $depth) . $row['name'];
            $flat[] = $row;
            foreach ($this->flatCategoryTree($excludeId, (int)$row['categoryid'], $depth + 1) as $child) {
                $flat[] = $child;
            }
        }
        return $flat;
    }

    protected function getCategoryAndDescendants(int $rootId): array {
        $all = []; $seen = []; $queue = [$rootId];
        while ($queue) {
            $current = array_shift($queue);
            if (isset($seen[$current])) continue; // evita loop infinito se houver ciclo no dado existente
            $seen[$current] = true;
            $all[] = $current;
            $childRes = DBselect('SELECT categoryid FROM zbx_faq_category WHERE parent_id=' . $current);
            while ($c = DBfetch($childRes)) { $queue[] = (int)$c['categoryid']; }
        }
        return $all ?: [0];
    }

    protected function getArticleTags(int $articleId): array {
        $res = DBselect(
            'SELECT t.name FROM zbx_faq_tag t JOIN zbx_faq_article_tag at2 ON at2.tagid=t.tagid' .
            ' WHERE at2.articleid=' . $articleId . ' ORDER BY t.name'
        );
        $tags = [];
        while ($row = DBfetch($res)) { $tags[] = $row['name']; }
        return $tags;
    }

    /**
     * Busca as tags de vários artigos em uma única query (evita N+1 em listagens).
     * Retorna um mapa articleid => string[] de nomes de tag.
     */
    protected function getTagsForArticles(array $articleIds): array {
        $ids = array_values(array_unique(array_map('intval', $articleIds)));
        if (!$ids) return [];

        $res = DBselect(
            'SELECT at2.articleid, t.name FROM zbx_faq_article_tag at2' .
            ' JOIN zbx_faq_tag t ON t.tagid=at2.tagid' .
            ' WHERE at2.articleid IN (' . implode(',', $ids) . ')' .
            ' ORDER BY t.name'
        );
        $map = [];
        while ($row = DBfetch($res)) {
            $map[(int)$row['articleid']][] = $row['name'];
        }
        return $map;
    }

    /**
     * zbx_faq_revision guarda o conteúdo completo do artigo em cada edição/transição de
     * status, sem limite — em artigos com muitas edições isso cresce sem parar. Mantém só
     * as $keep revisões mais recentes de um artigo, chamado depois de cada INSERT novo.
     */
    protected function pruneOldRevisions(int $articleId, int $keep = 30): void {
        $toKeep = [];
        $res = DBselect(
            'SELECT revisionid FROM zbx_faq_revision WHERE articleid=' . $articleId .
            ' ORDER BY changed_at DESC, revisionid DESC',
            $keep
        );
        while ($row = DBfetch($res)) {
            $toKeep[] = (int)$row['revisionid'];
        }
        if (count($toKeep) < $keep) {
            return; // ainda não atingiu o limite, nada a podar
        }
        DBexecute(
            'DELETE FROM zbx_faq_revision WHERE articleid=' . $articleId .
            ' AND revisionid NOT IN (' . implode(',', $toKeep) . ')'
        );
    }

    /**
     * Converte um texto de busca livre em uma query de boolean mode para MATCH...AGAINST:
     * cada palavra fica obrigatória (+) e com wildcard de prefixo (*), removendo os
     * operadores especiais do boolean mode para não deixar o usuário "injetar" sintaxe
     * (+-*()<>~"@). Retorna string vazia se não houver termo aproveitável (ex. só palavras
     * de 1 caractere), sinalizando ao chamador para pular a tentativa de fulltext.
     */
    protected function toFulltextBooleanQuery(string $search): string {
        $words = preg_split('/\s+/', trim($search));
        $terms = [];
        foreach ($words as $word) {
            $word = preg_replace('/[+\-*()<>~"@]/', '', $word);
            $word = trim($word);
            if ($word === '' || mb_strlen($word) < 2) continue;
            $terms[] = '+' . $word . '*';
        }
        return implode(' ', $terms);
    }

    /**
     * Diff de linhas (LCS clássico, O(n*m)) entre duas strings, pra tela de "comparar
     * revisão". Retorna lista de ['type' => 'same'|'add'|'del', 'line' => string]. Textos
     * muito grandes (soma de linhas > 1500) usam um fallback O(1) em memória — sem LCS,
     * marca tudo como removido+adicionado — pra não estourar memória/tempo com um artigo
     * colado de uma vez só.
     */
    protected function lineDiff(string $before, string $after): array {
        // explode('') devolve [''] (1 elemento vazio) em vez de 0 — sem isso, comparar com
        // uma revisão/conteúdo vazio mostra uma linha vazia falsa marcada como removida/add.
        $a = $before === '' ? [] : explode("\n", $before);
        $b = $after === ''  ? [] : explode("\n", $after);
        $n = count($a);
        $m = count($b);

        if ($n + $m > 1500) {
            $result = [];
            foreach ($a as $line) { $result[] = ['type' => 'del', 'line' => $line]; }
            foreach ($b as $line) { $result[] = ['type' => 'add', 'line' => $line]; }
            return $result;
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = ($a[$i] === $b[$j])
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $result = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $result[] = ['type' => 'same', 'line' => $a[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $result[] = ['type' => 'del', 'line' => $a[$i]];
                $i++;
            } else {
                $result[] = ['type' => 'add', 'line' => $b[$j]];
                $j++;
            }
        }
        while ($i < $n) { $result[] = ['type' => 'del', 'line' => $a[$i]]; $i++; }
        while ($j < $m) { $result[] = ['type' => 'add', 'line' => $b[$j]]; $j++; }

        return $result;
    }

    protected function statusLabel(int $status): string {
        return [0=>'Rascunho',1=>'Em Revisão',2=>'Publicado',3=>'Arquivado',4=>'Rejeitado'][$status] ?? '?';
    }

    protected function saveTagsAndGroups(int $articleId): void {
        $tags     = (array)$this->getInput('tags', []);
        $groupIds = array_map('intval', (array)$this->getInput('groups', []));

        $this->applyTagsAndGroups($articleId, $tags, $this->hasInput('groups') ? $groupIds : null);
    }

    /**
     * Substitui as tags e (se $groupIds não for null) os grupos de um artigo. Usado tanto
     * pelo fluxo normal de edição (saveTagsAndGroups, acima) quanto pela importação em
     * massa — que não tem $this->getInput('tags'/'groups') porque os valores vêm de uma
     * linha de CSV, não do corpo do POST.
     *
     * @param string[]   $tagNames  Nomes de tag; cria a tag se ainda não existir.
     * @param int[]|null $groupIds  usrgrpid; null preserva os grupos já atribuídos.
     */
    protected function applyTagsAndGroups(int $articleId, array $tagNames, ?array $groupIds): void {
        DBexecute('DELETE FROM zbx_faq_article_tag WHERE articleid=' . $articleId);
        foreach ($tagNames as $tagName) {
            $tagName = trim((string)$tagName);
            if ($tagName === '') continue;
            $tagRow = DBfetch(DBselect('SELECT tagid FROM zbx_faq_tag WHERE name=' . zbx_dbstr($tagName)));
            if ($tagRow) {
                $tagId = (int)$tagRow['tagid'];
            } else {
                $tagId = $this->nextId('zbx_faq_tag', 'tagid');
                DBexecute('INSERT INTO zbx_faq_tag (tagid,name) VALUES (' . $tagId . ',' . zbx_dbstr($tagName) . ')');
            }
            $atId = $this->nextId('zbx_faq_article_tag', 'article_tagid');
            DBexecute('INSERT INTO zbx_faq_article_tag (article_tagid,articleid,tagid) VALUES (' . $atId . ',' . $articleId . ',' . $tagId . ')');
        }

        if ($groupIds === null) {
            return; // Preserva grupos existentes
        }

        DBexecute('DELETE FROM zbx_faq_article_group WHERE articleid=' . $articleId);
        foreach ($groupIds as $gid) {
            if ($gid <= 0) continue;
            $agId = $this->nextId('zbx_faq_article_group', 'article_groupid');
            DBexecute('INSERT INTO zbx_faq_article_group (article_groupid,articleid,usrgrpid) VALUES (' . $agId . ',' . $articleId . ',' . $gid . ')');
        }
    }
}
