<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;

class FaqView extends CController {

    use FaqPermission;

    protected function init(): void {
        $this->disableCsrfValidation();
    }

    protected function checkInput(): bool {
        return $this->validateInput(['articleid' => 'required|int32']);
    }

    protected function checkPermissions(): bool {
        return $this->getCurrentUserId() > 0;
    }

    protected function doAction(): void {
        $articleId = (int)$this->getInput('articleid');
        $isAdmin   = $this->isAdminOrAbove();
        $isSA      = $this->isSuperAdmin();

        $article = DBfetch(DBselect(
            'SELECT a.*,' .
            ' c.name AS category_name,' .
            ' u.name AS author_name, u.surname AS author_surname,' .
            ' pu.name AS publisher_name, pu.surname AS publisher_surname' .
            ' FROM zbx_faq_article a' .
            ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
            ' LEFT JOIN users u ON u.userid=a.created_by' .
            ' LEFT JOIN users pu ON pu.userid=a.published_by' .
            ' WHERE a.articleid=' . $articleId
        ));

        if (!$article) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        // Usuários comuns só veem publicados
        if (!$isAdmin && (int)$article['status'] !== 2) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        if (!$this->canViewArticle($articleId)) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        // Conteúdo HTML é sanitizado aqui (não só com strip_tags, que não remove atributos
        // como onerror=""): remove tags fora da whitelist e atributos fora de href/src/alt/title.
        if ((int)$article['content_type'] === 2) {
            $article['content'] = $this->sanitizeFaqHtml($article['content']);
        }

        // Contador de visualizações (incrementa a cada render bem-sucedido da página,
        // sem controle de "única por usuário" — é um contador simples de acessos, não
        // de visitantes únicos).
        DBexecute('UPDATE zbx_faq_article SET views_count=views_count+1 WHERE articleid=' . $articleId);
        $article['views_count'] = (int)($article['views_count'] ?? 0) + 1;

        $tags    = $this->getArticleTags($articleId);
        $related = $tags ? $this->getRelatedArticles($articleId, $tags, $isSA) : [];

        $mediaResult = DBselect(
            'SELECT mediaid, filename, original_name, mime_type, file_size' .
            ' FROM zbx_faq_media WHERE articleid=' . $articleId . ' ORDER BY uploaded_at'
        );
        $media = [];
        while ($m = DBfetch($mediaResult)) {
            $media[] = $m;
        }

        $groupResult = DBselect(
            'SELECT g.usrgrpid, g.name FROM usrgrp g' .
            ' JOIN zbx_faq_article_group ag ON ag.usrgrpid=g.usrgrpid' .
            ' WHERE ag.articleid=' . $articleId . ' ORDER BY g.name'
        );
        $groups = [];
        while ($g = DBfetch($groupResult)) {
            $groups[] = $g;
        }

        $revisions = [];
        if ($isAdmin) {
            $revResult = DBselect(
                'SELECT r.*, u.name, u.surname FROM zbx_faq_revision r' .
                ' LEFT JOIN users u ON u.userid=r.changed_by' .
                ' WHERE r.articleid=' . $articleId . ' ORDER BY r.changed_at DESC',
                10
            );
            while ($r = DBfetch($revResult)) {
                $revisions[] = $r;
            }
        }

        $response = new CControllerResponseData([
            'article'   => $article,
            'tags'      => $tags,
            'related'   => $related,
            'media'     => $media,
            'groups'    => $groups,
            'revisions' => $revisions,
            'is_admin'  => $isAdmin,
            'is_sa'     => $isSA,
        ]);
        $response->setTitle(_('FAQ — Artigo'));
        $this->setResponse($response);
    }

    /**
     * Artigos publicados que compartilham pelo menos uma tag com o atual, ordenados
     * pela quantidade de tags em comum — sem schema novo, só reaproveita
     * zbx_faq_article_tag/zbx_faq_tag. Mesma regra de visibilidade por grupo das
     * listagens (FaqArticles).
     *
     * @return array[]
     */
    private function getRelatedArticles(int $articleId, array $tags, bool $isSA): array {
        $tagList = implode(',', array_map('zbx_dbstr', $tags));

        $where = [
            'a.articleid <> ' . $articleId,
            'a.status = 2',
            't.name IN (' . $tagList . ')',
        ];

        if (!$isSA) {
            $userGroups = $this->getCurrentUserGroups();
            $where[] = $userGroups
                ? 'EXISTS (SELECT 1 FROM zbx_faq_article_group ag2 WHERE ag2.articleid=a.articleid AND ag2.usrgrpid IN (' .
                    implode(',', array_map('intval', $userGroups)) . '))'
                : '1=0';
        }

        $result = DBselect(
            'SELECT a.articleid, a.title, c.name AS category_name, COUNT(*) AS overlap' .
            ' FROM zbx_faq_article_tag at2' .
            ' JOIN zbx_faq_tag t ON t.tagid=at2.tagid' .
            ' JOIN zbx_faq_article a ON a.articleid=at2.articleid' .
            ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
            ' WHERE ' . implode(' AND ', $where) .
            ' GROUP BY a.articleid, a.title, c.name' .
            ' ORDER BY overlap DESC, a.articleid DESC',
            5
        );

        $related = [];
        while ($row = DBfetch($result)) {
            $related[] = $row;
        }

        return $related;
    }
}
