<?php declare(strict_types = 1);

/**
 * CLI standalone — varre artigos publicados "vencidos" (sem confirmação de revisão há
 * mais de --stale-days dias) e envia um lembrete por e-mail ao autor, no máximo uma vez
 * a cada --remind-days dias por artigo (zbx_faq_article.stale_notified_at). Roda fora
 * do bootstrap do Zabbix, igual faq_export.php — ver includes/FaqCliDb.php.
 *
 * Uso:
 *   php scripts/faq_maintenance.php [--config=/etc/zabbix/web/zabbix.conf.php] \
 *       [--stale-days=180] [--remind-days=30]
 *
 * Cron sugerido (uma vez por dia):
 *   0 7 * * * php /usr/share/zabbix/modules/module-zbx-faq/scripts/faq_maintenance.php \
 *       >> /var/log/faq-maintenance.log 2>&1
 *
 * Precisa do Media Type "FAQ Notifications" configurado (ver README) — sem ele, o
 * script roda normalmente e só não envia nenhum e-mail.
 */

require_once __DIR__ . '/../includes/FaqCliDb.php';

function faqMaintenanceArgs(): array {
    $opts = getopt('', ['config::', 'stale-days::', 'remind-days::']);
    return [
        'config'      => $opts['config'] ?? '/etc/zabbix/web/zabbix.conf.php',
        'stale_days'  => max(1, (int)($opts['stale-days'] ?? 180)),
        'remind_days' => max(1, (int)($opts['remind-days'] ?? 30)),
    ];
}

/**
 * Mesmo padrão de sendFaqNotification() em actions/FaqPermission.php, duplicado de
 * propósito: este script roda fora do bootstrap do Zabbix, sem CController/DBselect.
 */
function faqSendStaleMail(string $to, string $subject, string $message): void {
    $subjectHtml = htmlspecialchars($subject, ENT_QUOTES);
    $msgHtml     = nl2br(htmlspecialchars($message, ENT_QUOTES));

    $html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">' .
        '<title>' . $subjectHtml . '</title></head>' .
        '<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,Helvetica,sans-serif">' .
        '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:40px 0">' .
        '<tr><td align="center"><table width="580" cellpadding="0" cellspacing="0" ' .
        'style="background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.12)">' .
        '<tr><td style="background:#d97706;padding:28px 36px;text-align:center">' .
        '<div style="font-size:48px;line-height:1;margin-bottom:12px">⏰</div>' .
        '<h1 style="margin:0;color:#fff;font-size:18px;font-weight:700">' . $subjectHtml . '</h1></td></tr>' .
        '<tr><td style="padding:32px 36px">' .
        '<p style="margin:0;color:#444;font-size:15px;line-height:1.7">' . $msgHtml . '</p></td></tr>' .
        '</table></td></tr></table></body></html>';

    $emlFile    = sys_get_temp_dir() . '/' . uniqid('faqm_', true) . '.eml';
    $subjectB64 = '=?UTF-8?B?' . base64_encode(mb_substr($subject, 0, 255)) . '?=';

    $eml  = 'From: FAQ Zabbix NOC <rafaelereno@gmail.com>' . "\r\n";
    $eml .= 'To: ' . $to . "\r\n";
    $eml .= 'Subject: ' . $subjectB64 . "\r\n";
    $eml .= 'MIME-Version: 1.0' . "\r\n";
    $eml .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";
    $eml .= 'Content-Transfer-Encoding: base64' . "\r\n\r\n";
    $eml .= chunk_split(base64_encode($html));

    file_put_contents($emlFile, $eml);

    $cmd = 'curl -s --url "smtp://192.168.0.150:25"' .
        ' --mail-from "rafaelereno@gmail.com"' .
        ' --mail-rcpt ' . escapeshellarg($to) .
        ' --upload-file ' . escapeshellarg($emlFile) . ' 2>&1';
    exec($cmd);
    @unlink($emlFile);
}

function faqMaintenanceMain(): int {
    $args = faqMaintenanceArgs();

    try {
        $conn = faqCliConnect($args['config']);
        $now  = time();

        $mtResult = $conn->query("SELECT mediatypeid FROM media_type WHERE name='FAQ Notifications' AND status=0");
        if ($mtResult === false) {
            throw new RuntimeException('Falha ao consultar media_type: ' . $conn->error);
        }
        $mtRow = $mtResult->fetch_assoc();
        if (!$mtRow) {
            fwrite(STDOUT, "Media Type 'FAQ Notifications' não configurado — nenhum lembrete enviado.\n");
            return 0;
        }
        $mediatypeId = (int)$mtRow['mediatypeid'];

        $staleCutoff  = $now - $args['stale_days']  * 86400;
        $remindCutoff = $now - $args['remind_days'] * 86400;

        $result = $conn->query(
            'SELECT articleid, title, created_by FROM zbx_faq_article WHERE status=2' .
            ' AND COALESCE(reviewed_at, published_at) < ' . $staleCutoff .
            ' AND (stale_notified_at IS NULL OR stale_notified_at < ' . $remindCutoff . ')'
        );
        if ($result === false) {
            throw new RuntimeException('Falha ao consultar artigos vencidos: ' . $conn->error);
        }

        $sent = 0;
        while ($art = $result->fetch_assoc()) {
            $mediaResult = $conn->query(
                'SELECT sendto FROM media WHERE userid=' . (int)$art['created_by'] .
                ' AND mediatypeid=' . $mediatypeId . ' AND active=0'
            );
            $mediaRow = $mediaResult !== false ? $mediaResult->fetch_assoc() : null;
            if (!$mediaRow) {
                continue;
            }

            faqSendStaleMail(
                $mediaRow['sendto'],
                '[FAQ] ⏰ Artigo pode estar desatualizado: ' . $art['title'],
                'O artigo "' . $art['title'] . '" não é revisado há mais de ' . $args['stale_days'] . " dias.\n\n" .
                'Acesse o FAQ e confirme se o conteúdo ainda está correto (botão "Confirmar revisão" em ' .
                'Administração → Artigos), ou atualize-o.'
            );

            $conn->query('UPDATE zbx_faq_article SET stale_notified_at=' . $now . ' WHERE articleid=' . (int)$art['articleid']);
            $sent++;
        }

        $conn->close();
        fwrite(STDOUT, "OK: {$sent} lembrete(s) enviado(s).\n");
        return 0;
    }
    catch (\Throwable $e) {
        fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
        return 1;
    }
}

exit(faqMaintenanceMain());
