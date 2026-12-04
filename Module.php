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
     * enquanto o módulo estiver habilitado. Um marker file evita repetir a
     * checagem no banco a cada página depois que o schema já existe.
     */
    private function ensureSchema(): void {
        $marker = __DIR__ . '/.schema_installed';

        if (file_exists($marker)) {
            return;
        }

        try {
            $exists = \DBfetch(\DBselect("SHOW TABLES LIKE 'zbx_faq_article'"));

            if ($exists) {
                @touch($marker);
                return;
            }

            \DBstart();
            $ok = true;

            foreach ($this->schemaStatements() as $sql) {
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

    private function schemaStatements(): array {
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
}
