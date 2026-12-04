<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;

class FaqAdminExport extends CController {

    use FaqPermission;

    // CSRF habilitado: token gerado para 'zbx.faq.admin.export' em FaqAdmin::doAction().

    public const OUTPUT_DIR = __DIR__ . '/../assets/offline-mirror';

    protected function checkInput(): bool {
        return $this->validateInput([]);
    }

    protected function checkPermissions(): bool {
        return $this->isSuperAdmin();
    }

    protected function doAction(): void {
        $errorMsg = null;
        $count    = 0;

        try {
            $result = DBselect(
                'SELECT a.articleid, a.title, a.content, a.content_type, a.published_at,' .
                ' c.name AS category_name' .
                ' FROM zbx_faq_article a' .
                ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
                ' WHERE a.status=2 ORDER BY a.title'
            );
            $articles = [];
            while ($row = DBfetch($result)) {
                $articles[(int)$row['articleid']] = $row;
            }

            $tagsByArticle = $this->getTagsForArticles(array_keys($articles));
            foreach ($articles as $articleId => &$art) {
                $art['tags'] = $tagsByArticle[$articleId] ?? [];
            }
            unset($art);

            require_once __DIR__ . '/../includes/FaqExportRenderer.php';
            $count = \FaqExportRenderer::export(array_values($articles), self::OUTPUT_DIR);
        }
        catch (\Throwable $e) {
            $errorMsg = $e->getMessage();
        }

        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode([
                'success' => $errorMsg === null,
                'count'   => $count,
                'error'   => $errorMsg,
            ])
        ]));
    }
}
