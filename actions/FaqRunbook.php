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

        $response = new CControllerResponseData([
            'articles' => $articles,
            'pairs'    => $pairs,
            'eventid'  => $eventId,
            'is_sa'    => $this->isSuperAdmin(),
        ]);
        $response->setTitle(_('FAQ — Runbooks'));
        $this->setResponse($response);
    }
}
