<?php declare(strict_types = 1);

namespace Modules\ZbxFaqWidget;

use Zabbix\Core\CModule;

class Module extends CModule {

    public function init(): void {
        $this->ensureRoleRule();
    }

    /**
     * Mesmo padrão idempotente de module-zbx-faq/Module.php (marker file +
     * canário via role_rule, tolerante a falha) — mas sem tabela própria pra migrar:
     * este widget só lê as tabelas zbx_faq_* do módulo principal, nunca escreve nelas.
     */
    private function ensureRoleRule(): void {
        $marker = __DIR__ . '/.schema_v1_role_rule';

        if (file_exists($marker)) {
            return;
        }

        try {
            $exists = \DBfetch(\DBselect(
                "SELECT 1 FROM role_rule WHERE type=2 AND value_str='widget.zbx_faq_insights.view'"
            ));

            if ($exists) {
                @touch($marker);
                return;
            }

            $ok = (\DBexecute(<<<'SQL'
INSERT INTO role_rule (role_ruleid, roleid, type, name, value_int, value_str, value_moduleid)
SELECT
    (SELECT COALESCE(MAX(role_ruleid), 0) FROM role_rule) + ROW_NUMBER() OVER (ORDER BY r.roleid),
    r.roleid, 2, 'actions', 1, 'widget.zbx_faq_insights.view', NULL
FROM role r
WHERE r.type IN (1, 2, 3)
  AND NOT EXISTS (
      SELECT 1 FROM role_rule rr2
      WHERE rr2.roleid=r.roleid AND rr2.value_str='widget.zbx_faq_insights.view' AND rr2.type=2
  )
SQL
            ) !== false);

            if ($ok) {
                @touch($marker);
            }
        }
        catch (\Throwable $e) {
            // falha silenciosa — mesmo tratamento do módulo principal
        }
    }
}
