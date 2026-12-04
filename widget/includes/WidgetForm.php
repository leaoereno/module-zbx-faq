<?php declare(strict_types = 1);

namespace Modules\ZbxFaqWidget\Includes;

use Zabbix\Widgets\CWidgetForm;
use Zabbix\Widgets\Fields\{CWidgetFieldSelect, CWidgetFieldNumericBox};

/**
 * Form de configuração do widget "FAQ — Insights".
 */
class WidgetForm extends CWidgetForm {

    public const MODE_TOP_ARTICLES  = 'top_articles';
    public const MODE_RUNBOOK_GAPS  = 'runbook_gaps';
    public const MODE_SEARCH_MISSES = 'search_misses';

    public function addFields(): self {
        return $this
            ->addField(
                (new CWidgetFieldSelect('mode', _('Mostrar'), [
                    self::MODE_TOP_ARTICLES  => _('Artigos mais acessados'),
                    self::MODE_RUNBOOK_GAPS  => _('Lacunas de runbook (SuperAdmin)'),
                    self::MODE_SEARCH_MISSES => _('Buscas sem resultado (SuperAdmin)'),
                ]))->setDefault(self::MODE_TOP_ARTICLES)
            )
            ->addField(
                (new CWidgetFieldNumericBox('limit', _('Itens')))->setDefault(5)
            );
    }
}
