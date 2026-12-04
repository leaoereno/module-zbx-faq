<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;

/**
 * Serve o binário de uma mídia anexada a um artigo.
 * Permissão de visualização replica a regra do FaqView: SuperAdmin vê tudo,
 * demais usuários só veem mídia de artigos publicados do seu grupo, ou dos
 * próprios artigos (qualquer status), ou se forem revisor do grupo do artigo.
 */
class FaqMediaServe extends CController {

    use FaqPermission;

    protected function init(): void {
        $this->disableCsrfValidation();
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'mediaid'  => 'required|int32',
            'download' => 'in 0,1',
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getCurrentUserId() > 0;
    }

    protected function doAction(): void {
        $mediaId = (int) $this->getInput('mediaid');

        $media = DBfetch(DBselect(
            'SELECT filename, original_name, mime_type, articleid FROM zbx_faq_media WHERE mediaid=' . $mediaId
        ));

        if (!$media || !$this->canServeArticleMedia((int) $media['articleid'])) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        $path = __DIR__ . '/../assets/media/' . $media['filename'];

        if (!is_file($path)) {
            $this->setResponse(new CControllerResponseFatal());
            return;
        }

        $download  = $this->getInput('download', '0') === '1';
        $safeName  = preg_replace('/[\x00-\x1F\x7F"\\\\]/', '_', (string) $media['original_name']);
        $mediaType = (string) $media['mime_type'];

        // SVG e HTML podem conter script embutido — nunca servir como inline no mesmo
        // contexto de origem do Zabbix; força download para esses tipos.
        if ($mediaType === 'image/svg+xml' || $mediaType === 'text/html') {
            $download = true;
        }

        // Descarta qualquer buffer de saída já aberto pelo bootstrap do Zabbix antes de
        // enviar o binário — evita que vire o corpo de uma página HTML por engano.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . $mediaType);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');

        session_write_close();
        readfile($path);
        exit;
    }
}
