<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

class FaqRunbook extends CController {

    use FaqPermission;

    protected function init(): void {
        $this->disableCsrfValidation();
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'eventid' => 'int32',
            'tag'     => 'string',
            'value'   => 'string',
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getCurrentUserId() > 0;
    }

    protected function doAction(): void {
        $eventId = (int)$this->getInput('eventid', 0);
        $tag     = trim($this->getInput('tag', ''));
        $value   = trim($this->getInput('value', ''));

        // Vindo do menu de evento (Monitoring → Problems → script "FAQ: Ver Runbooks"),
        // casa por todas as tags do evento; vindo do link manual de preview (admin
        // cadastrando um vínculo), casa só pelo par tag/value informado.
        $pairs = [];
        if ($eventId > 0) {
            $result = DBselect('SELECT tag, value FROM event_tag WHERE eventid=' . $eventId);
            while ($row = DBfetch($result)) {
                $pairs[] = ['tag' => $row['tag'], 'value' => $row['value']];
            }
        } elseif ($tag !== '') {
            $pairs[] = ['tag' => $tag, 'value' => $value];
        }

        $articles = [];

        if ($pairs) {
            $conditions = [];
            foreach ($pairs as $pair) {
                // tag_value IS NULL no vínculo = casa com a tag independente do valor.
                $conditions[] = '(rt.tag_name=' . zbx_dbstr($pair['tag']) .
                    ' AND (rt.tag_value IS NULL OR rt.tag_value=' . zbx_dbstr($pair['value']) . '))';
            }

            $result = DBselect(
                'SELECT DISTINCT a.articleid, a.title, c.name AS category_name' .
                ' FROM zbx_faq_runbook_tag rt' .
                ' JOIN zbx_faq_article a ON a.articleid=rt.articleid' .
                ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
                ' WHERE a.status=2 AND (' . implode(' OR ', $conditions) . ')' .
                ' ORDER BY a.title'
            );

            while ($row = DBfetch($result)) {
                if ($this->canViewArticle((int)$row['articleid'])) {
                    $articles[] = $row;
                }
            }
        }

        // Nenhum runbook achado pra um evento de verdade (não pro preview manual do
        // admin) = lacuna de documentação — registra pra Administração → Lacunas.
        if ($eventId > 0 && $pairs && !$articles) {
            $this->logRunbookMiss($pairs, $eventId);
        }

        // "Isso ajudou?" só faz sentido vindo de um evento real — contagens atuais +
        // o voto do próprio usuário, pra já renderizar o estado certo sem round-trip.
        $feedback = $eventId > 0 && $articles
            ? $this->getFeedbackSummary(array_column($articles, 'articleid'), $eventId)
            : [];

        $response = new CControllerResponseData([
            'articles' => $articles,
            'pairs'    => $pairs,
            'eventid'  => $eventId,
            'is_sa'    => $this->isSuperAdmin(),
            'feedback' => $feedback,
            'csrf'     => ['feedback' => $this->csrfToken('zbx.faq.runbook.feedback')],
        ]);
        $response->setTitle(_('FAQ — Runbooks'));
        $this->setResponse($response);
    }

    /**
     * Best-effort — nunca derruba a página de runbooks se falhar. Cada par é
     * verdadeiramente "sem runbook": a query acima já casou por OR entre todos eles e
     * não achou nenhum artigo, então nenhum par individual tem vínculo.
     */
    private function logRunbookMiss(array $pairs, int $eventId): void {
        try {
            $userId = $this->getCurrentUserId();
            $now    = time();
            foreach ($pairs as $pair) {
                $missId = $this->nextId('zbx_faq_runbook_miss', 'missid');
                DBexecute(
                    'INSERT INTO zbx_faq_runbook_miss (missid, tag_name, tag_value, eventid, userid, searched_at) VALUES (' .
                    $missId . ',' . zbx_dbstr(mb_substr($pair['tag'], 0, 255)) . ',' .
                    ($pair['value'] !== '' ? zbx_dbstr(mb_substr($pair['value'], 0, 255)) : 'NULL') . ',' .
                    $eventId . ',' . $userId . ',' . $now . ')'
                );
            }
        }
        catch (\Throwable $e) {
            // best-effort, ver docblock
        }
    }

    /**
     * @return array<int, array{helpful: int, unhelpful: int, my_vote: ?int}>
     */
    private function getFeedbackSummary(array $articleIds, int $eventId): array {
        $ids = array_values(array_unique(array_map('intval', $articleIds)));
        if (!$ids) {
            return [];
        }

        $summary = [];
        foreach ($ids as $id) {
            $summary[$id] = ['helpful' => 0, 'unhelpful' => 0, 'my_vote' => null];
        }

        $result = DBselect(
            'SELECT articleid, helpful, COUNT(*) AS cnt FROM zbx_faq_runbook_feedback' .
            ' WHERE articleid IN (' . implode(',', $ids) . ') AND eventid=' . $eventId .
            ' GROUP BY articleid, helpful'
        );
        while ($row = DBfetch($result)) {
            $summary[(int)$row['articleid']][(int)$row['helpful'] === 1 ? 'helpful' : 'unhelpful'] = (int)$row['cnt'];
        }

        $userId = $this->getCurrentUserId();
        $myVotes = DBselect(
            'SELECT articleid, helpful FROM zbx_faq_runbook_feedback' .
            ' WHERE articleid IN (' . implode(',', $ids) . ') AND eventid=' . $eventId . ' AND userid=' . $userId
        );
        while ($row = DBfetch($myVotes)) {
            $summary[(int)$row['articleid']]['my_vote'] = (int)$row['helpful'];
        }

        return $summary;
    }
}
