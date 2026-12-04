<?php
/**
 * View: zbx.faq.admin.php — Painel de Administração
 */
$tab          = $data['tab']           ?? 'categories';
$tags         = $data['tags']          ?? [];
$categories   = $data['categories']    ?? [];
$flatCats     = $data['flat_cats']     ?? [];
$articles     = $data['articles']      ?? [];
$total        = (int)($data['total']   ?? 0);
$page         = (int)($data['page']    ?? 1);
$limit        = (int)($data['limit']   ?? 30);
$mediaTypes   = $data['media_types']   ?? [];
$faqMediatype = $data['faq_mediatype'] ?? null;
$runbookLinks = $data['runbook_links'] ?? [];
$pubArticles  = $data['published_articles'] ?? [];
$lastExportAt = $data['last_export_at'] ?? null;
$searchMisses = $data['search_misses'] ?? [];
$runbookGaps  = $data['runbook_gaps']  ?? [];
$isSA         = (bool)($data['is_sa'] ?? false);
$csrf         = $data['csrf'] ?? [];
$totalPages   = $total > 0 ? ceil($total / $limit) : 1;

$statusBadge = [
    0 => ['Rascunho',   'faq-badge-draft'],
    1 => ['Em Revisão', 'faq-badge-review'],
    2 => ['Publicado',  'faq-badge-pub'],
    3 => ['Arquivado',  'faq-badge-archive'],
    4 => ['Rejeitado',  'faq-badge-reject'],
];

function renderAdminTree(array $nodes, int $depth = 0): void {
    foreach ($nodes as $node) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $depth);
        $catId  = (int)$node['categoryid'];
        echo '<tr>';
        echo '<td>' . $indent . ($depth > 0 ? '↳ ' : '') . htmlspecialchars($node['name']) . '</td>';
        echo '<td>' . ($node['parent_id'] ? '' : '<em>Raiz</em>') . '</td>';
        echo '<td>';
        echo '<button type="button" class="faq-btn faq-btn-sm faq-btn-outline" onclick="catEdit(' . $catId . ')">Editar</button> ';
        echo '<button type="button" class="faq-btn faq-btn-sm faq-btn-danger" onclick="catDelete(' . $catId . ', this)">Excluir</button>';
        echo '</td>';
        echo '</tr>';
        if (!empty($node['children'])) {
            renderAdminTree($node['children'], $depth + 1);
        }
    }
}
?>

<div class="faq-wrap">
<div class="faq-edit-header">
    <h1 class="faq-edit-title">Administração FAQ</h1>
</div>

<!-- Tabs -->
<div class="faq-tabs">
    <a href="?action=zbx.faq.admin&tab=categories" class="faq-tab<?= $tab==='categories'?' active':'' ?>">📁 Categorias</a>
    <a href="?action=zbx.faq.admin&tab=articles"   class="faq-tab<?= $tab==='articles'?' active':'' ?>">📄 Artigos</a>
    <a href="?action=zbx.faq.admin&tab=tags"          class="faq-tab<?= $tab==='tags'?' active':'' ?>">🏷️ Tags</a>
    <a href="?action=zbx.faq.admin&tab=runbooks"      class="faq-tab<?= $tab==='runbooks'?' active':'' ?>">🔗 Runbooks</a>
    <a href="?action=zbx.faq.admin&tab=runbook_gaps"  class="faq-tab<?= $tab==='runbook_gaps'?' active':'' ?>">🧩 Lacunas<?= $runbookGaps ? ' (' . count($runbookGaps) . ')' : '' ?></a>
    <a href="?action=zbx.faq.admin&tab=searches"      class="faq-tab<?= $tab==='searches'?' active':'' ?>">🔍 Buscas<?= $searchMisses ? ' (' . count($searchMisses) . ')' : '' ?></a>
    <a href="?action=zbx.faq.admin&tab=notifications" class="faq-tab<?= $tab==='notifications'?' active':'' ?>">🔔 Notificações</a>
</div>

<div id="faq-messages"></div>

<!-- ===== TAB CATEGORIAS ===== -->
<?php if ($tab === 'categories'): ?>
<div style="display:flex;gap:20px;align-items:flex-start">

    <!-- Formulário de categoria -->
    <div style="width:280px;flex-shrink:0">
        <div class="faq-sb-section">
            <div class="faq-sb-title" id="cat-form-title">Nova Categoria</div>
            <input type="hidden" id="cat-id" value="0">
            <div class="faq-field">
                <label class="faq-label" for="cat-name">Nome <span class="faq-required">*</span></label>
                <input type="text" id="cat-name" class="faq-input faq-input-full" placeholder="Nome da categoria" maxlength="255">
            </div>
            <div class="faq-field">
                <label class="faq-label" for="cat-desc">Descrição</label>
                <textarea id="cat-desc" class="faq-textarea" rows="2" placeholder="Opcional"></textarea>
            </div>
            <div class="faq-field">
                <label class="faq-label" for="cat-parent">Categoria Pai</label>
                <select id="cat-parent" class="faq-select faq-select-full">
                    <option value="">— Raiz —</option>
                    <?php foreach ($flatCats as $c): ?>
                    <option value="<?= (int)$c['categoryid'] ?>"><?= htmlspecialchars($c['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="faq-field">
                <label class="faq-label" for="cat-sort">Ordem</label>
                <input type="number" id="cat-sort" class="faq-input" value="0" min="0" style="width:80px">
            </div>
            <div style="display:flex;gap:6px">
                <button type="button" id="cat-save-btn" class="faq-btn faq-btn-primary">💾 Salvar</button>
                <button type="button" id="cat-cancel-btn" class="faq-btn faq-btn-outline" style="display:none">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Árvore de categorias -->
    <div style="flex:1">
        <?php if ($categories): ?>
        <table class="faq-table">
            <thead><tr><th>Nome</th><th>Pai</th><th>Ações</th></tr></thead>
            <tbody>
                <?php renderAdminTree($categories); ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="faq-empty"><div class="faq-empty-icon">📁</div><p>Nenhuma categoria criada.</p></div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== TAB ARTIGOS ===== -->
<?php elseif ($tab === 'articles'): ?>

<div class="faq-admin-section" style="margin-bottom:20px">
    <div class="faq-vs-title" style="margin-bottom:8px">Importar CSV em massa</div>
    <p style="font-size:12px;color:var(--faq-muted);margin:0 0 10px">
        Colunas (cabeçalho obrigatório): <code>title</code>, <code>content</code>, <code>categoria</code>
        (obrigatórias) — <code>content_type</code> (<code>texto</code>/<code>markdown</code>/<code>html</code>,
        padrão <code>markdown</code>), <code>tags</code> e <code>grupos</code> (nomes separados por <code>|</code>),
        <code>status</code> (<code>rascunho</code> padrão, ou <code>publicado</code>) — opcionais.
        A <code>categoria</code> precisa já existir (crie na aba Categorias antes de importar); tags novas são
        criadas automaticamente. Categorias existentes:
        <em><?= $flatCats ? htmlspecialchars(implode(', ', array_column($flatCats, 'name'))) : '(nenhuma)' ?></em>
    </p>
    <form id="faq-import-form" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <input type="file" id="faq-import-file" accept=".csv,text/csv" required>
        <select id="faq-import-delim" class="form-input">
            <option value=",">Delimitador: vírgula (,)</option>
            <option value=";">Delimitador: ponto e vírgula (;)</option>
        </select>
        <button type="submit" class="faq-btn faq-btn-primary faq-btn-sm">📤 Importar</button>
    </form>
    <div id="faq-import-results" style="margin-top:10px"></div>
</div>

<?php if ($articles): ?>
<table class="faq-table">
    <thead>
        <tr>
            <th>Título</th><th>Categoria</th><th>Autor</th><th>Status</th><th style="text-align:center">Views</th><th>Atualizado</th><th>Ações</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($articles as $art): ?>
        <?php $st = (int)$art['status']; $badge = $statusBadge[$st] ?? ['?','']; ?>
        <tr>
            <td><a href="?action=zbx.faq.view&articleid=<?= (int)$art['articleid'] ?>" class="faq-card-title" style="font-size:13px"><?= htmlspecialchars($art['title']) ?></a></td>
            <td><?= htmlspecialchars($art['category_name']??'—') ?></td>
            <td><?= htmlspecialchars($art['author_name'].' '.$art['author_surname']) ?></td>
            <td>
                <span class="faq-badge <?= $badge[1] ?>"><?= $badge[0] ?></span>
                <?php if (!empty($art['is_stale'])): ?>
                <span class="faq-badge faq-badge-review" title="Sem confirmação de revisão há mais de 180 dias">Desatualizado</span>
                <?php endif; ?>
            </td>
            <td style="text-align:center"><?= (int)($art['views_count'] ?? 0) ?></td>
            <td><?= date('d/m/Y H:i', (int)$art['updated_at']) ?></td>
            <td>
                <div class="faq-card-actions" style="border:none;padding:0;margin:0">
                    <?php if ($st === 2): ?>
                    <button type="button" class="faq-btn faq-btn-sm faq-btn-outline" onclick="articleMarkReviewed(<?= (int)$art['articleid'] ?>, this)">✓ Revisado</button>
                    <button type="button" class="faq-btn faq-btn-sm faq-btn-warning" onclick="articleArchive(<?= (int)$art['articleid'] ?>, this)">Arquivar</button>
                    <?php endif; ?>
                    <button type="button" class="faq-btn faq-btn-sm faq-btn-danger" onclick="articleDelete(<?= (int)$art['articleid'] ?>, this)">Excluir</button>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php if ($totalPages > 1): ?>
<div class="faq-pagination">
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
    <a href="?action=zbx.faq.admin&tab=articles&page=<?= $p ?>"
       class="faq-page-btn<?= $p===$page?' active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <span class="faq-page-info"><?= $total ?> artigo(s)</span>
</div>
<?php endif; ?>
<?php else: ?>
<div class="faq-empty"><div class="faq-empty-icon">📄</div><p>Nenhum artigo encontrado.</p></div>
<?php endif; ?>

<!-- ===== TAB NOTIFICAÇÕES ===== -->
<?php elseif ($tab === 'tags'): ?>
<div class="faq-admin-section">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
        <h3 style="margin:0">🏷️ Gerenciar Tags</h3>
        <span style="color:#888;font-size:13px">Tags sem uso podem ser removidas com segurança.</span>
    </div>
    <?php if ($tags): ?>
    <table class="faq-table">
        <thead><tr><th>Tag</th><th style="text-align:center;width:120px">Artigos</th><th style="width:100px">Ação</th></tr></thead>
        <tbody>
        <?php foreach ($tags as $tag): ?>
        <tr id="faq-tag-row-<?= (int)$tag['tagid'] ?>">
            <td><span class="faq-tag-chip" style="cursor:default"><?= htmlspecialchars($tag['name']) ?></span></td>
            <td style="text-align:center">
                <span style="background:<?= (int)$tag['usage_count']===0?'#fef2f2;color:#dc2626':'#f0fdf4;color:#16a34a' ?>;padding:2px 10px;border-radius:12px;font-size:12px;font-weight:600">
                    <?= (int)$tag['usage_count'] ?> artigo<?= (int)$tag['usage_count']!==1?'s':'' ?>
                </span>
            </td>
            <td>
                <button type="button" class="faq-btn faq-btn-sm faq-btn-danger"
                        onclick="faqDeleteTag(<?= (int)$tag['tagid'] ?>, '<?= htmlspecialchars($tag['name'],ENT_QUOTES) ?>', this)">
                    🗑 Excluir
                </button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="faq-empty">Nenhuma tag cadastrada.</p>
    <?php endif; ?>
</div>

<!-- ===== TAB RUNBOOKS ===== -->
<?php elseif ($tab === 'runbooks'): ?>
<div class="faq-admin-section">
    <p style="font-size:12px;color:var(--faq-muted);margin:0 0 16px">
        Vincula um artigo publicado a uma tag de trigger do Zabbix (nome, ou nome+valor). Quando o
        script <code>FAQ: Ver Runbooks</code> é acionado no menu de um evento (ver README), os artigos
        vinculados às tags daquele evento aparecem como "runbook relacionado". Deixe o campo
        <em>Valor</em> em branco pra casar com a tag independente do valor.
    </p>

    <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-bottom:20px;padding:14px;background:var(--faq-bg-alt);border-radius:var(--faq-radius)">
        <div class="faq-field" style="margin:0">
            <label class="faq-label" for="rb-article">Artigo</label>
            <select id="rb-article" class="faq-select" style="min-width:260px">
                <option value="">— Selecione —</option>
                <?php foreach ($pubArticles as $pa): ?>
                <option value="<?= (int)$pa['articleid'] ?>"><?= htmlspecialchars($pa['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="faq-field" style="margin:0">
            <label class="faq-label" for="rb-tag-name">Tag</label>
            <input type="text" id="rb-tag-name" class="faq-input" placeholder="ex: service" style="width:160px">
        </div>
        <div class="faq-field" style="margin:0">
            <label class="faq-label" for="rb-tag-value">Valor (opcional)</label>
            <input type="text" id="rb-tag-value" class="faq-input" placeholder="ex: api" style="width:160px">
        </div>
        <button type="button" id="rb-save-btn" class="faq-btn faq-btn-primary">💾 Vincular</button>
    </div>

    <?php if ($runbookLinks): ?>
    <table class="faq-table">
        <thead><tr><th>Artigo</th><th>Tag</th><th>Valor</th><th style="width:100px">Ação</th></tr></thead>
        <tbody>
        <?php foreach ($runbookLinks as $rl): ?>
        <tr id="faq-rb-row-<?= (int)$rl['runbook_tagid'] ?>">
            <td><a href="?action=zbx.faq.view&articleid=<?= (int)$rl['articleid'] ?>"><?= htmlspecialchars($rl['title']) ?></a></td>
            <td><code><?= htmlspecialchars($rl['tag_name']) ?></code></td>
            <td><?= $rl['tag_value'] !== null ? '<code>' . htmlspecialchars($rl['tag_value']) . '</code>' : '<em style="color:var(--faq-muted)">qualquer</em>' ?></td>
            <td>
                <button type="button" class="faq-btn faq-btn-sm faq-btn-danger"
                        onclick="faqDeleteRunbookLink(<?= (int)$rl['runbook_tagid'] ?>, this)">Excluir</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="faq-empty">Nenhum vínculo cadastrado ainda.</p>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'runbook_gaps'): ?>
<div>
    <p style="font-size:13px;color:var(--color-text-secondary,#666);margin-bottom:12px">
        Combinações de tag de evento real do Zabbix que já foram buscadas (pelo script
        <code>FAQ: Ver Runbooks</code>, ver README) e nenhuma vez acharam um artigo
        vinculado — problemas que o NOC enfrenta sem runbook nenhum.
    </p>
    <?php if ($runbookGaps): ?>
    <table class="faq-table">
        <thead><tr><th>Tag</th><th>Valor</th><th style="text-align:center">Buscas</th><th style="text-align:center">Eventos distintos</th><th>Última vez</th><th>Ações</th></tr></thead>
        <tbody>
            <?php foreach ($runbookGaps as $rg): ?>
            <tr>
                <td><code><?= htmlspecialchars($rg['tag_name']) ?></code></td>
                <td><?= $rg['tag_value'] !== null ? '<code>' . htmlspecialchars($rg['tag_value']) . '</code>' : '<em style="color:var(--faq-muted)">qualquer</em>' ?></td>
                <td style="text-align:center"><?= (int)$rg['miss_count'] ?></td>
                <td style="text-align:center"><?= (int)$rg['event_count'] ?></td>
                <td><?= date('d/m/Y H:i', (int)$rg['last_seen']) ?></td>
                <td>
                    <a class="faq-btn faq-btn-sm faq-btn-outline"
                       href="?action=zbx.faq.admin&tab=runbooks&tag_name=<?= rawurlencode($rg['tag_name']) ?>&tag_value=<?= rawurlencode($rg['tag_value'] ?? '') ?>">+ Vincular</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="faq-empty">Nenhuma lacuna registrada ainda.</p>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'searches'): ?>
<div>
    <p style="font-size:13px;color:var(--color-text-secondary,#666);margin-bottom:12px">
        Termos buscados que não acharam nenhum artigo — um jeito de descobrir o que o NOC
        procura e ainda não está documentado. Conta por termo exato (sem normalização).
    </p>
    <?php if ($searchMisses): ?>
    <table class="faq-table">
        <thead><tr><th>Termo buscado</th><th style="text-align:center">Vezes</th><th>Última vez</th><th>Ações</th></tr></thead>
        <tbody>
            <?php foreach ($searchMisses as $sm): ?>
            <tr>
                <td><?= htmlspecialchars($sm['query']) ?></td>
                <td style="text-align:center"><?= (int)$sm['miss_count'] ?></td>
                <td><?= date('d/m/Y H:i', (int)$sm['last_seen']) ?></td>
                <td>
                    <a class="faq-btn faq-btn-sm faq-btn-outline"
                       href="?action=zbx.faq.write.edit&title=<?= rawurlencode($sm['query']) ?>">+ Criar artigo</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="faq-empty">Nenhuma busca sem resultado registrada ainda.</p>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'notifications'): ?>
<div style="max-width:560px">
    <div class="faq-sb-section">
        <div class="faq-sb-title">Media Type para Notificações FAQ</div>
        <p style="font-size:13px;color:var(--color-text-secondary,#666);margin-bottom:12px">
            Crie um <strong>Media Type</strong> no Zabbix com o nome exato <code>FAQ Notifications</code> e configure o email/webhook desejado.
            O módulo FAQ usará automaticamente esse media type para notificar autores e revisores.
        </p>
        <?php if ($faqMediatype): ?>
        <div class="faq-msg faq-msg-ok">
            ✅ Media Type configurado: <strong><?= htmlspecialchars($faqMediatype['name']) ?></strong>
            (ID: <?= (int)$faqMediatype['mediatypeid'] ?>)
        </div>
        <?php else: ?>
        <div class="faq-msg faq-msg-err">
            ⚠️ Media Type "FAQ Notifications" não encontrado ou inativo.
        </div>
        <?php endif; ?>

        <div style="margin-top:14px">
            <div class="faq-sb-title">Media Types ativos disponíveis</div>
            <table class="faq-table">
                <thead><tr><th>ID</th><th>Nome</th></tr></thead>
                <tbody>
                    <?php foreach ($mediaTypes as $mt): ?>
                    <tr>
                        <td><?= (int)$mt['mediatypeid'] ?></td>
                        <td><?= htmlspecialchars($mt['name']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="margin-top:14px;padding:12px;background:var(--color-bg-alt,#f5f5f5);border-radius:4px;font-size:12px">
            <strong>Fluxo de notificações:</strong><br>
            📤 Artigo enviado para revisão → notifica <em>admins dos grupos</em><br>
            ✅ Artigo publicado → notifica <em>autor</em><br>
            ↩️ Artigo devolvido → notifica <em>autor</em> com comentário<br>
            ✏️ Artigo editado pelo revisor → notifica <em>autor</em>
        </div>
    </div>

    <div class="faq-sb-section" style="margin-top:16px">
        <div class="faq-sb-title">🗂️ Mirror Offline (Resiliência)</div>
        <p style="font-size:13px;color:var(--color-text-secondary,#666);margin-bottom:12px">
            Gera uma cópia estática (HTML puro, sem dependência do Zabbix) dos artigos publicados —
            pra continuar legível mesmo se o frontend estiver fora do ar. Rode também via cron
            (<code>scripts/faq_export.php</code>, ver README) pra manter atualizado sem depender de
            alguém clicar aqui.
        </p>
        <?php if ($lastExportAt): ?>
        <div class="faq-msg faq-msg-ok">
            ✅ Última exportação: <strong><?= date('d/m/Y H:i', (int)$lastExportAt) ?></strong>
        </div>
        <?php else: ?>
        <div class="faq-msg faq-msg-err">⚠️ Nenhuma exportação feita ainda.</div>
        <?php endif; ?>
        <button type="button" id="faq-export-btn" class="faq-btn faq-btn-primary faq-btn-sm" style="margin-top:8px">📤 Exportar agora</button>
    </div>
</div>
<?php endif; ?>

<!-- Dados para JS (categorias para edição) -->
<script>
var faqCatData = <?= json_encode(array_map(function($c){return ['categoryid'=>(int)$c['categoryid'],'name'=>$c['name'],'label'=>$c['label']];}, $flatCats)) ?>;
var faqAdminCsrf = <?= json_encode($csrf) ?>;
</script>

</div><!-- .faq-wrap -->
<?php include __DIR__ . '/faq.common.css.php'; ?>
<?php include __DIR__ . '/faq.common.js.php'; ?>
<script>
// Funções globais (acessíveis via onclick no HTML)
var _faqAdminCatId = 0;

function catEdit(id) {
    _faqAdminCatId = id;
    var cat = faqCatData.find(function(c){ return c.categoryid === id; });
    if (!cat) return;
    document.getElementById('cat-id').value = id;
    document.getElementById('cat-name').value = cat.name;
    document.getElementById('cat-form-title').textContent = 'Editar Categoria';
    document.getElementById('cat-cancel-btn').style.display = 'inline-flex';
    document.getElementById('cat-name').focus();
}

function catDelete(id, btn) {
    faqConfirmClick(btn, function(){
        fetch('zabbix.php?action=zbx.faq.admin.category.delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'categoryid=' + encodeURIComponent(id) + '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.category_delete || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            if (d.success) window.location.reload();
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ faqAdminMsg('Erro de comunicação.', false); });
    });
}

function articleDelete(id, btn) {
    faqConfirmClick(btn, function(){
        fetch('zabbix.php?action=zbx.faq.admin.article.delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'articleid=' + encodeURIComponent(id) + '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.article_delete || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            if (d.success) window.location.reload();
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ faqAdminMsg('Erro de comunicação.', false); });
    });
}

function articleMarkReviewed(id, btn) {
    btn.disabled = true;
    fetch('zabbix.php?action=zbx.faq.admin.article.markreviewed', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
        body: 'articleid=' + encodeURIComponent(id) + '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.mark_reviewed || '')
    }).then(function(r){ return r.json(); }).then(function(d){
        if (d.success) window.location.reload();
        else { btn.disabled = false; faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false); }
    }).catch(function(e){ btn.disabled = false; faqAdminMsg('Erro de comunicação.', false); });
}

function articleArchive(id, btn) {
    faqConfirmClick(btn, function(){
        // Chama o save de revisão com action=archive (status=3)
        fetch('zabbix.php?action=zbx.faq.review.save', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'articleid=' + encodeURIComponent(id) + '&submit_action=archive' +
                  '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.review_save || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            if (d.success) window.location.reload();
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ faqAdminMsg('Erro de comunicação.', false); });
    });
}

function faqDeleteRunbookLink(linkId, btn) {
    faqConfirmClick(btn, function(){
        fetch('zabbix.php?action=zbx.faq.admin.runbook.delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'runbook_tagid=' + linkId + '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.runbook_delete || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            if (d.success) { var row = document.getElementById('faq-rb-row-' + linkId); if (row) row.remove(); }
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(){ faqAdminMsg('Erro de comunicação.', false); });
    });
}

function faqAdminMsg(text, ok) {
    var div = document.getElementById('faq-messages');
    if (!div) return;
    div.innerHTML = '<div class="faq-msg ' + (ok ? 'faq-msg-ok' : 'faq-msg-err') + '">' + text + '</div>';
    setTimeout(function(){ div.innerHTML = ''; }, 6000);
}

document.addEventListener('DOMContentLoaded', function(){
    // Prefill do form de Runbooks vindo do atalho "+ Vincular" em Administração → Lacunas.
    var rbTagNameEl = document.getElementById('rb-tag-name');
    if (rbTagNameEl) {
        var qs = new URLSearchParams(window.location.search);
        if (qs.has('tag_name')) rbTagNameEl.value = qs.get('tag_name');
        if (qs.has('tag_value')) document.getElementById('rb-tag-value').value = qs.get('tag_value');
    }

    var saveBtn   = document.getElementById('cat-save-btn');
    var cancelBtn = document.getElementById('cat-cancel-btn');

    if (saveBtn) saveBtn.addEventListener('click', function(){
        var name   = document.getElementById('cat-name').value.trim();
        var desc   = document.getElementById('cat-desc').value.trim();
        var parent = document.getElementById('cat-parent').value;
        var sort   = document.getElementById('cat-sort').value;
        if (!name) { faqAdminMsg('Nome é obrigatório.', false); return; }

        var body = 'name=' + encodeURIComponent(name) +
                   '&description=' + encodeURIComponent(desc) +
                   '&parent_id=' + encodeURIComponent(parent || '') +
                   '&sort_order=' + encodeURIComponent(sort) +
                   '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.category_save || '');
        if (_faqAdminCatId > 0) body += '&categoryid=' + _faqAdminCatId;

        var btn = this; btn.disabled = true; btn.textContent = 'Salvando...';
        fetch('zabbix.php?action=zbx.faq.admin.category.save', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: body
        }).then(function(r){ return r.json(); }).then(function(d){
            btn.disabled = false; btn.textContent = '💾 Salvar';
            if (d.success) window.location.reload();
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ btn.disabled = false; faqAdminMsg('Erro: ' + e, false); });
    });

    if (cancelBtn) cancelBtn.addEventListener('click', function(){
        _faqAdminCatId = 0;
        document.getElementById('cat-id').value = 0;
        document.getElementById('cat-name').value = '';
        document.getElementById('cat-desc').value = '';
        document.getElementById('cat-sort').value = 0;
        document.getElementById('cat-form-title').textContent = 'Nova Categoria';
        this.style.display = 'none';
    });

    var rbSaveBtn = document.getElementById('rb-save-btn');
    if (rbSaveBtn) rbSaveBtn.addEventListener('click', function(){
        var articleId = document.getElementById('rb-article').value;
        var tagName   = document.getElementById('rb-tag-name').value.trim();
        var tagValue  = document.getElementById('rb-tag-value').value.trim();
        if (!articleId) { faqAdminMsg('Selecione um artigo.', false); return; }
        if (!tagName)   { faqAdminMsg('Informe o nome da tag.', false); return; }

        var btn = this; btn.disabled = true; btn.textContent = 'Salvando...';
        fetch('zabbix.php?action=zbx.faq.admin.runbook.save', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'articleid=' + encodeURIComponent(articleId) +
                  '&tag_name=' + encodeURIComponent(tagName) +
                  '&tag_value=' + encodeURIComponent(tagValue) +
                  '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.runbook_save || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            btn.disabled = false; btn.textContent = '💾 Vincular';
            if (d.success) window.location.reload();
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ btn.disabled = false; btn.textContent = '💾 Vincular'; faqAdminMsg('Erro de comunicação.', false); });
    });

    var exportBtn = document.getElementById('faq-export-btn');
    if (exportBtn) exportBtn.addEventListener('click', function(){
        var btn = this; btn.disabled = true; btn.textContent = 'Exportando...';
        fetch('zabbix.php?action=zbx.faq.admin.export', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: '_csrf_token=' + encodeURIComponent(faqAdminCsrf.export || '')
        }).then(function(r){ return r.json(); }).then(function(d){
            btn.disabled = false; btn.textContent = '📤 Exportar agora';
            if (d.success) { faqAdminMsg(d.count + ' artigo(s) exportado(s).', true); setTimeout(function(){ window.location.reload(); }, 1500); }
            else faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }).catch(function(e){ btn.disabled = false; btn.textContent = '📤 Exportar agora'; faqAdminMsg('Erro de comunicação.', false); });
    });
});

function faqDeleteTag(tagId, tagName, btn) {
    btn.disabled = true;
    fetch('zabbix.php?action=zbx.faq.admin.tag.delete', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},
        body: 'tagid=' + tagId + '&_csrf_token=' + encodeURIComponent(faqAdminCsrf.tag_delete || '')
    })
    .then(function(r){ return r.json(); })
    .then(function(d){
        if (d.success) {
            var row = document.getElementById('faq-tag-row-' + tagId);
            if (row) row.remove();
        } else {
            btn.disabled = false;
            faqAdminMsg('Erro: ' + (d.error || 'Falha.'), false);
        }
    })
    .catch(function(){ btn.disabled = false; faqAdminMsg('Erro de comunicação.', false); });
}

(function(){
    var form = document.getElementById('faq-import-form');
    if (!form) return;
    form.addEventListener('submit', function(ev){
        ev.preventDefault();
        var fileInput = document.getElementById('faq-import-file');
        var resultsEl = document.getElementById('faq-import-results');
        if (!fileInput.files.length) { faqAdminMsg('Escolha um arquivo CSV.', false); return; }

        var fd = new FormData();
        fd.append('csv_file', fileInput.files[0]);
        fd.append('delimiter', document.getElementById('faq-import-delim').value);
        fd.append('_csrf_token', faqAdminCsrf.article_import || '');

        var btn = form.querySelector('button[type="submit"]');
        btn.disabled = true; btn.textContent = 'Importando...';
        resultsEl.innerHTML = '';

        fetch('zabbix.php?action=zbx.faq.admin.article.import', {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: fd
        }).then(function(r){ return r.json(); }).then(function(d){
            btn.disabled = false; btn.textContent = '📤 Importar';
            if (!d.success) { faqAdminMsg('Erro: ' + (d.error || 'Falha na importação.'), false); return; }

            var escHtml = function(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); };
            var html = '<div class="faq-msg faq-msg-ok" style="margin-bottom:6px">' +
                       d.created + ' artigo(s) importado(s) com sucesso.</div>';
            if (d.errors && d.errors.length) {
                html += '<div class="faq-msg faq-msg-err" style="white-space:normal">' +
                        d.errors.length + ' linha(s) com erro:<ul style="margin:6px 0 0 18px">';
                d.errors.forEach(function(e){
                    html += '<li>Linha ' + (e.row|0) + ': ' + escHtml(e.message) + '</li>';
                });
                html += '</ul></div>';
            }
            resultsEl.innerHTML = html;
            if (d.created > 0) setTimeout(function(){ window.location.reload(); }, 2500);
        }).catch(function(){
            btn.disabled = false; btn.textContent = '📤 Importar';
            faqAdminMsg('Erro de comunicação.', false);
        });
    });
})();
</script>
