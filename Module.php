<?php declare(strict_types = 1);

namespace Modules\ZbxFaq;

use Zabbix\Core\CModule,
    APP,
    CMenuItem,
    CMenu,
    CWebUser;

class Module extends CModule {

    public function init(): void {
        $this->ensureSchema();

        if (CWebUser::getType() < USER_TYPE_ZABBIX_USER) {
            return;
        }

        try {
            $menu = APP::Component()->get('menu.main');
        }
        catch (\Exception $e) {
            return;
        }

        $userType = CWebUser::getType();

        $submenu = (new CMenu())
            ->add((new CMenuItem(_('Artigos')))->setAction('zbx.faq.articles'))
            ->add((new CMenuItem(_('Escrever Artigo')))->setAction('zbx.faq.write'));

        if ($userType >= USER_TYPE_ZABBIX_ADMIN) {
            $submenu->add((new CMenuItem(_('Revisão')))->setAction('zbx.faq.review'));
        }

        if ($userType >= USER_TYPE_SUPER_ADMIN) {
            $submenu->add((new CMenuItem(_('Administração')))->setAction('zbx.faq.admin'));
        }

        $menu->add(
            (new CMenuItem(_('FAQ')))->setIcon('zi-copy')
                ->setSubMenu($submenu)
        );
    }

    /**
     * Zabbix não tem onEnable()/onDisable() — init() roda a cada request
     * enquanto o módulo estiver habilitado. Cada migração tem seu próprio
     * marker file, pra uma versão nova do módulo (upgrade via git pull num
     * servidor onde a v1 já rodou) continuar instalando só o que falta —
     * ver "Refatorar ensureSchema" no plano de implementação dos runbooks.
     */
    private function ensureSchema(): void {
        $this->runMigration('v1_base', 'zbx_faq_article', fn() => $this->migrationV1Base());
        $this->runMigration('v2_runbooks', 'zbx_faq_runbook_tag', fn() => $this->migrationV2Runbooks());
        $this->runRoleRuleMigration('v3_export', 'zbx.faq.admin.export');
        $this->runColumnMigration(
            'v4_staleness',
            'zbx_faq_article',
            'reviewed_at',
            fn() => $this->migrationV4Staleness()
        );
        $this->runMigration('v5_search_miss', 'zbx_faq_search_miss', fn() => $this->migrationV5SearchMiss());
        $this->runMigration('v6_runbook_insights', 'zbx_faq_runbook_miss', fn() => $this->migrationV6RunbookInsights());
    }

    /**
     * Migração que só adiciona coluna(s) numa tabela já existente — o canário é a
     * própria coluna, checada via INFORMATION_SCHEMA em vez de SHOW TABLES.
     */
    private function runColumnMigration(string $name, string $table, string $canaryColumn, callable $statementsFn): void {
        $marker = __DIR__ . '/.schema_' . $name;

        if (file_exists($marker)) {
            return;
        }

        try {
            $exists = \DBfetch(\DBselect(
                'SELECT 1 FROM information_schema.columns' .
                ' WHERE table_schema=DATABASE() AND table_name=' . \zbx_dbstr($table) .
                ' AND column_name=' . \zbx_dbstr($canaryColumn)
            ));

            if ($exists) {
                @touch($marker);
                return;
            }

            \DBstart();
            $ok = true;

            foreach ($statementsFn() as $sql) {
                $ok = $ok && (\DBexecute($sql) !== false);
            }

            \DBend($ok);

            if ($ok) {
                @touch($marker);
            }
        }
        catch (\Throwable $e) {
            // falha silenciosa — mesmo tratamento das demais migrações
        }
    }

    /**
     * Migração que só adiciona role_rule (sem tabela nova pra servir de canário) —
     * o canário aqui é a própria entrada de role_rule da action, checada direto.
     */
    private function runRoleRuleMigration(string $name, string $actionName): void {
        $marker = __DIR__ . '/.schema_' . $name;

        if (file_exists($marker)) {
            return;
        }

        try {
            $exists = \DBfetch(\DBselect(
                "SELECT 1 FROM role_rule WHERE type=2 AND value_str=" . \zbx_dbstr($actionName)
            ));

            if ($exists) {
                @touch($marker);
                return;
            }

            $ok = (\DBexecute($this->migrationV3Export()) !== false);

            if ($ok) {
                @touch($marker);
            }
        }
        catch (\Throwable $e) {
            // falha silenciosa — mesmo tratamento das demais migrações
        }
    }

    private function runMigration(string $name, string $canaryTable, callable $statementsFn): void {
        $marker = __DIR__ . '/.schema_' . $name;

        if (file_exists($marker)) {
            return;
        }

        try {
            // Se a tabela canário já existe, a migração inteira (DDL + role_rule) já
            // rodou com sucesso em algum momento — possivelmente por outro frontend
            // atrás do load balancer, que não compartilha filesystem com este nó.
            $exists = \DBfetch(\DBselect('SHOW TABLES LIKE ' . \zbx_dbstr($canaryTable)));

            if ($exists) {
                @touch($marker);
                return;
            }

            \DBstart();
            $ok = true;

            foreach ($statementsFn() as $sql) {
                $ok = $ok && (\DBexecute($sql) !== false);
            }

            \DBend($ok);

            if ($ok) {
                @touch($marker);
            }
        }
        catch (\Throwable $e) {
            // falha silenciosa — módulo continua funcionando, admin pode
            // rodar install.sql/role_rule.sql manualmente se necessário
        }
    }

    private function migrationV1Base(): array {
        return [
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS zbx_faq_article (
    articleid      BIGINT UNSIGNED NOT NULL,
    categoryid     BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(500)    NOT NULL,
    content        LONGTEXT        NOT NULL,
    content_type   TINYINT         NOT NULL DEFAULT 1,
    status         TINYINT         NOT NULL DEFAULT 0,
    review_comment TEXT            NULL,
    views_count    INT UNSIGNED    NOT NULL DEFAULT 0,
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
    KEY idx_faq_art_created    (created_at),
    FULLTEXT KEY ft_faq_art_search (title, content)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS zbx_faq_tag (
    tagid  BIGINT UNSIGNED NOT NULL,
    name   VARCHAR(100)    NOT NULL,
    PRIMARY KEY (tagid),
    UNIQUE KEY uq_faq_tag_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS zbx_faq_article_tag (
    article_tagid BIGINT UNSIGNED NOT NULL,
    articleid     BIGINT UNSIGNED NOT NULL,
    tagid         BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (article_tagid),
    UNIQUE KEY uq_faq_art_tag (articleid, tagid),
    KEY idx_faq_art_tag_tag (tagid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS zbx_faq_article_group (
    article_groupid BIGINT UNSIGNED NOT NULL,
    articleid       BIGINT UNSIGNED NOT NULL,
    usrgrpid        BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (article_groupid),
    UNIQUE KEY uq_faq_art_grp (articleid, usrgrpid),
    KEY idx_faq_art_grp_grp (usrgrpid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid, a.action_name),
    r.roleid, 2, 'actions', 1, a.action_name, NULL
FROM role r
CROSS JOIN (
    SELECT 'zbx.faq.articles'              AS action_name UNION ALL
    SELECT 'zbx.faq.write'                 UNION ALL
    SELECT 'zbx.faq.write.edit'            UNION ALL
    SELECT 'zbx.faq.write.save'            UNION ALL
    SELECT 'zbx.faq.view'                  UNION ALL
    SELECT 'zbx.faq.review'                UNION ALL
    SELECT 'zbx.faq.review.edit'           UNION ALL
    SELECT 'zbx.faq.review.save'           UNION ALL
    SELECT 'zbx.faq.admin'                 UNION ALL
    SELECT 'zbx.faq.admin.category.save'   UNION ALL
    SELECT 'zbx.faq.admin.category.delete' UNION ALL
    SELECT 'zbx.faq.admin.article.delete'  UNION ALL
    SELECT 'zbx.faq.media.upload'          UNION ALL
    SELECT 'zbx.faq.media.delete'          UNION ALL
    SELECT 'zbx.faq.media.serve'           UNION ALL
    SELECT 'zbx.faq.admin.tag.delete'      UNION ALL
    SELECT 'zbx.faq.revision.diff'         UNION ALL
    SELECT 'zbx.faq.admin.article.import'
) a
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str=a.action_name AND rr2.type=2
  )
SQL,
        ];
    }

    private function migrationV2Runbooks(): array {
        return [
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid, a.action_name),
    r.roleid, 2, 'actions', 1, a.action_name, NULL
FROM role r
CROSS JOIN (
    SELECT 'zbx.faq.runbook'            AS action_name UNION ALL
    SELECT 'zbx.faq.admin.runbook.save' UNION ALL
    SELECT 'zbx.faq.admin.runbook.delete'
) a
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str=a.action_name AND rr2.type=2
  )
SQL,
        ];
    }

    private function migrationV3Export(): string {
        return <<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid),
    r.roleid, 2, 'actions', 1, 'zbx.faq.admin.export', NULL
FROM role r
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str='zbx.faq.admin.export' AND rr2.type=2
  )
SQL;
    }

    private function migrationV4Staleness(): array {
        // Sem "IF NOT EXISTS" no ADD COLUMN: nem todo MySQL/MariaDB em produção suporta
        // essa cláusula (viu erro de sintaxe real num servidor) — o canário já em
        // runColumnMigration() (information_schema) garante que só roda se a coluna
        // ainda não existir, então o "IF NOT EXISTS" aqui era redundante mesmo.
        return [
            'ALTER TABLE zbx_faq_article ADD COLUMN reviewed_at INT UNSIGNED NULL DEFAULT NULL AFTER published_at',
            'ALTER TABLE zbx_faq_article ADD COLUMN stale_notified_at INT UNSIGNED NULL DEFAULT NULL AFTER reviewed_at',
            <<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid),
    r.roleid, 2, 'actions', 1, 'zbx.faq.admin.article.markreviewed', NULL
FROM role r
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str='zbx.faq.admin.article.markreviewed' AND rr2.type=2
  )
SQL,
        ];
    }

    private function migrationV5SearchMiss(): array {
        return [
            <<<'SQL'
CREATE TABLE IF NOT EXISTS zbx_faq_search_miss (
    missid      BIGINT UNSIGNED NOT NULL,
    query       VARCHAR(255)    NOT NULL,
    userid      BIGINT UNSIGNED NOT NULL,
    searched_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (missid),
    KEY idx_faq_search_miss_query (query),
    KEY idx_faq_search_miss_date (searched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        ];
    }

    private function migrationV6RunbookInsights(): array {
        return [
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
            <<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid),
    r.roleid, 2, 'actions', 1, 'zbx.faq.runbook.feedback', NULL
FROM role r
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str='zbx.faq.runbook.feedback' AND rr2.type=2
  )
SQL,
        ];
    }
}
