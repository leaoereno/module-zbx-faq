<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

class FaqAdminRunbookSave extends CController {

    use FaqPermission;

    // CSRF habilitado: token gerado para 'zbx.faq.admin.runbook.save' em FaqAdmin::doAction().

    protected function checkInput(): bool {
        return $this->validateInput([
            'articleid' => 'required|int32',
            'tag_name'  => 'required|string',
            'tag_value' => 'string',
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->isSuperAdmin();
    }

    protected function doAction(): void {
        $articleId = (int)$this->getInput('articleid');
        $tagName   = trim($this->getInput('tag_name'));
        $tagValue  = trim($this->getInput('tag_value', ''));
        $userId    = $this->getCurrentUserId();
        $now       = time();
        $errorMsg  = null;

        DBstart();
        $ok = true;

        try {
            if ($tagName === '') {
                throw new \Exception('Nome da tag é obrigatório.');
            }

            $article = DBfetch(DBselect('SELECT articleid FROM zbx_faq_article WHERE articleid=' . $articleId));
            if (!$article) {
                throw new \Exception('Artigo não encontrado.');
            }

            $linkId = $this->nextId('zbx_faq_runbook_tag', 'runbook_tagid');
            DBexecute(
                'INSERT INTO zbx_faq_runbook_tag (runbook_tagid,articleid,tag_name,tag_value,created_by,created_at)' .
                ' VALUES (' . $linkId . ',' . $articleId . ',' .
                zbx_dbstr($tagName) . ',' .
                ($tagValue === '' ? 'NULL' : zbx_dbstr($tagValue)) . ',' .
                $userId . ',' . $now . ')'
            );
        } catch (\Exception $e) {
            $ok = false;
            $errorMsg = $e->getMessage();
        }

        DBend($ok);

        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode([
                'success' => $ok,
                'error'   => $ok ? null : ($errorMsg ?? 'Falha ao salvar vínculo.'),
            ])
        ]));
    }
}
