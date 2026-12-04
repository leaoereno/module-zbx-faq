<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

class FaqAdminArticleMarkReviewed extends CController {

    use FaqPermission;

    // CSRF habilitado: token gerado para 'zbx.faq.admin.article.markreviewed' em FaqAdmin::doAction().

    protected function checkInput(): bool {
        return $this->validateInput(['articleid' => 'required|int32']);
    }

    protected function checkPermissions(): bool {
        return $this->isAdminOrAbove();
    }

    protected function doAction(): void {
        $articleId = (int)$this->getInput('articleid');
        $userId    = $this->getCurrentUserId();
        $now       = time();
        $ok        = true;
        $errorMsg  = null;

        $article = DBfetch(DBselect('SELECT * FROM zbx_faq_article WHERE articleid=' . $articleId));
        if (!$article) {
            $this->setResponse(new CControllerResponseData([
                'main_block' => json_encode(['success' => false, 'error' => 'Artigo não encontrado.'])
            ]));
            return;
        }

        // Mesma regra de escopo da revisão normal: Super Admin vê tudo, Admin só do
        // próprio grupo (canReviewArticle já cobre isSuperAdmin() internamente).
        if (!$this->canReviewArticle($articleId)) {
            $this->setResponse(new CControllerResponseData([
                'main_block' => json_encode(['success' => false, 'error' => 'Sem permissão.'])
            ]));
            return;
        }

        DBstart();

        try {
            DBexecute(
                'UPDATE zbx_faq_article SET reviewed_at=' . $now . ', stale_notified_at=NULL' .
                ' WHERE articleid=' . $articleId
            );

            $status = (int)$article['status'];
            $revId  = $this->nextId('zbx_faq_revision', 'revisionid');
            DBexecute(
                'INSERT INTO zbx_faq_revision (revisionid,articleid,title,content,content_type,status_from,status_to,changed_by,changed_at,note)' .
                ' VALUES (' . $revId . ',' . $articleId . ',' .
                zbx_dbstr($article['title']) . ',' . zbx_dbstr($article['content']) . ',' .
                (int)$article['content_type'] . ',' . $status . ',' . $status . ',' .
                $userId . ',' . $now . ',' . zbx_dbstr('Revisão confirmada sem alterações') . ')'
            );
            $this->pruneOldRevisions($articleId);
        } catch (\Exception $e) {
            $ok = false;
            $errorMsg = $e->getMessage();
        }

        DBend($ok);

        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode([
                'success' => $ok,
                'error'   => $ok ? null : ($errorMsg ?? 'Falha ao confirmar revisão.'),
            ])
        ]));
    }
}
