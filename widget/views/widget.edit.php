<?php declare(strict_types = 1);
/**
 * Widget config form: FAQ — Insights.
 *
 * @var CView $this
 * @var array $data
 */

(new CWidgetFormView($data))
    ->addField(new CWidgetFieldSelectView($data['fields']['mode']))
    ->addField(new CWidgetFieldNumericBoxView($data['fields']['limit']))
    ->show();
