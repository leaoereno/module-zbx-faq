<?php
/**
 * View: zbx.faq.revision.diff.php — Diff entre uma revisão e a anterior (ou a atual)
 */
$articleId   = (int)($data['articleid']   ?? 0);
$revisionId  = (int)($data['revisionid']  ?? 0);
$compareTo   = $data['compareto']   ?? 'prev';
$changedAt   = (int)($data['changed_at']  ?? 0);
$titleDiff   = $data['title_diff']   ?? [];
$contentDiff = $data['content_diff'] ?? [];
$hasPrev     = (bool)($data['has_prev'] ?? false);

function faqDiffLines(array $diff): string {
    if (!$diff) {
        return '<div class="faq-diff-empty">Sem diferenças.</div>';
    }
    $html = '';
    foreach ($diff as $d) {
        $cls  = $d['type'] === 'add' ? 'faq-diff-add' : ($d['type'] === 'del' ? 'faq-diff-del' : 'faq-diff-same');
        $sign = $d['type'] === 'add' ? '+' : ($d['type'] === 'del' ? '−' : '&nbsp;');
        $line = $d['line'] === '' ? '&nbsp;' : htmlspecialchars($d['line']);
        $html .= '<div class="faq-diff-line ' . $cls . '"><span class="faq-diff-sign">' . $sign . '</span>' . $line . '</div>';
    }
    return $html;
}
?>

<div class="faq-wrap">
<div class="faq-view-layout">
    <nav class="faq-breadcrumb">
        <a href="?action=zbx.faq.articles">FAQ</a>
        <span class="faq-bc-sep">›</span>
        <a href="?action=zbx.faq.view&articleid=<?= $articleId ?>">Artigo</a>
        <span class="faq-bc-sep">›</span>
        <span>Comparar revisão</span>
    </nav>

    <div class="faq-view-container">
        <article class="faq-article-body">
            <div class="faq-art-header">
                <h1 class="faq-art-title">Comparar revisão de <?= date('d/m/Y H:i', $changedAt) ?></h1>
            </div>

            <div class="faq-art-meta" style="margin-bottom:16px;">
                <span>Diferenças em relação à <strong><?= $compareTo === 'current' ? 'versão atual do artigo' : 'revisão anterior' ?></strong></span>
                <?php if ($hasPrev): ?>
                <a href="?action=zbx.faq.revision.diff&revisionid=<?= $revisionId ?>&compareto=prev" class="faq-btn-link<?= $compareTo === 'prev' ? ' is-active' : '' ?>">Vs. anterior</a>
                <?php endif; ?>
                <a href="?action=zbx.faq.revision.diff&revisionid=<?= $revisionId ?>&compareto=current" class="faq-btn-link<?= $compareTo === 'current' ? ' is-active' : '' ?>">Vs. atual</a>
            </div>

            <?php if ($titleDiff && count($titleDiff) > 1): ?>
            <div class="faq-diff-block">
                <div class="faq-diff-block-title">Título</div>
                <div class="faq-diff-box"><?= faqDiffLines($titleDiff) ?></div>
            </div>
            <?php endif; ?>

            <div class="faq-diff-block">
                <div class="faq-diff-block-title">Conteúdo</div>
                <div class="faq-diff-box"><?= faqDiffLines($contentDiff) ?></div>
            </div>
        </article>
    </div>
</div>
</div>

<style>
.faq-btn-link {
    font-size: 12px; padding: 4px 10px; border-radius: 6px;
    border: 1px solid var(--faq-border); color: var(--faq-text); text-decoration: none;
}
.faq-btn-link.is-active { background: var(--faq-accent); color: #fff; border-color: var(--faq-accent); }
.faq-diff-block { margin-bottom: 20px; }
.faq-diff-block-title { font-weight: 700; font-size: 13px; margin-bottom: 6px; color: var(--faq-text); }
.faq-diff-box {
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 12.5px;
    border: 1px solid var(--faq-border); border-radius: 8px; overflow: hidden;
}
.faq-diff-line { padding: 2px 10px; white-space: pre-wrap; word-break: break-word; }
.faq-diff-sign { display: inline-block; width: 16px; opacity: .6; }
.faq-diff-same { background: transparent; }
.faq-diff-add  { background: color-mix(in srgb, var(--faq-success) 15%, transparent); }
.faq-diff-del  { background: color-mix(in srgb, var(--faq-danger) 15%, transparent); text-decoration: line-through; opacity: .85; }
.faq-diff-empty { padding: 10px; color: var(--faq-muted); font-size: 12px; }
</style>

<?php include __DIR__ . '/faq.common.css.php'; ?>
