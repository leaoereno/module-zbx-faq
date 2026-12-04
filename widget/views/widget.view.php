<?php declare(strict_types = 1);
/**
 * Widget view: FAQ — Insights.
 *
 * @var CView $this
 * @var array $data
 */

$body = [];

if ($data['error']) {
    $body[] = (new CDiv($data['error']))->addClass('faqw-msg faqw-msg-error');
}
elseif (!$data['rows']) {
    $body[] = (new CDiv(_('Sem dados.')))->addClass('faqw-msg');
}
else {
    foreach ($data['rows'] as $row) {
        $label = $row['label'];

        // mode 0 = MODE_TOP_ARTICLES (ver Includes\WidgetForm / Actions\WidgetView)
        if ($data['mode'] === 0 && !empty($row['articleid'])) {
            $label = (new CLink($row['label'], '?action=zbx.faq.view&articleid=' . (int)$row['articleid']))
                ->setTarget('_blank');
        }

        $body[] = (new CDiv([
            (new CDiv($label))->addClass('faqw-label'),
            (new CDiv((string)$row['count']))->addClass('faqw-count'),
        ]))->addClass('faqw-row');
    }
}

(new CWidgetView($data))
    ->addItem((new CDiv($body))->addClass('faqw-list'))
    ->show();
