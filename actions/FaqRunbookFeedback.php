<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

/**
 * NOTA: 'eventid' é obrigatório de propósito — feedback só existe no contexto de um
 * evento real (ver FaqRunbook::doAction()), o que também evita o caso de UNIQUE KEY
 * com NULL em uq_faq_rb_fb (MariaDB trata múltiplos NULL como distintos, o que
 * quebraria o upsert).
 */
class FaqRunbookFeedback extends CController {

    use FaqPermission;

    // CSRF habilitado: token gerado para 'zbx.faq.runbook.feedback' em FaqRunbook::doAction().

    protected function checkInput(): bool {
        return $this->validateInput([
            'articleid' => 'required|int32',
            'eventid'   => 'required|int32',
            'helpful'   => 'required|in 0,1',
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getCurrentUserId() > 0;
    }

    protected function doAction(): void {
        $articleId = (int)$this->getInput('articleid');
        $eventId   = (int)$this->getInput('eventid');
        $helpful   = (int)$this->getInput('helpful');
        $userId    = $this->getCurrentUserId();
        $now       = time();
        $ok        = true;
        $errorMsg  = null;

        DBstart();

        try {
            $feedbackId = $this->nextId('zbx_faq_runbook_feedback', 'feedbackid');
            DBexecute(
                'INSERT INTO zbx_faq_runbook_feedback (feedbackid, articleid, eventid, userid, helpful, created_at)' .
                ' VALUES (' . $feedbackId . ',' . $articleId . ',' . $eventId . ',' . $userId . ',' . $helpful . ',' . $now . ')' .
                ' ON DUPLICATE KEY UPDATE helpful=' . $helpful . ', created_at=' . $now
            );
        }
        catch (\Exception $e) {
            $ok = false;
            $errorMsg = $e->getMessage();
        }

        DBend($ok);

        $helpfulCount = 0;
        $unhelpfulCount = 0;

        if ($ok) {
            $result = DBselect(
                'SELECT helpful, COUNT(*) AS cnt FROM zbx_faq_runbook_feedback' .
                ' WHERE articleid=' . $articleId . ' AND eventid=' . $eventId . ' GROUP BY helpful'
            );
            while ($row = DBfetch($result)) {
                if ((int)$row['helpful'] === 1) {
                    $helpfulCount = (int)$row['cnt'];
                } else {
                    $unhelpfulCount = (int)$row['cnt'];
                }
            }
        }

        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode([
                'success'   => $ok,
                'error'     => $ok ? null : ($errorMsg ?? 'Falha ao registrar feedback.'),
                'helpful'   => $helpfulCount,
                'unhelpful' => $unhelpfulCount,
            ])
        ]));
    }
}
