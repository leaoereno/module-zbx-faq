<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

class FaqAdmin extends CController {

    use FaqPermission;

    // Dias sem confirmação de revisão até um artigo publicado ser marcado "desatualizado"
    // nas listagens — mesmo limiar usado por scripts/faq_maintenance.php (--stale-days).
    private const STALE_DAYS = 180;

    protected function init(): void {
        $this->disableCsrfValidation();
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'tab'  => 'in categories,articles,tags,notifications,runbooks,searches,runbook_gaps',
            'page' => 'ge 1',
        ]);
    }

    protected function checkPermissions(): bool {
        // Administração é SuperAdmin-only (ver README) — Admin comum nem vê o menu;
        // reforçar aqui evita acesso direto via URL fora do escopo de grupo.
        return $this->isSuperAdmin();
    }

    protected function doAction(): void {
        $isSA = $this->isSuperAdmin();
        $tab  = $this->getInput('tab', 'categories');
        $page = max(1, (int)$this->getInput('page', 1));

        // Categorias
        $categories = $this->buildCategoryTree();

        // Todos os artigos (paginados)
        $limit  = 30;
        $offset = ($page - 1) * $limit;

        // Admin vê artigos dos seus grupos; SA vê todos
        $where = '1=1';
        if (!$isSA) {
            $userGroups = $this->getCurrentUserGroups();
            if ($userGroups) {
                $groupList = implode(',', array_map('intval', $userGroups));
                $where = '(NOT EXISTS (SELECT 1 FROM zbx_faq_article_group ag WHERE ag.articleid=a.articleid)' .
                         ' OR EXISTS (SELECT 1 FROM zbx_faq_article_group ag2 WHERE ag2.articleid=a.articleid AND ag2.usrgrpid IN (' . $groupList . ')))';
            }
        }

        $totalRow = DBfetch(DBselect('SELECT COUNT(*) AS cnt FROM zbx_faq_article a WHERE ' . $where));
        $total    = (int)$totalRow['cnt'];

        $result = DBselect(
            'SELECT a.articleid, a.title, a.status, a.content_type,' .
            ' a.created_at, a.updated_at, a.views_count, a.published_at, a.reviewed_at,' .
            ' c.name AS category_name,' .
            ' u.name AS author_name, u.surname AS author_surname' .
            ' FROM zbx_faq_article a' .
            ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
            ' LEFT JOIN users u ON u.userid=a.created_by' .
            ' WHERE ' . $where . ' ORDER BY a.updated_at DESC',
            $limit, $offset
        );

        // "Desatualizado" = publicado e sem confirmação de revisão (reviewed_at,
        // ou published_at antes dela existir) há mais de STALE_DAYS.
        $staleCutoff = time() - self::STALE_DAYS * 86400;

        $articles = [];
        while ($row = DBfetch($result)) {
            $row['status_label'] = $this->statusLabel((int)$row['status']);
            $lastReviewed = (int)($row['reviewed_at'] ?: $row['published_at'] ?: 0);
            $row['is_stale'] = (int)$row['status'] === 2 && $lastReviewed > 0 && $lastReviewed < $staleCutoff;
            $articles[] = $row;
        }

        // Tags
        $tagsRes = DBselect(
            'SELECT t.tagid, t.name, COUNT(at2.article_tagid) AS usage_count' .
            ' FROM zbx_faq_tag t' .
            ' LEFT JOIN zbx_faq_article_tag at2 ON at2.tagid=t.tagid' .
            ' GROUP BY t.tagid, t.name ORDER BY t.name'
        );
        $tags = [];
        while ($t = DBfetch($tagsRes)) { $tags[] = $t; }

        // Media types para configuração de notificação
        $mtRes = DBselect('SELECT mediatypeid, name FROM media_type WHERE status=0 ORDER BY name');
        $mediaTypes = [];
        while ($mt = DBfetch($mtRes)) {
            $mediaTypes[] = $mt;
        }

        // Media type atual configurado para FAQ
        $faqMt = DBfetch(DBselect(
            "SELECT mediatypeid, name FROM media_type WHERE name='FAQ Notifications' AND status=0"
        ));

        // Runbooks: vínculos artigo ↔ tag de trigger do Zabbix, e lista de artigos
        // publicados pro seletor do formulário de novo vínculo.
        $runbookLinksRes = DBselect(
            'SELECT rt.runbook_tagid, rt.articleid, rt.tag_name, rt.tag_value, a.title' .
            ' FROM zbx_faq_runbook_tag rt JOIN zbx_faq_article a ON a.articleid=rt.articleid' .
            ' ORDER BY a.title, rt.tag_name'
        );
        $runbookLinks = [];
        while ($rl = DBfetch($runbookLinksRes)) { $runbookLinks[] = $rl; }

        $publishedArticlesRes = DBselect(
            'SELECT articleid, title FROM zbx_faq_article WHERE status=2 ORDER BY title'
        );
        $publishedArticles = [];
        while ($pa = DBfetch($publishedArticlesRes)) { $publishedArticles[] = $pa; }

        // Mirror offline (resiliência) — timestamp da última exportação, se existir.
        $exportIndex = FaqAdminExport::OUTPUT_DIR . '/index.html';
        $lastExportAt = is_file($exportIndex) ? filemtime($exportIndex) : null;

        // Buscas sem resultado: termos mais procurados que ninguém documentou ainda.
        $searchMissesRes = DBselect(
            'SELECT query, COUNT(*) AS miss_count, MAX(searched_at) AS last_seen' .
            ' FROM zbx_faq_search_miss GROUP BY query ORDER BY miss_count DESC, last_seen DESC',
            50
        );
        $searchMisses = [];
        while ($sm = DBfetch($searchMissesRes)) { $searchMisses[] = $sm; }

        // Lacunas de runbook: combinações de tag de evento real que nunca acharam
        // nenhum artigo vinculado (ver FaqRunbook::logRunbookMiss()).
        $runbookGapsRes = DBselect(
            'SELECT tag_name, tag_value, COUNT(*) AS miss_count, COUNT(DISTINCT eventid) AS event_count,' .
            ' MAX(searched_at) AS last_seen' .
            ' FROM zbx_faq_runbook_miss GROUP BY tag_name, tag_value ORDER BY miss_count DESC, last_seen DESC',
            50
        );
        $runbookGaps = [];
        while ($rg = DBfetch($runbookGapsRes)) { $runbookGaps[] = $rg; }

        $response = new CControllerResponseData([
            'tab'                 => $tab,
            'categories'          => $categories,
            'flat_cats'           => $this->flatCategoryTree(),
            'articles'            => $articles,
            'total'               => $total,
            'page'                => $page,
            'limit'               => $limit,
            'media_types'         => $mediaTypes,
            'faq_mediatype'       => $faqMt ?: null,
            'tags'                => $tags,
            'runbook_links'       => $runbookLinks,
            'published_articles'  => $publishedArticles,
            'last_export_at'      => $lastExportAt,
            'search_misses'       => $searchMisses,
            'runbook_gaps'        => $runbookGaps,
            'is_sa'               => $isSA,
            'csrf'                => [
                'category_save'   => $this->csrfToken('zbx.faq.admin.category.save'),
                'category_delete' => $this->csrfToken('zbx.faq.admin.category.delete'),
                'article_delete'  => $this->csrfToken('zbx.faq.admin.article.delete'),
                'tag_delete'      => $this->csrfToken('zbx.faq.admin.tag.delete'),
                'review_save'     => $this->csrfToken('zbx.faq.review.save'),
                'article_import'  => $this->csrfToken('zbx.faq.admin.article.import'),
                'runbook_save'    => $this->csrfToken('zbx.faq.admin.runbook.save'),
                'runbook_delete'  => $this->csrfToken('zbx.faq.admin.runbook.delete'),
                'export'          => $this->csrfToken('zbx.faq.admin.export'),
                'mark_reviewed'   => $this->csrfToken('zbx.faq.admin.article.markreviewed'),
            ],
        ]);
        $response->setTitle(_('FAQ — Administração'));
        $this->setResponse($response);
    }
}
