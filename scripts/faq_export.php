<?php declare(strict_types = 1);

/**
 * CLI standalone — exporta os artigos publicados da FAQ pra um mirror HTML estático,
 * pra ficar legível mesmo se o frontend do Zabbix (e portanto o próprio módulo) estiver
 * fora do ar. Roda fora de qualquer bootstrap do Zabbix: conecta direto no MariaDB via
 * mysqli, lendo as credenciais do próprio zabbix.conf.php do frontend.
 *
 * Uso:
 *   php scripts/faq_export.php [--config=/etc/zabbix/web/zabbix.conf.php] [--output=/caminho]
 *
 * Cron sugerido (uma vez por dia, de madrugada):
 *   0 6 * * * php /usr/share/zabbix/modules/module-zbx-faq/scripts/faq_export.php \
 *       --output=/var/faq-offline-mirror >> /var/log/faq-export.log 2>&1
 *
 * O --output padrão fica dentro do próprio módulo (assets/offline-mirror) só pra
 * funcionar de fábrica sem configuração — pra resiliência de verdade (frontend
 * inteiro fora do ar), aponte --output pra fora do servidor do Zabbix, ou sincronize
 * o diretório gerado pra outro lugar depois do export (rsync, outro servidor web
 * estático, etc.) — isso é responsabilidade de infraestrutura, fora do que este
 * script controla.
 */

require_once __DIR__ . '/../includes/FaqCliDb.php';
require_once __DIR__ . '/../includes/FaqExportRenderer.php';

function faqExportArgs(): array {
    $opts = getopt('', ['config::', 'output::']);
    return [
        'config' => $opts['config'] ?? '/etc/zabbix/web/zabbix.conf.php',
        'output' => $opts['output'] ?? (__DIR__ . '/../assets/offline-mirror'),
    ];
}

function faqFetchPublishedArticles(mysqli $conn): array {
    $result = $conn->query(
        'SELECT a.articleid, a.title, a.content, a.content_type, a.published_at,' .
        ' c.name AS category_name' .
        ' FROM zbx_faq_article a' .
        ' LEFT JOIN zbx_faq_category c ON c.categoryid=a.categoryid' .
        ' WHERE a.status=2 ORDER BY a.title'
    );
    if ($result === false) {
        throw new RuntimeException('Falha ao consultar zbx_faq_article: ' . $conn->error);
    }

    $articles = [];
    while ($row = $result->fetch_assoc()) {
        $row['tags'] = [];
        $articles[(int)$row['articleid']] = $row;
    }

    if ($articles) {
        $ids = implode(',', array_keys($articles));
        $tagResult = $conn->query(
            'SELECT at2.articleid, t.name FROM zbx_faq_article_tag at2' .
            ' JOIN zbx_faq_tag t ON t.tagid=at2.tagid' .
            ' WHERE at2.articleid IN (' . $ids . ') ORDER BY t.name'
        );
        if ($tagResult === false) {
            throw new RuntimeException('Falha ao consultar tags: ' . $conn->error);
        }
        while ($row = $tagResult->fetch_assoc()) {
            $articles[(int)$row['articleid']]['tags'][] = $row['name'];
        }
    }

    return array_values($articles);
}

function faqExportMain(): int {
    $args = faqExportArgs();

    try {
        $conn = faqCliConnect($args['config']);
        $articles = faqFetchPublishedArticles($conn);
        $conn->close();

        $count = FaqExportRenderer::export($articles, $args['output']);

        fwrite(STDOUT, "OK: {$count} artigo(s) exportado(s) para {$args['output']}\n");
        return 0;
    }
    catch (\Throwable $e) {
        fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
        return 1;
    }
}

exit(faqExportMain());
