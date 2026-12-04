# FAQ — Insights (widget de Dashboard)

Widget de **Monitoring → Dashboards** que mostra dados do `module-zbx-faq` direto num
dashboard do Zabbix, pra quem nunca abre o menu do FAQ. Três modos, configuráveis no
próprio widget (editar widget → **Mostrar**):

- **Artigos mais acessados** — top N artigos publicados por `views_count`, respeitando a
  mesma visibilidade por grupo da listagem normal.
- **Lacunas de runbook** (SuperAdmin) — tags de evento mais buscadas sem nenhum artigo
  vinculado (ver `zbx_faq_runbook_miss` no módulo principal).
- **Buscas sem resultado** (SuperAdmin) — termos mais buscados sem resultado (ver
  `zbx_faq_search_miss`).

## Por que é um módulo separado

Um widget de Dashboard do Zabbix precisa do seu próprio `manifest.json` com
`"type": "widget"` — não dá pra misturar isso no manifest do `module-zbx-faq`
(que é um módulo de página normal, com seu próprio menu). Por isso este widget vive
numa pasta à parte (`widget/`) dentro do mesmo repositório, mas precisa ser **instalado
como um módulo irmão**, não como subpasta do módulo principal.

## Instalação

```bash
cd /usr/share/zabbix/modules
ln -s module-zbx-faq/widget module-zbx-faq-widget
```

Depois, **Administração → Geral → Módulos** → Verificar atualizações → Ativar
**FAQ — Insights**. Nenhum passo de banco é necessário — a permissão (`role_rule`) é
provisionada automaticamente ao habilitar, igual o módulo principal.

> Pré-requisito: o `module-zbx-faq` precisa estar instalado e com o schema criado (as
> tabelas `zbx_faq_*`), já que este widget só lê dados de lá — ele não cria nenhuma
> tabela própria.

## Limitações conhecidas

- Não testado contra um Zabbix/MariaDB ao vivo (ambiente de desenvolvimento sem acesso a
  servidor real) — a estrutura segue à risca o [tutorial oficial de widgets do Zabbix
  7.0](https://www.zabbix.com/documentation/7.0/en/devel/modules/tutorials/widget), mas
  valide no lab antes de produção.
- O JS do widget (`assets/js/class.widget.js`) é um arquivo estático de verdade — é
  assim que todo widget de Dashboard funciona no Zabbix, não tem alternativa inline.
  Se o F5 BIG-IP bloquear esse caminho específico (ele bloqueia `.js` solto no módulo
  principal), o widget não carrega; teste isso primeiro no lab antes de confiar nele em
  produção.
