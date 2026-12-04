<?php declare(strict_types = 1);

namespace Modules\ZbxFaqWidget\Actions;

use CControllerDashboardWidgetView;
use CControllerResponseData;

/**
 * Módulo separado de propósito (ver README): um widget de Dashboard precisa do seu
 * próprio manifest com "type": "widget", então não compartilha classes com
 * module-zbx-faq (FaqPermission etc.) — teria que existir mesmo se o módulo principal
 * estivesse desabilitado. A checagem de grupo de "Artigos mais acessados" é uma cópia
 * mínima, deliberada, da mesma regra de visibilidade de FaqArticles/FaqPermission.
 */
class WidgetView extends CControllerDashboardWidgetView {

    // Mesmos valores de Modules\ZbxFaqWidget\Includes\WidgetForm::MODE_* (CWidgetFieldSelect
    // exige chave inteira, não dá pra usar o namespace de Includes aqui sem acoplar os dois).
    private const MODE_TOP_ARTICLES  = 0;
    private const MODE_RUNBOOK_GAPS  = 1;
    private const MODE_SEARCH_MISSES = 2;

    protected function doAction(): void {
        $mode  = (int)($this->fields_values['mode'] ?? self::MODE_TOP_ARTICLES);
        $limit = max(1, (int)($this->fields_values['limit'] ?? 5));
        $isSA  = $this->getUserType() >= USER_TYPE_SUPER_ADMIN;

        $rows  = [];
        $error = null;

        if (!in_array($mode, [self::MODE_TOP_ARTICLES, self::MODE_RUNBOOK_GAPS, self::MODE_SEARCH_MISSES], true)) {
            $mode = self::MODE_TOP_ARTICLES;
        }

        if ($mode !== self::MODE_TOP_ARTICLES && !$isSA) {
            $error = _('Apenas SuperAdmin pode ver este conteúdo.');
        }
        elseif ($mode === self::MODE_RUNBOOK_GAPS) {
            $result = \DBselect(
                'SELECT tag_name, tag_value, COUNT(*) AS cnt FROM zbx_faq_runbook_miss' .
                ' GROUP BY tag_name, tag_value ORDER BY cnt DESC',
                $limit
            );
            while ($row = \DBfetch($result)) {
                $rows[] = [
                    'label' => $row['tag_name'] . ($row['tag_value'] !== null ? '=' . $row['tag_value'] : ''),
                    'count' => (int)$row['cnt'],
                ];
            }
        }
        elseif ($mode === self::MODE_SEARCH_MISSES) {
            $result = \DBselect(
                'SELECT query, COUNT(*) AS cnt FROM zbx_faq_search_miss' .
                ' GROUP BY query ORDER BY cnt DESC',
                $limit
            );
            while ($row = \DBfetch($result)) {
                $rows[] = ['label' => $row['query'], 'count' => (int)$row['cnt']];
            }
        }
        else {
            $where = 'a.status=2';
            if (!$isSA) {
                $userGroups = $this->getCurrentUserGroups();
                $where .= $userGroups
                    ? ' AND (NOT EXISTS (SELECT 1 FROM zbx_faq_article_group ag WHERE ag.articleid=a.articleid)' .
                      ' OR EXISTS (SELECT 1 FROM zbx_faq_article_group ag2 WHERE ag2.articleid=a.articleid AND ag2.usrgrpid IN (' .
                      implode(',', array_map('intval', $userGroups)) . ')))'
                    : ' AND NOT EXISTS (SELECT 1 FROM zbx_faq_article_group ag WHERE ag.articleid=a.articleid)';
            }

            $result = \DBselect(
                'SELECT a.articleid, a.title, a.views_count FROM zbx_faq_article a WHERE ' . $where .
                ' ORDER BY a.views_count DESC',
                $limit
            );
            while ($row = \DBfetch($result)) {
                $rows[] = [
                    'label'     => $row['title'],
                    'count'     => (int)$row['views_count'],
                    'articleid' => (int)$row['articleid'],
                ];
            }
        }

        $this->setResponse(new CControllerResponseData([
            'name'  => $this->getInput('name', $this->widget->getName()),
            'mode'  => $mode,
            'rows'  => $rows,
            'error' => $error,
            'user'  => ['debug_mode' => $this->getDebugMode()],
        ]));
    }

    private function getCurrentUserGroups(): array {
        $userId = (int)\CWebUser::$data['userid'];
        $result = \DBselect('SELECT usrgrpid FROM users_groups WHERE userid=' . $userId);
        $groups = [];
        while ($row = \DBfetch($result)) {
            $groups[] = (int)$row['usrgrpid'];
        }
        return $groups;
    }
}
