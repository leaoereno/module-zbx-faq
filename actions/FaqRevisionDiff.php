<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;

class FaqRevisionDiff extends CController {

    use FaqPermission;

    protected function init(): void {
        $this->disableCsrfValidation();
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'revisionid' => 'required|int32',
            'compareto'  => 'in prev,current',
        ]);
    }

    protected function checkPermissions(): bool {
        if ($this->getCurrentUserId() <= 0) {
            return false;
        }

        $revisionId = (int)$this->getInput('revisionid');
        $revision   = \DBfetch(\DBselect(
            'SELECT articleid FROM zbx_faq_revision WHERE revisionid=' . $revisionId
        ));
        if (!$revision) {
            return false;
        }

        return $this->isSuperAdmin() || $this->canReviewArticle((int)$revision['articleid']);
    }

    protected function doAction(): void {
        $revisionId = (int)$this->getInput('revisionid');
        $compareTo  = $this->getInput('compareto', 'prev');

        $revision = \DBfetch(\DBselect(
            'SELECT * FROM zbx_faq_revision WHERE revisionid=' . $revisionId
        ));
        if (!$revision) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        $articleId = (int)$revision['articleid'];
        $article   = \DBfetch(\DBselect(
            'SELECT title, content FROM zbx_faq_article WHERE articleid=' . $articleId
        ));

        $allRevs = [];
        $res = \DBselect(
            'SELECT revisionid, title, content, changed_at FROM zbx_faq_revision' .
            ' WHERE articleid=' . $articleId . ' ORDER BY changed_at ASC, revisionid ASC'
        );
        while ($r = \DBfetch($res)) {
            $allRevs[] = $r;
        }

        $idx = null;
        foreach ($allRevs as $i => $r) {
            if ((int)$r['revisionid'] === $revisionId) {
                $idx = $i;
                break;
            }
        }

        if ($compareTo === 'current' && $article) {
            $beforeTitle   = $revision['title'];
            $beforeContent = $revision['content'];
            $afterTitle    = $article['title'];
            $afterContent  = $article['content'];
            $afterLabel    = 'Versão atual';
        } else {
            $compareTo = 'prev';
            $prevRev   = ($idx !== null && $idx > 0) ? $allRevs[$idx - 1] : null;
            $beforeTitle   = $prevRev['title']   ?? '';
            $beforeContent = $prevRev['content'] ?? '';
            $afterTitle    = $revision['title'];
            $afterContent  = $revision['content'];
            $afterLabel    = 'Esta revisão';
        }

        $response = new CControllerResponseData([
            'articleid'    => $articleId,
            'revisionid'   => $revisionId,
            'compareto'    => $compareTo,
            'after_label'  => $afterLabel,
            'changed_at'   => (int)$revision['changed_at'],
            'title_diff'   => $this->lineDiff($beforeTitle, $afterTitle),
            'content_diff' => $this->lineDiff($beforeContent, $afterContent),
            'has_prev'     => $idx !== null && $idx > 0,
        ]);
        $response->setTitle(_('FAQ — Comparar revisão'));
        $this->setResponse($response);
    }
}
