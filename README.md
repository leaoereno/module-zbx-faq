# module-zbx-faq

**Base de Conhecimento FAQ** para Zabbix 7.0 LTS — módulo frontend em PHP com fluxo completo de criação, revisão, publicação e administração de artigos.

Desenvolvido por [Rafael M. A. Leão Ereno](https://github.com/leaoereno)

---

## Funcionalidades

- Artigos em **Markdown**, **HTML** ou **texto puro** com toolbar de edição
- **Fluxo editorial**: Rascunho → Em Revisão → Publicado / Rejeitado → Arquivado
- **Segmentação por grupo**: artigos visíveis apenas para grupos específicos do Zabbix
- **Tags** para categorização e busca
- **Upload de mídias** (imagens, PDFs, documentos) vinculadas ao artigo — com auto-save de rascunho
- **Histórico de revisões** com rastreabilidade completa
- **Notificações HTML por e-mail** via SMTP relay com ícones e cores por evento
- **Hierarquia de categorias** com subcategorias
- Integração nativa com **roles e grupos** do Zabbix 7.0
- **Runbooks vinculados**: artigos associados a tags de trigger aparecem no menu de evento de Monitoring → Problems
- **Mirror offline**: export estático (HTML puro) dos artigos publicados, pra resiliência se o frontend cair
- **Vencimento de artigos**: badge de "desatualizado" + lembrete por e-mail pra artigos publicados sem revisão confirmada há 180 dias
- **Feedback loop de busca**: toda busca sem resultado fica registrada, com atalho pra criar o artigo faltante
- **Artigos relacionados**: artigos que compartilham tags aparecem na sidebar de qualquer artigo
- **Lacunas de runbook**: registra problemas reais do Zabbix sem nenhum artigo vinculado, com feedback "isso ajudou?" e relatório semanal por e-mail
- **Widget de Dashboard** (`widget/`, módulo à parte — ver seção própria): artigos mais acessados, lacunas de runbook e buscas sem resultado direto num dashboard do Zabbix

---

## Regras de Negócio

### Visibilidade de Artigos

| Usuário | Vê |
|---|---|
| User (qualquer grupo) | Artigos publicados do seu grupo |
| Admin (qualquer grupo) | Artigos publicados do seu grupo |
| SuperAdmin | Todos os artigos, incluindo sem grupo |

> Artigos **sem grupo definido** são visíveis apenas para SuperAdmin.

### Submenus e Permissões

| Submenu | Quem acessa |
|---|---|
| **Artigos** | Todos os usuários autenticados |
| **Escrever Artigo** | Todos os usuários autenticados |
| **Revisão** | Admin (type ≥ 2) — apenas artigos do próprio grupo |
| **Administração** | SuperAdmin (type = 3) — acesso total |

### Fluxo de Status

```
Rascunho (0) → Em Revisão (1) → Publicado (2)
                             ↘ Rejeitado (4) → autor corrige → Em Revisão
Publicado (2) → Arquivado (3)  [apenas SuperAdmin]
```

---

## Requisitos

| Componente | Versão |
|---|---|
| Zabbix Frontend | 7.0 LTS |
| PHP | 8.0+ |
| MariaDB / MySQL | 10.5+ |
| curl | com suporte a SMTP |
| SMTP Relay | Postfix ou similar |

---

## Instalação

### 1. Clonar

```bash
cd /usr/share/zabbix/modules
git clone https://github.com/leaoereno/module-zbx-faq.git
```

### 2. Banco de dados

```bash
mysql -u zabbix -p zabbix < module-zbx-faq/install.sql
mysql -u zabbix -p zabbix < module-zbx-faq/role_rule.sql
```

### 3. Diretório de mídias

```bash
mkdir -p /usr/share/zabbix/modules/module-zbx-faq/assets/media
chown apache:apache /usr/share/zabbix/modules/module-zbx-faq/assets/media
chmod 755 /usr/share/zabbix/modules/module-zbx-faq/assets/media
```

### 4. Media type para notificações

```sql
INSERT INTO media_type
    (mediatypeid, type, name, smtp_server, smtp_helo, smtp_email,
     smtp_port, message_format, status, script, exec_path,
     maxsessions, maxattempts, attempt_interval, timeout, description)
VALUES (
    (SELECT t.mx+1 FROM (SELECT MAX(mediatypeid) AS mx FROM media_type) t),
    0, 'FAQ Notifications',
    '192.168.0.150', 'localhost', 'seu-email@gmail.com',
    25, 1, 0, '', '', 1, 3, '10s', '30s',
    'Notificacoes do modulo FAQ'
);
```

Configure o remetente em `actions/FaqPermission.php` (busca por `rafaelereno@gmail.com`) e adicione o media type aos usuários em **Usuários → Mídias**.

### 5. Ativar no Zabbix

**Administração → Geral → Módulos** → Verificar atualizações → Ativar **FAQ**.

### 6. Cron do mirror offline (opcional, recomendado)

```bash
chown apache:apache /usr/share/zabbix/modules/module-zbx-faq/assets/offline-mirror

# crontab do usuário que roda o PHP (ex.: apache) — ajuste o --output se quiser
# gerar fora do servidor do Zabbix (ver seção "Mirror Offline" abaixo)
0 6 * * * php /usr/share/zabbix/modules/module-zbx-faq/scripts/faq_export.php \
    >> /var/log/faq-export.log 2>&1
```

Sem o cron, o export só roda quando alguém clica em "Exportar agora" em
Administração → Notificações.

### 7. Widget de Dashboard (opcional)

```bash
cd /usr/share/zabbix/modules
ln -s module-zbx-faq/widget module-zbx-faq-widget
```

Depois, **Administração → Geral → Módulos** → Verificar atualizações → Ativar
**FAQ — Insights**. Ver `widget/README.md` para detalhes (é um módulo Zabbix separado,
obrigatório pelo próprio framework de widgets — não dá pra misturar no manifest do
módulo principal).

---

## Notificações por E-mail

| Evento | Ícone | Cor | Destinatário |
|---|---|---|---|
| Enviado para revisão | 📤 | Azul `#2563eb` | Admins do grupo |
| Publicado | ✅ | Verde `#16a34a` | Autor |
| Rejeitado/devolvido | ❌ | Vermelho `#dc2626` | Autor |
| Editado pelo revisor | ✏️ | Âmbar `#d97706` | Autor |

---

## Runbooks vinculados (tags de trigger → artigos)

Artigos publicados podem ser vinculados a uma tag de trigger do Zabbix (nome, ou
nome+valor) em **Administração → Runbooks** (SuperAdmin). Quando um analista do NOC abre
o menu de um evento em **Monitoring → Problems** e aciona o script configurado abaixo, o
FAQ mostra os artigos vinculados às tags daquele evento — o runbook aparece direto a
partir do alerta, sem precisar procurar na FAQ.

### Registrar o script no Zabbix (passo manual, uma vez por instalação)

O módulo **não** cria esse script automaticamente — a tabela `scripts` do Zabbix varia de
colunas entre versões/patches, e um `INSERT` errado nela quebra o menu de evento de forma
silenciosa. Cadastre manualmente:

**Administração → Scripts → Create script**
| Campo | Valor |
|---|---|
| Name | `FAQ: Ver Runbooks` |
| Scope | *Manual event action* |
| Menu path | `FAQ/` (opcional, só organiza o menu) |
| Type | *URL* |
| URL | `zabbix.php?action=zbx.faq.runbook&eventid={EVENT.ID}` |
| Open in new window | Sim |

Depois disso, o script aparece no menu de contexto (clique no horário/descrição) de
qualquer evento em Monitoring → Problems.

### Como funciona o casamento de tags

O vínculo é feito contra as tags do **evento** (`event_tag`, não as tags herdadas de item,
que não entram nesse matching). Um vínculo com **Valor** em branco casa com a tag
independente do valor (`service` casa com `service=api`, `service=db`, etc.); um vínculo
com valor preenchido só casa com aquele valor exato. Só artigos **publicados** e visíveis
pro grupo do usuário aparecem como resultado — a mesma regra de visibilidade da listagem
normal de artigos.

### Lacunas: problemas sem runbook, e feedback de quem usou

Toda vez que o script de evento é acionado e **nenhum** artigo é encontrado pras tags
daquele evento, fica registrado em `zbx_faq_runbook_miss` — o mesmo loop de feedback da
busca manual (ver "Feedback loop de busca" abaixo), só que do lado dos **incidentes
reais**, não de texto digitado. **Administração → Lacunas** agrupa isso por tag
(`tag_name`/`tag_value`), mostrando quantas buscas e quantos eventos distintos cada
combinação já gerou sem documentação, com atalho "+ Vincular" que abre a aba Runbooks
com a tag já preenchida.

Quando um runbook **é** encontrado a partir de um evento, cada artigo mostrado ganha um
par de botões 👍/👎 ("Isso ajudou a resolver?") — fica em `zbx_faq_runbook_feedback`,
associado ao artigo + evento + usuário (um voto por combinação, atualizável). É o único
sinal de qualidade real de uso em incidente que o módulo tem hoje; sem ele, "views" conta
só quantas vezes a página abriu, não se o conteúdo realmente ajudou.

Relatório semanal: `scripts/faq_maintenance.php --gaps-report` resume as lacunas dos
últimos `--gaps-days` (padrão 7) e manda por e-mail pra todo SuperAdmin com a Media Type
"FAQ Notifications" configurada. Ver seção "Vencimento de artigos" abaixo pro cron.

---

## Mirror Offline (resiliência operacional)

Se o frontend do Zabbix cair, o NOC perde acesso justo ao manual que explicaria como
resolver. O módulo gera uma cópia estática (HTML puro, CSS e JS inline, sem nenhuma
dependência do Zabbix) dos artigos publicados, pra ficar legível mesmo com o frontend
fora do ar — desde que o mirror em si esteja acessível por outro caminho.

- **Botão manual**: Administração → Notificações → "📤 Exportar agora" (SuperAdmin).
- **Cron**: `scripts/faq_export.php`, standalone — conecta direto no MariaDB via
  `mysqli`, lendo as credenciais do `zabbix.conf.php` do frontend, sem depender do
  Zabbix estar de pé pra rodar. Ver passo 6 da instalação.
  ```bash
  php scripts/faq_export.php [--config=/etc/zabbix/web/zabbix.conf.php] [--output=/caminho]
  ```
- **Saída padrão**: `assets/offline-mirror/` dentro do próprio módulo — funciona de
  fábrica, mas **não resolve** o cenário "servidor do Zabbix inteiro fora do ar". Pra
  resiliência de verdade, aponte `--output` pra fora desse servidor, ou sincronize o
  diretório gerado pra outro lugar depois do export (rsync pra outro host, outro
  servidor web estático, um compartilhamento de rede) — isso é decisão de
  infraestrutura, fora do que o script controla.
- Markdown é renderizado no navegador por um JS mínimo embutido em cada página
  exportada (cópia enxuta do `faqMd()` do módulo) — de propósito, pro mirror abrir e
  funcionar sozinho, sem nenhum arquivo do módulo vivo por perto.

---

## Vencimento de artigos

Artigo publicado não é revisado automaticamente — com o tempo, um runbook pode ficar
desatualizado sem ninguém perceber. Em Administração → Artigos, Admin/SuperAdmin tem um
botão **"✓ Revisado"** que confirma "ainda está correto", sem precisar editar o conteúdo
(fica registrado no Histórico como "Revisão confirmada sem alterações"). Um artigo
publicado sem essa confirmação (ou sem edição) há mais de **180 dias** ganha o badge
**Desatualizado** na listagem.

- **Lembrete por e-mail**: `scripts/faq_maintenance.php` (CLI standalone, mesmo padrão de
  conexão do `faq_export.php`) varre os artigos vencidos e envia um lembrete ao autor —
  no máximo uma vez a cada 30 dias por artigo, pra não spamar.
  ```bash
  php scripts/faq_maintenance.php [--stale-days=180] [--remind-days=30]
  ```
  Cron sugerido:
  ```bash
  0 7 * * *   php /usr/share/zabbix/modules/module-zbx-faq/scripts/faq_maintenance.php \
      >> /var/log/faq-maintenance.log 2>&1
  0 8 * * MON php /usr/share/zabbix/modules/module-zbx-faq/scripts/faq_maintenance.php --gaps-report \
      >> /var/log/faq-maintenance.log 2>&1
  ```
  A segunda linha (semanal) manda o relatório de lacunas de runbook — ver "Lacunas:
  problemas sem runbook" acima. As duas invocações são independentes: rodar as duas no
  mesmo dia não duplica lembrete de vencimento (`--remind-days` já evita isso).

---

## Feedback loop de busca

Toda busca que não acha nenhum artigo (depois do fallback FULLTEXT → LIKE) fica
registrada em `zbx_faq_search_miss` — sem normalização de termo, best-effort (se o
INSERT falhar por qualquer motivo, a busca continua funcionando normalmente, só não
fica registrada). Administração → Buscas lista os termos mais procurados sem resultado
(`GROUP BY query ORDER BY COUNT(*) DESC`), com um atalho "+ Criar artigo" que abre o
editor já com o título pré-preenchido com o termo buscado.

## Artigos relacionados

Na página de qualquer artigo, uma seção "Artigos Relacionados" na sidebar lista até 5
outros artigos publicados que compartilham pelo menos uma tag com o atual — ordenados
por quantidade de tags em comum. Sem schema novo (reaproveita
`zbx_faq_article_tag`/`zbx_faq_tag`), respeitando a mesma segmentação por grupo das
listagens normais.

---

## Widget de Dashboard

Pasta `widget/` — um **módulo Zabbix separado** (manifest próprio com
`"type": "widget"`, namespace `ZbxFaqWidget`), porque é assim que o framework de
widgets de Dashboard do Zabbix 7.0 funciona: não dá pra registrar um widget dentro do
manifest de um módulo de página normal. Mesmo repositório, instalação à parte (symlink,
ver passo 7 da instalação acima) — detalhes e limitações conhecidas em
[`widget/README.md`](widget/README.md).

Mostra três modos (configuráveis no próprio widget): artigos mais acessados, lacunas de
runbook e buscas sem resultado — os dois últimos restritos a SuperAdmin. Só lê as
tabelas `zbx_faq_*` do módulo principal (nenhuma tabela própria), com a mesma
segmentação por grupo da listagem normal de artigos.

---

## Notas Técnicas

### `submit_action` vs `action`
O Zabbix usa `$_REQUEST['action']` para roteamento. Nunca envie `action` no body do POST — use `submit_action`.

### `type="button"` obrigatório
Todo `<button>` com `onclick` precisa de `type="button"`. Sem isso, o listener global do Zabbix (`zabbix.php:1340`) intercepta o clique.

### `confirm()` / `alert()` bloqueados
O Firefox bloqueia `confirm()` e `alert()` no contexto do Zabbix. Use mensagens inline com `showMsg()`.

### JS inline obrigatório
O F5 BIG-IP de produção bloqueia `.js` estáticos. Todo JS deve ser inline nas views PHP.

### Grupos preservados na publicação
O `saveTagsAndGroups` usa `hasInput('groups')` para só atualizar grupos se foram explicitamente enviados no POST — evita que a publicação pelo revisor apague os grupos definidos pelo autor.

### IDs customizados
Use `MAX(id)+1` para tabelas `zbx_faq_*`. Nunca use `\DB::reserveIds()` para tabelas customizadas.

---

## Changelog

### widget/ v1.0.0 (2026-12-04)

- Novo módulo separado `widget/` — widget de Dashboard "FAQ — Insights" (manifest
  próprio, `"type": "widget"`, namespace `ZbxFaqWidget`). Três modos: artigos mais
  acessados, lacunas de runbook e buscas sem resultado (os dois últimos SuperAdmin-only).
  Estrutura seguida à risca do tutorial oficial de widgets do Zabbix 7.0 (`Widget.php`,
  `includes/WidgetForm.php`, `actions/WidgetView.php`, `views/widget.view.php` +
  `widget.edit.php`, `assets/js/class.widget.js`). Instalação via symlink — ver
  `widget/README.md`. Não testado contra Zabbix/MariaDB ao vivo; validar no lab antes de
  produção, inclusive se o F5 bloqueia o `.js` estático desse caminho específico.

### v2.12.5 (2026-12-04)

**Fix de UI:** botão "Exportar" (`zbx.faq.view.php`) ficava mais largo que o conteúdo
(ícone+texto), com o texto grudado à esquerda em vez de centralizado — provável herança
de `min-width`/alinhamento do CSS nativo de `<button>` do Zabbix. `.faq-print-btn` agora
usa `display:inline-flex` com `align-items`/`justify-content:center`, independente de
qualquer largura herdada.

### v2.12.4 (2026-12-04)

**Fix crítico de produção:** `zbx.faq.view.php` (visualização pública do artigo) jogava
HTTP 500 — página inteira sem o menu/layout do Zabbix, só o corpo do artigo — em qualquer
artigo publicado que tivesse pelo menos uma tag. Causa: `getArticleTags()`
(`FaqPermission.php`) sempre devolveu array simples de strings (como é usado em
`review.php`, `articles.php`, `write.edit.php`), mas o loop de tags em `zbx.faq.view.php`
acessava `$tag['name']` como se cada item fosse um array associativo — acesso de offset
inválido numa string, fatal nesse ambiente. Corrigido para usar `$tag` diretamente, igual
ao resto do código. Reproduzido e confirmado ao vivo (HTTP 500 na requisição principal,
nada após "Tags:" no corpo da resposta) antes da correção.

### v2.12.3 (2026-12-04)

**Ajustes de UI (listas de artigos):**
- Botão "Exportar" em `zbx.faq.view.php`: o emoji 🖨️ renderizava com orientação estranha
  em alguns navegadores/fontes do Windows. Trocado por 📤 (mesmo ícone já usado em
  "Exportar agora" na Administração).
- Colunas "Categoria" (em `zbx.faq.write.php` e `zbx.faq.review.php`) e o texto "Em
  análise" (em `zbx.faq.write.php`) eram texto solto, destoando da coluna "Status", que
  já usa o componente de badge/pill. Agora usam o mesmo componente (`faq-badge`), com
  duas variantes novas: `faq-badge-category` (📁, tom índigo) e `faq-badge-pending`
  (neutro), definidas em `faq.common.css.php`.

### v2.12.2 (2026-12-04)

**Sanitizador de HTML (content_type=2) ampliado:** artigos HTML completos, com `<style>`
escopado por classe e acordeões `<details>/<summary>`, saíam totalmente sem estilo e sem
a estrutura de acordeão — `sanitizeFaqHtml()` (`FaqPermission.php`) removia essas tags por
não estarem na whitelist, e removia o atributo `class` de qualquer elemento. Agora
`style`/`details`/`summary` são permitidos e os atributos `class`/`open` também, tanto no
sanitizador do servidor quanto no preview local (`faqSanitizePreviewHtml()` em
`faq.common.js.php`). O conteúdo de `<style>` ainda passa por um filtro de padrões
perigosos (`javascript:`/`vbscript:`/`@import`/`expression()`); `on*=""` e esquemas
perigosos em `href`/`src` continuam bloqueados.

### v2.12.1 (2026-12-04)

**Fix crítico de produção:** `ALTER TABLE ... ADD COLUMN IF NOT EXISTS` quebrava com erro
de sintaxe em servidores MySQL/MariaDB que não suportam essa cláusula — a migração
v4_staleness falhava em toda requisição (banner de erro vermelho em qualquer página do
Zabbix, não só nas do FAQ, porque `Module::init()` roda sempre). Removido "IF NOT
EXISTS" de todo `ADD COLUMN`/`ADD INDEX` (em `Module.php` e `install.sql`) — a checagem
de existência já é feita via `information_schema` antes de rodar, então a cláusula era
redundante mesmo. Nenhuma mudança de schema, só a sintaxe do SQL.

### v2.12.0 (2026-12-04)

**Lacunas de runbook — feedback loop do lado dos incidentes reais:**
- Novas tabelas `zbx_faq_runbook_miss` (toda busca de runbook por tag de evento que não
  achou artigo) e `zbx_faq_runbook_feedback` (👍/👎 por artigo+evento+usuário). Nova
  action `zbx.faq.runbook.feedback`.
- `FaqRunbook::doAction()` agora loga a lacuna (best-effort) e expõe os botões "Isso
  ajudou a resolver?" em `zbx.faq.runbook.php` quando há artigos encontrados a partir
  de um evento real.
- Nova aba "🧩 Lacunas" em Administração — agrupa por tag, com atalho "+ Vincular" que
  pré-preenche o form da aba Runbooks (via query string, lido em JS).
- `scripts/faq_maintenance.php` ganha a flag `--gaps-report`: resumo semanal por e-mail
  pros SuperAdmins com as combinações de tag mais buscadas sem runbook. Refatorado
  `faqSendStaleMail()` → `faqSendMail()` (ícone/cor configuráveis), reaproveitado pelos
  dois tipos de e-mail do script.

### v2.11.0 (2026-12-04)

**Artigos relacionados:**
- `FaqView::getRelatedArticles()` — artigos publicados+visíveis que compartilham tag
  com o atual, `ORDER BY` quantidade de tags em comum, sem schema novo. Nova seção
  "Artigos Relacionados" na sidebar de `zbx.faq.view.php` — a sidebar, que antes só
  renderizava pra Admin/SA, agora aparece pra qualquer usuário quando há relacionados.

### v2.10.0 (2026-12-04)

**Feedback loop de busca:**
- Nova tabela `zbx_faq_search_miss`. `FaqArticles::logSearchMiss()` registra (best-effort)
  toda busca sem resultado.
- Nova aba "🔍 Buscas" em Administração — lista os termos mais procurados sem resultado,
  com atalho "+ Criar artigo" (`zbx.faq.write.edit?title=...`, novo prefill de título pra
  artigo ainda não salvo).

### v2.9.0 (2026-12-04)

**Vencimento de artigos:**
- Novas colunas `zbx_faq_article.reviewed_at`/`stale_notified_at`. Nova action
  `zbx.faq.admin.article.markreviewed` (botão "✓ Revisado" em Administração → Artigos,
  Admin/SA) que confirma a revisão sem editar o conteúdo — fica registrado no Histórico
  como "Revisão confirmada sem alterações".
- Badge "Desatualizado" na listagem de artigos quando um publicado passa 180 dias sem
  `reviewed_at` (ou `published_at`, pra quem nunca confirmou).
- Novo script CLI `scripts/faq_maintenance.php` — varre artigos vencidos e envia
  lembrete por e-mail ao autor, no máximo uma vez a cada 30 dias por artigo. Lógica de
  conexão com o banco extraída pra `includes/FaqCliDb.php`, compartilhada com
  `faq_export.php`.

### v2.8.0 (2026-12-04)

**Mirror offline (resiliência operacional):**
- Novo script CLI standalone `scripts/faq_export.php` — exporta os artigos publicados
  pra HTML estático auto-contido, conectando direto no MariaDB via `mysqli` (lendo
  `zabbix.conf.php`), sem depender do bootstrap do Zabbix nem do frontend estar de pé.
- Lógica de renderização extraída pra `includes/FaqExportRenderer.php` (sem namespace,
  sem tocar em `DBselect`/`DBfetch`/`CController`) — reaproveitada tanto pelo script CLI
  quanto pela nova action `zbx.faq.admin.export` (botão "Exportar agora" em
  Administração → Notificações, SuperAdmin-only).
- Markdown renderizado no navegador por uma cópia enxuta do `faqMd()` do módulo,
  embutida inline em cada página exportada — o mirror precisa abrir e funcionar
  sozinho, sem nenhum arquivo do módulo vivo por perto.

### v2.7.0 (2026-12-04)

**Runbooks vinculados a tags de trigger:**
- Nova tabela `zbx_faq_runbook_tag` (artigo ↔ tag_name/tag_value), nova aba
  "Runbooks" em Administração (SuperAdmin-only) pra gerenciar os vínculos, e nova
  action pública `zbx.faq.runbook` que lista os artigos publicados vinculados às tags
  de um evento (`event_tag`) ou a um par tag/valor explícito — ver seção "Runbooks
  vinculados" acima pro passo manual de registrar o script no Zabbix.
- `ensureSchema()` (instalação automática ao habilitar o módulo) refatorado de um
  marker único pra uma migração nomeada por versão (`.schema_v1_base`,
  `.schema_v2_runbooks`, ...) — corrige um upgrade que não rodava: antes, num
  servidor onde o schema já tinha sido instalado, nenhum statement novo (como o
  `role_rule` das 3 actions desta versão) seria aplicado automaticamente num `git
  pull`, só via `role_rule.sql` manual.

**Correções de revisão (UX, permissões e fluxo editorial):**
- Confirmação em dois cliques (`faqConfirmClick`, extraído de `faqDeleteMedia`) nos
  botões de excluir categoria/artigo e arquivar na Administração, que antes
  disparavam a ação destrutiva com um clique só.
- Override `!important` em `select.faq-select` contra a maior especificidade do CSS
  global do Zabbix (altura/padding quebrados sem isso).
- `FaqReviewSave`: `archive` agora exige Super Admin de fato (antes só a UI escondia
  o botão de um Admin comum), e `publish`/`reject`/`archive` validam o status atual
  do artigo antes de aplicar a transição.

### v2.6.0 (2026-12-04)

**Importação em massa de artigos (CSV):**
- Nova seção na aba Artigos da Administração (SuperAdmin-only) com upload de CSV.
- Colunas: `title`, `content`, `categoria` (obrigatórias); `content_type`
  (`texto`/`markdown`/`html`, padrão `markdown`), `tags` e `grupos` (nomes separados por
  `|`), `status` (`rascunho` padrão ou `publicado`) — opcionais.
- Cada linha é processada e commitada independentemente — uma linha com categoria ou grupo
  inexistente não aborta o lote inteiro, só essa linha (erro reportado com o número da
  linha). Tags novas são criadas automaticamente; categoria e grupos precisam já existir
  (nomes resolvidos por match exato case-insensitive).
- Detecta e converte automaticamente CSV exportado em Windows-1252 pelo Excel (comum em
  pt-BR) para UTF-8, e remove BOM se presente — sem isso acento vira caractere quebrado.
  Suporta `,` e `;` como delimitador. Limite de 1000 linhas e 5MB por importação.
- Nova action `zbx.faq.admin.article.import`, reaproveita a mesma lógica de tags/grupos do
  editor normal (`FaqPermission::applyTagsAndGroups`, extraída de `saveTagsAndGroups`).
  Testado com CSV multi-linha entre aspas, delimitador `;`, categoria/grupo inexistente,
  linha vazia no meio, acentos em Windows-1252 e BOM UTF-8.

### v2.5.0 (2026-12-04)

**Novas funcionalidades:**
- **Diff visual entre revisões**: nova action `zbx.faq.revision.diff` — cada entrada do
  Histórico (na visualização do artigo e na tela de revisão) ganhou um link "Ver
  alterações" que mostra o que mudou linha a linha (LCS, igual um diff de código), com
  opção de comparar com a revisão anterior ou com a versão atual do artigo. Permissão
  igual à de quem já vê o Histórico hoje (SuperAdmin ou revisor do grupo do artigo).
- **Exportar/Imprimir artigo**: botão "🖨️ Exportar" na visualização do artigo chama
  `window.print()`; CSS `@media print` esconde sidebar/breadcrumb/botão e deixa só o
  conteúdo — usa o "Salvar como PDF" nativo do navegador em vez de uma dependência de PDF
  no servidor (módulo não tem Composer/vendor).
- **Contador de visualizações**: nova coluna `views_count`, incrementada a cada acesso a
  um artigo; exibida na sidebar da visualização e como coluna na lista de artigos da
  Administração — base para identificar os mais acessados.

### v2.4.0 (2026-12-04)

**Busca por palavra com índice FULLTEXT:**
- `FaqArticles` tenta `MATCH(title, content) AGAINST (... IN BOOLEAN MODE)` primeiro (usa
  índice, aceita múltiplas palavras com prefixo) e só cai para `LIKE '%...%'` (sem índice) se
  a busca fulltext não retornar nada — preserva a busca por substring/frase literal de antes
  sem regressão, só troca o caminho feliz para um mais rápido.
- Novo índice `ft_faq_art_search` em `(title, content)` no `install.sql`, aditivo e
  idempotente (`ADD FULLTEXT INDEX IF NOT EXISTS`) — não quebra instalação em banco que já
  tenha a tabela, e a ausência dele (ex. versão de MariaDB mais antiga) só desativa o atalho
  rápido, nunca a busca em si.

**Segurança (continuação):**
- Preview de HTML no editor (`write.edit.php`/`review.edit.php`) jogava o conteúdo digitado
  direto em `innerHTML` sem sanitização — self-XSS (mesmo usuário), mas inconsistente com o
  resto do módulo. Novo `faqSanitizePreviewHtml()` em `faq.common.js.php` (via `DOMParser`)
  replica a mesma política do `sanitizeFaqHtml()` do servidor: remove `script/style/iframe/
  object/embed/form`, mantém só `href/src/alt/title`, bloqueia `javascript:`/`data:`/etc.

### v2.3.1 (2026-12-04)

**Segurança — CSRF real (não só `X-Requested-With`):**
- Todas as actions que alteram estado (`write.save`, `review.save`, `admin.category.save`,
  `admin.category.delete`, `admin.article.delete`, `admin.tag.delete`, `media.upload`,
  `media.delete`) deixaram de chamar `disableCsrfValidation()` — a validação nativa do
  Zabbix (`CCsrfTokenHelper`, campo `_csrf_token`) agora está ativa de verdade nelas.
- As actions de leitura/GET (`articles`, `write`, `write.edit`, `view`, `review`,
  `review.edit`, `admin`, `media.serve`) continuam com `disableCsrfValidation()` — é o
  padrão correto do próprio core do Zabbix para ações sem efeito colateral (GET nunca
  carrega token, então mantê-lo habilitado ali derrubaria toda navegação).
- Cada controller GET que renderiza um formulário/botão agora gera o token da action de
  destino (`$this->csrfToken('zbx.faq.write.save')` etc., via novo helper em
  `FaqPermission`) e injeta no `$data['csrf']`; as views passam esse valor para o `fetch()`
  correspondente como campo `_csrf_token` no body (ou no `FormData`, no caso do upload).
  Confirmado contra o código-fonte real do Zabbix 7.0 (`CCsrfTokenHelper::get/check`,
  `CController::checkCsrfToken`), não por suposição.

**Performance/manutenção:**
- `zbx_faq_revision` agora é podada a cada save (`pruneOldRevisions`): mantém só as 30
  revisões mais recentes por artigo, evitando crescimento ilimitado da tabela.

### v2.3.0 (2026-12-04)

**Funcionalidade que faltava:**
- Nova action `zbx.faq.media.serve` (`FaqMediaServe`) — anexos eram enviados e excluídos, mas nunca podiam ser visualizados/baixados; as views já referenciavam essa action, que não existia

**Correções de segurança:**
- Sanitização de HTML (content_type=2): `strip_tags()` não remove atributos — `<img onerror="...">` e `<a href="javascript:...">` passavam direto. Agora `sanitizeFaqHtml()` (DOMDocument) remove qualquer atributo fora de `href/src/alt/title` e bloqueia esquemas `javascript:`/`data:`/`vbscript:`/`file:`
- Sanitização de Markdown (content_type=1, padrão): aspas não eram escapadas antes de montar `src="..."`/`href="..."`, permitindo quebrar o atributo e injetar `onerror`/`onclick`; e links/imagens aceitavam `javascript:`. Corrigido em `faqSafeUrl()` (`faq.common.js.php`)
- IDOR em mídia: `FaqMediaUpload`/`FaqMediaDelete` só exigiam usuário autenticado, sem checar relação com o artigo — qualquer usuário podia anexar/excluir mídia de artigo de terceiros adivinhando o ID. Agora valida via `canModifyArticleMedia()` (autor, revisor do grupo, ou SuperAdmin)
- `FaqMediaServe` também valida visibilidade (`canServeArticleMedia()`) antes de entregar o arquivo; SVG e HTML são sempre forçados a download (nunca inline) para não executar no contexto de origem
- Escalação de privilégio na Administração: `FaqAdmin`, `FaqAdminCategorySave`, `FaqAdminCategoryDelete`, `FaqAdminArticleDelete` aceitavam qualquer Admin (type=2) via acesso direto à URL, embora o README documente Administração como SuperAdmin-only. Agora exigem `isSuperAdmin()`, alinhado com `FaqAdminTagDelete` e com o menu
- Prevenção de ciclo em categorias: `FaqAdminCategorySave` agora rejeita mover uma categoria para dentro dela mesma ou de uma sub-categoria (evitava loop infinito na árvore)

**Correções de UI/UX (continuação do que a v2.2.0 cobriu só na Administração):**
- `confirm()`/`alert()` removidos de `zbx.faq.review.php`, `zbx.faq.review.edit.php`, `faq.common.js.php` e `zbx.faq.admin.php` — substituídos por mensagens inline ou confirmação em dois cliques
- `type="button"` adicionado nos botões com `onclick` que ainda faltavam em `zbx.faq.review.php` e `zbx.faq.view.php`

**Performance:**
- `getCurrentUserType()` deixou de rodar uma query SQL própria a cada chamada — usa `getUserType()` (já resolvido pela sessão do Zabbix, sem acesso ao banco)
- Eliminado N+1 de tags em `FaqArticles`, `FaqWrite` e `FaqReview`: uma query em lote (`getTagsForArticles()`) em vez de uma `SELECT` por artigo da página
- Busca de artigos (`FaqArticles`) trocou `addslashes()` por `zbx_dbstr()`, consistente com o resto do código

**Outros:**
- Removido `error_log()` de debug deixado em `FaqWriteSave`
- Corrigido acento faltante no `author` do manifest ("Leão")

### v2.2.0 (2026-06-14)

**Correções de segmentação:**
- Artigos sem grupo definido agora são visíveis/revisáveis apenas pelo SuperAdmin
- `FaqArticles` e `FaqReview` corrigidos para filtrar por grupo do usuário logado
- `saveTagsAndGroups` preserva grupos existentes quando não enviados no POST (evita apagar grupos ao publicar)

**Correções de UI/UX:**
- `type="button"` adicionado em todos os botões com `onclick` na view de Administração — corrige cliques não disparados pelo listener global do Zabbix
- Removidos `confirm()` e `alert()` que eram bloqueados silenciosamente pelo Firefox — substituídos por mensagens inline
- Submenus **Revisão** e **Administração** agora respeitam o tipo de usuário (User não vê mais esses submenus)

**Novas funcionalidades:**
- Aba **Tags** na Administração — SuperAdmin pode excluir tags com contagem de uso
- Action `zbx.faq.admin.tag.delete` + `FaqAdminTagDelete`
- Action `archive` no `FaqReviewSave` — SuperAdmin pode arquivar artigos pela tela de Administração
- Upload automático de mídia em artigos novos: salva rascunho automaticamente antes do upload
- Notificações HTML por e-mail via `curl` + SMTP relay com ícones e cores por evento tipo
- `faqInitUploadAutoSave` no `faq.common.js.php` com callback para obter articleId dinamicamente

**Infraestrutura de notificações:**
- Substitui `\CApi::callMethod('task.create')` (incompatível com Zabbix 7.0) por `curl` SMTP direto
- Remetente configurável em `FaqPermission::sendFaqNotification()`
- Logs de erro em `error_log()` para diagnóstico sem interromper o fluxo

### v2.1.0 (2026-06-12)

- Fix crítico: `submit_action` no body dos POSTs
- Fix: `"layout": "layout.json"` explícito nas actions de save
- Fix: `Module.php` com `try/catch` para requests JSON
- Fix: remoção de arquivos v1 conflitantes
- `declare(strict_types = 1)` em todos os actions

### v2.0.0

- Arquitetura completa com 4 submenus
- Fluxo editorial com 5 status
- 7 tabelas customizadas com histórico de revisões
- Segmentação por grupo de usuários
- Upload de mídias com validação MIME
- Editor Markdown com toolbar e preview
