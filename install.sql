-- =============================================================
-- zbx-faq v2.0.0 — DDL
-- Banco: MariaDB 10.11 / Zabbix 7.0 LTS
-- =============================================================

CREATE TABLE IF NOT EXISTS zbx_faq_category (
    categoryid    BIGINT UNSIGNED NOT NULL,
    parent_id     BIGINT UNSIGNED NULL DEFAULT NULL,
    name          VARCHAR(255)    NOT NULL,
    description   TEXT            NULL,
    sort_order    INT             NOT NULL DEFAULT 0,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    INT UNSIGNED    NOT NULL,
    PRIMARY KEY (categoryid),
    KEY idx_faq_cat_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- status: 0=rascunho, 1=em revisão, 2=publicado, 3=arquivado, 4=rejeitado
-- content_type: 0=texto puro, 1=markdown, 2=html
CREATE TABLE IF NOT EXISTS zbx_faq_article (
    articleid      BIGINT UNSIGNED NOT NULL,
    categoryid     BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(500)    NOT NULL,
    content        LONGTEXT        NOT NULL,
    content_type   TINYINT         NOT NULL DEFAULT 1,
    status         TINYINT         NOT NULL DEFAULT 0,
    review_comment TEXT            NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     INT UNSIGNED    NOT NULL,
    updated_by     BIGINT UNSIGNED NOT NULL,
    updated_at     INT UNSIGNED    NOT NULL,
    published_by   BIGINT UNSIGNED NULL DEFAULT NULL,
    published_at   INT UNSIGNED    NULL DEFAULT NULL,
    PRIMARY KEY (articleid),
    KEY idx_faq_art_category   (categoryid),
    KEY idx_faq_art_status     (status),
    KEY idx_faq_art_created_by (created_by),
    KEY idx_faq_art_created    (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS zbx_faq_tag (
    tagid  BIGINT UNSIGNED NOT NULL,
    name   VARCHAR(100)    NOT NULL,
    PRIMARY KEY (tagid),
    UNIQUE KEY uq_faq_tag_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS zbx_faq_article_tag (
    article_tagid BIGINT UNSIGNED NOT NULL,
    articleid     BIGINT UNSIGNED NOT NULL,
    tagid         BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (article_tagid),
    UNIQUE KEY uq_faq_art_tag (articleid, tagid),
    KEY idx_faq_art_tag_tag (tagid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Segmentação: grupos que podem ver/editar cada artigo
CREATE TABLE IF NOT EXISTS zbx_faq_article_group (
    article_groupid BIGINT UNSIGNED NOT NULL,
    articleid       BIGINT UNSIGNED NOT NULL,
    usrgrpid        BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (article_groupid),
    UNIQUE KEY uq_faq_art_grp (articleid, usrgrpid),
    KEY idx_faq_art_grp_grp (usrgrpid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS zbx_faq_media (
    mediaid       BIGINT UNSIGNED NOT NULL,
    articleid     BIGINT UNSIGNED NOT NULL,
    filename      VARCHAR(255)    NOT NULL,
    original_name VARCHAR(255)    NOT NULL,
    mime_type     VARCHAR(100)    NOT NULL,
    file_size     INT UNSIGNED    NOT NULL DEFAULT 0,
    uploaded_by   BIGINT UNSIGNED NOT NULL,
    uploaded_at   INT UNSIGNED    NOT NULL,
    PRIMARY KEY (mediaid),
    KEY idx_faq_media_article (articleid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Histórico de revisões
CREATE TABLE IF NOT EXISTS zbx_faq_revision (
    revisionid    BIGINT UNSIGNED NOT NULL,
    articleid     BIGINT UNSIGNED NOT NULL,
    title         VARCHAR(500)    NOT NULL,
    content       LONGTEXT        NOT NULL,
    content_type  TINYINT         NOT NULL DEFAULT 1,
    status_from   TINYINT         NOT NULL,
    status_to     TINYINT         NOT NULL,
    changed_by    BIGINT UNSIGNED NOT NULL,
    changed_at    INT UNSIGNED    NOT NULL,
    note          VARCHAR(500)    NULL,
    PRIMARY KEY (revisionid),
    KEY idx_faq_rev_article (articleid),
    KEY idx_faq_rev_date    (changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- NOTA: as migrações abaixo (ALTER TABLE ... ADD COLUMN/INDEX) não usam "IF NOT EXISTS"
-- de propósito — nem todo MySQL/MariaDB em produção suporta essa cláusula (confirmado
-- num servidor real, erro de sintaxe). Rode cada uma só se a coluna/índice ainda não
-- existir (ou prefira deixar o módulo migrar sozinho automaticamente — ver Module.php,
-- que já faz essa checagem via information_schema antes de rodar).

-- Migração: adiciona coluna review_comment se já existir a tabela
ALTER TABLE zbx_faq_article ADD COLUMN review_comment TEXT NULL AFTER published_at;

-- Migração v2.4.0: índice FULLTEXT para busca por palavra (MATCH...AGAINST em FaqArticles).
-- Puramente aditivo — não altera dados existentes; FaqArticles cai para LIKE '%...%' se o
-- fulltext não achar nada, então a ausência deste índice (versão antiga do MariaDB) não quebra
-- a busca, só a deixa sem o atalho rápido.
ALTER TABLE zbx_faq_article ADD FULLTEXT INDEX ft_faq_art_search (title, content);

-- Migração v2.5.0: contador de visualizações, pra identificar os artigos mais acessados.
ALTER TABLE zbx_faq_article ADD COLUMN views_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER review_comment;

-- Migração v2.7.0: runbooks — vincula artigos a tags de trigger do Zabbix (event_tag),
-- pra surgir como "runbook relacionado" a partir do menu de evento em Monitoring → Problems.
-- tag_value NULL = casa com qualquer valor dessa tag.
CREATE TABLE IF NOT EXISTS zbx_faq_runbook_tag (
    runbook_tagid BIGINT UNSIGNED NOT NULL,
    articleid     BIGINT UNSIGNED NOT NULL,
    tag_name      VARCHAR(255)    NOT NULL,
    tag_value     VARCHAR(255)    NULL DEFAULT NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    INT UNSIGNED    NOT NULL,
    PRIMARY KEY (runbook_tagid),
    KEY idx_faq_runbook_article (articleid),
    KEY idx_faq_runbook_tag (tag_name, tag_value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migração v2.9.0: vencimento de artigos — reviewed_at marca a última vez que alguém
-- confirmou que o conteúdo publicado ainda está correto (botão "Confirmar revisão" em
-- Administração → Artigos); stale_notified_at evita reenviar o lembrete de vencimento
-- todo dia pro mesmo artigo (ver scripts/faq_maintenance.php).
ALTER TABLE zbx_faq_article ADD COLUMN reviewed_at INT UNSIGNED NULL DEFAULT NULL AFTER published_at;
ALTER TABLE zbx_faq_article ADD COLUMN stale_notified_at INT UNSIGNED NULL DEFAULT NULL AFTER reviewed_at;

-- Migração v2.10.0: feedback loop de busca — registra toda busca sem resultado,
-- pra Administração → Buscas mostrar os termos mais procurados que ninguém documentou.
CREATE TABLE IF NOT EXISTS zbx_faq_search_miss (
    missid      BIGINT UNSIGNED NOT NULL,
    query       VARCHAR(255)    NOT NULL,
    userid      BIGINT UNSIGNED NOT NULL,
    searched_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (missid),
    KEY idx_faq_search_miss_query (query),
    KEY idx_faq_search_miss_date (searched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migração v2.12.0: "insights" de runbook — fecham o loop entre o módulo e os
-- problemas reais do Zabbix. zbx_faq_runbook_miss registra toda busca de runbook por
-- tag de evento que não achou nenhum artigo (ver Administração → Lacunas);
-- zbx_faq_runbook_feedback guarda o "isso ajudou?" de quem abriu o runbook a partir de
-- um evento de verdade.
CREATE TABLE IF NOT EXISTS zbx_faq_runbook_miss (
    missid      BIGINT UNSIGNED NOT NULL,
    tag_name    VARCHAR(255)    NOT NULL,
    tag_value   VARCHAR(255)    NULL DEFAULT NULL,
    eventid     BIGINT UNSIGNED NULL DEFAULT NULL,
    userid      BIGINT UNSIGNED NOT NULL,
    searched_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (missid),
    KEY idx_faq_rb_miss_tag (tag_name, tag_value),
    KEY idx_faq_rb_miss_date (searched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS zbx_faq_runbook_feedback (
    feedbackid BIGINT UNSIGNED NOT NULL,
    articleid  BIGINT UNSIGNED NOT NULL,
    eventid    BIGINT UNSIGNED NOT NULL,
    userid     BIGINT UNSIGNED NOT NULL,
    helpful    TINYINT(1)      NOT NULL,
    created_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (feedbackid),
    UNIQUE KEY uq_faq_rb_fb (articleid, eventid, userid),
    KEY idx_faq_rb_fb_article (articleid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
