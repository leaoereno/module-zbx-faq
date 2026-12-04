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
$feedback = $data['feedback']  ?? [];
$csrf     = $data['csrf']      ?? [];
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
        <?php if ($eventId > 0): ?>
        <?php $fb = $feedback[(int)$art['articleid']] ?? ['helpful' => 0, 'unhelpful' => 0, 'my_vote' => null]; ?>
        <div class="faq-card-actions" data-articleid="<?= (int)$art['articleid'] ?>">
            <span style="font-size:12px;color:var(--faq-muted);margin-right:4px">Isso ajudou a resolver?</span>
            <button type="button" class="faq-vote-btn<?= $fb['my_vote'] === 1 ? ' active' : '' ?>" data-helpful="1">
                👍 <span class="faq-vote-count"><?= (int)$fb['helpful'] ?></span>
            </button>
            <button type="button" class="faq-vote-btn<?= $fb['my_vote'] === 0 ? ' active' : '' ?>" data-helpful="0">
                👎 <span class="faq-vote-count"><?= (int)$fb['unhelpful'] ?></span>
            </button>
        </div>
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

<?php if ($eventId > 0 && $articles): ?>
<script>
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.faq-vote-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var wrap = btn.closest('.faq-card-actions');
            var articleId = wrap.getAttribute('data-articleid');
            var helpful = btn.getAttribute('data-helpful');
            btn.disabled = true;
            fetch('zabbix.php?action=zbx.faq.runbook.feedback', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
                body: 'articleid=' + encodeURIComponent(articleId) + '&eventid=<?= $eventId ?>' +
                      '&helpful=' + encodeURIComponent(helpful) +
                      '&_csrf_token=' + encodeURIComponent('<?= $csrf['feedback'] ?? '' ?>')
            }).then(function(r){ return r.json(); }).then(function(d){
                btn.disabled = false;
                if (!d.success) return;
                wrap.querySelectorAll('.faq-vote-btn').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
                wrap.querySelectorAll('.faq-vote-btn')[0].querySelector('.faq-vote-count').textContent = d.helpful;
                wrap.querySelectorAll('.faq-vote-btn')[1].querySelector('.faq-vote-count').textContent = d.unhelpful;
            }).catch(function(e){ btn.disabled = false; });
        });
    });
});
</script>
<?php endif; ?>
