<?php declare(strict_types = 1);

/**
 * Sem namespace de propósito — este arquivo é carregado tanto de dentro do Zabbix
 * (Modules\ZbxFaq\Actions\FaqAdminExport, via require_once) quanto de um script CLI
 * standalone (scripts/faq_export.php) fora de qualquer autoload do Zabbix. Só recebe e
 * devolve arrays simples: nunca toca em DBselect/DBfetch/CController, pra poder rodar nos
 * dois contextos sem depender de bootstrap nenhum.
 */
final class FaqExportRenderer {

    /**
     * @param array[] $articles Cada item: articleid, title, content, content_type,
     *                          category_name, published_at, tags (string[]).
     * @return int Quantidade de artigos exportados.
     */
    public static function export(array $articles, string $outputDir): int {
        if (!is_dir($outputDir) && !@mkdir($outputDir, 0755, true)) {
            throw new \RuntimeException('Não foi possível criar o diretório de saída: ' . $outputDir);
        }

        $indexRows = '';
        foreach ($articles as $art) {
            $id = (int)$art['articleid'];
            file_put_contents($outputDir . '/article-' . $id . '.html', self::renderArticlePage($art));
            $indexRows .= self::renderIndexRow($art);
        }

        file_put_contents($outputDir . '/index.html', self::renderIndexPage($indexRows, count($articles)));

        return count($articles);
    }

    private static function esc(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function renderIndexRow(array $art): string {
        $id    = (int)$art['articleid'];
        $title = self::esc((string)$art['title']);
        $cat   = self::esc((string)($art['category_name'] ?? '—'));
        $tags  = self::esc(implode(', ', $art['tags'] ?? []));
        return '<tr><td><a href="article-' . $id . '.html">' . $title . '</a></td>' .
               '<td>' . $cat . '</td><td>' . $tags . '</td></tr>';
    }

    private static function renderIndexPage(string $rows, int $total): string {
        $generatedAt = date('d/m/Y H:i');
        return self::layout('FAQ — Mirror Offline', '
            <h1>📚 FAQ — Mirror Offline</h1>
            <p class="meta">Cópia estática gerada em ' . self::esc($generatedAt) . ' · ' . $total . ' artigo(s) publicado(s).
            Gerado automaticamente — pode estar desatualizado se o cron de export não rodar
            há mais tempo que o intervalo configurado.</p>
            <table><thead><tr><th>Título</th><th>Categoria</th><th>Tags</th></tr></thead>
            <tbody>' . ($rows !== '' ? $rows : '<tr><td colspan="3">Nenhum artigo publicado.</td></tr>') . '</tbody></table>
        ');
    }

    private static function renderArticlePage(array $art): string {
        $title   = self::esc((string)$art['title']);
        $cat     = self::esc((string)($art['category_name'] ?? ''));
        $type    = (int)($art['content_type'] ?? 1);
        $content = (string)($art['content'] ?? '');
        $pubAt   = !empty($art['published_at']) ? date('d/m/Y', (int)$art['published_at']) : '';

        if ($type === 0) {
            $body = '<pre class="plain">' . self::esc($content) . '</pre>';
        }
        elseif ($type === 2) {
            // Já sanitizado no momento da publicação (ver FaqPermission::sanitizeFaqHtml)
            // — reproduzido aqui como veio, sem sanitizar de novo.
            $body = '<div class="html-content">' . $content . '</div>';
        }
        else {
            $body = '<div class="md-content" data-raw="' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '">Renderizando…</div>';
        }

        return self::layout($title, '
            <p><a href="index.html">← Voltar ao índice</a></p>
            <h1>' . $title . '</h1>
            <p class="meta">' . $cat . ($pubAt !== '' ? ' · publicado em ' . self::esc($pubAt) : '') . '</p>
            ' . $body . ($type === 1 ? self::markdownScript() : '')
        );
    }

    /**
     * JS mínimo pra renderizar Markdown offline — subconjunto de faqMd() em
     * faq.common.js.php, duplicado de propósito: o mirror precisa abrir e funcionar
     * sozinho, sem nenhum arquivo do módulo vivo por perto.
     */
    private static function markdownScript(): string {
        return <<<'HTML'
<script>
(function(){
    function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
    function safeUrl(u){
        var s = String(u==null?'':u).replace(/[\u0000-\u001F]+/g,'').trim();
        if (/^(javascript|data|vbscript|file)\s*:/i.test(s)) return '#';
        return s.replace(/"/g,'&quot;');
    }
    function md(raw){
        var h = esc(raw);
        h = h.replace(/```([\s\S]*?)```/g,function(_,c){return '<pre><code>'+c+'</code></pre>';});
        h = h.replace(/`([^`]+)`/g,'<code>$1</code>');
        h = h.replace(/^###### (.+)$/gm,'<h6>$1</h6>').replace(/^##### (.+)$/gm,'<h5>$1</h5>')
             .replace(/^#### (.+)$/gm,'<h4>$1</h4>').replace(/^### (.+)$/gm,'<h3>$1</h3>')
             .replace(/^## (.+)$/gm,'<h2>$1</h2>').replace(/^# (.+)$/gm,'<h1>$1</h1>');
        h = h.replace(/\*\*\*(.+?)\*\*\*/g,'<strong><em>$1</em></strong>')
             .replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>').replace(/\*(.+?)\*/g,'<em>$1</em>');
        h = h.replace(/!\[([^\]]*)\]\(([^)]+)\)/g,function(_,alt,url){return '<img src="'+safeUrl(url)+'" alt="'+esc(alt)+'" style="max-width:100%">';});
        h = h.replace(/\[([^\]]+)\]\(([^)]+)\)/g,function(_,text,url){return '<a href="'+safeUrl(url)+'" target="_blank" rel="noopener noreferrer">'+text+'</a>';});
        h = h.replace(/^---+$/gm,'<hr>').replace(/^[\*\-] (.+)$/gm,'<li>$1</li>');
        h = h.replace(/\n{2,}/g,'</p><p>'); h = '<p>'+h+'</p>';
        h = h.replace(/<p>(<h[1-6]>|<pre>|<hr>)/g,'$1').replace(/(<\/h[1-6]>|<\/pre>|<hr>)<\/p>/g,'$1');
        return h.replace(/<p>\s*<\/p>/g,'');
    }
    document.querySelectorAll('.md-content').forEach(function(el){
        el.innerHTML = md(el.dataset.raw || '');
    });
})();
</script>
HTML;
    }

    private static function layout(string $title, string $body): string {
        $titleEsc = self::esc($title);
        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$titleEsc}</title>
<style>
  body{font-family:Arial,Helvetica,sans-serif;background:#f5f6f8;color:#1a1a2e;margin:0;padding:24px}
  .wrap{max-width:860px;margin:0 auto;background:#fff;border-radius:8px;padding:28px 36px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
  h1{margin-top:0;font-size:22px}
  .meta{color:#6b7280;font-size:13px;margin-bottom:20px}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:8px 10px;border-bottom:1px solid #e0e0e0}
  a{color:#1a73e8;text-decoration:none}
  a:hover{text-decoration:underline}
  pre.plain{white-space:pre-wrap;font-family:inherit}
  .html-content img,.md-content img{max-width:100%}
  code{background:#f0f0f0;padding:1px 5px;border-radius:3px;font-size:.9em}
  pre code{display:block;padding:10px;overflow-x:auto}
</style>
</head>
<body>
<div class="wrap">
{$body}
</div>
</body>
</html>
HTML;
    }
}
