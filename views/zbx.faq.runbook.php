<?php
/**
 * View: zbx.faq.runbook.php — Runbooks relacionados a um evento/tag do Zabbix.
 * Pensada pra abrir numa aba nova a partir do menu de evento em Monitoring → Problems
 * (script "FAQ: Ver Runbooks", ver README) — por isso não tem sidebar de categorias.
 */
$articles = $data['articles'] ?? [];
$pairs    = $data['pairs']    ?? [];
$eventId  = (int)($data['eventid'] ?? 0);
$isSA     = (bool)($data['is_sa']  ?? false);
?>

<div class="faq-wrap">
<div class="faq-edit-header">
    <h1 class="faq-edit-title">🔗 Runbooks relacionados</h1>
</div>

<?php if ($pairs): ?>
<p style="font-size:13px;color:var(--faq-muted);margin:0 0 16px">
    Tags verificadas:
    <?php foreach ($pairs as $i => $p): ?>
    <code><?= htmlspecialchars($p['tag']) ?><?= $p['value'] !== '' ? '=' . htmlspecialchars($p['value']) : '' ?></code><?= $i < count($pairs) - 1 ? ', ' : '' ?>
    <?php endforeach; ?>
    <?php if ($eventId > 0): ?>(evento #<?= $eventId ?>)<?php endif; ?>
</p>
<?php endif; ?>

<?php if ($articles): ?>
<div class="faq-article-grid">
    <?php foreach ($articles as $art): ?>
    <div class="faq-article-card">
        <div class="faq-card-header">
            <a href="?action=zbx.faq.view&articleid=<?= (int)$art['articleid'] ?>" class="faq-card-title" target="_blank" rel="noopener">
                <?= htmlspecialchars($art['title']) ?>
            </a>
        </div>
        <?php if ($art['category_name']): ?>
        <div class="faq-card-meta"><?= htmlspecialchars($art['category_name']) ?></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="faq-empty">
    <div class="faq-empty-icon">🔗</div>
    <p><?= $pairs ? 'Nenhum runbook vinculado a essas tags ainda.' : 'Nenhuma tag informada para buscar runbooks.' ?></p>
    <?php if ($isSA && $pairs): ?>
    <a href="?action=zbx.faq.admin&tab=runbooks" class="faq-btn faq-btn-primary faq-btn-sm">+ Cadastrar vínculo</a>
    <?php endif; ?>
</div>
<?php endif; ?>

</div><!-- .faq-wrap -->
<?php include __DIR__ . '/faq.common.css.php'; ?>
