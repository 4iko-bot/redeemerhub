<?php
// includes/ui.php — shared UI building blocks so every page looks the same.
//
//   ui_header($title, $subtitle, $actionsHtml)  page title card (one per page)
//   ui_alert($type, $html, $actionHtml)         success | error | warning | info message
//   UI_CARD / UI_H2                             class strings for content cards / section titles
//
// Standards: page wrapper = "p-6 md:p-8 max-w-6xl w-full mx-auto"; page title = h1
// "text-2xl md:text-3xl"; section title = h2 "text-lg"; body/alerts = "text-sm".

const UI_CARD = 'bg-card border border-gray-200 rounded-xl';
const UI_H2   = 'text-lg font-bold text-gray-900 mb-5';

// Page title card. $actionsHtml (buttons/links) is optional and sits on the right.
function ui_header(string $title, string $subtitle = '', string $actionsHtml = ''): string {
    $html  = '<div class="' . UI_CARD . ' p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">';
    $html .= '<div class="min-w-0">';
    $html .= '<h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">' . htmlspecialchars($title) . '</h1>';
    if ($subtitle !== '') {
        $html .= '<p class="text-gray-500 text-sm md:text-base">' . $subtitle . '</p>'; // subtitle may contain trusted markup
    }
    $html .= '</div>';
    if ($actionsHtml !== '') {
        $html .= '<div class="flex items-center gap-2 flex-wrap shrink-0">' . $actionsHtml . '</div>';
    }
    return $html . '</div>';
}

// One message style for the whole site:
//   success = green, error = red, warning = amber (needs attention), info = blue (reminder).
// $html is trusted markup (escape user text with htmlspecialchars before passing it in).
function ui_alert(string $type, string $html, string $actionHtml = ''): string {
    $colors = [
        'success' => 'bg-status-green-bg text-status-green-text',
        'error'   => 'bg-status-red-bg text-status-red-text',
        'warning' => 'bg-status-amber-bg text-status-amber-text',
        'info'    => 'bg-status-blue-bg text-status-blue-text',
    ];
    $color = $colors[$type] ?? $colors['info'];
    $out = '<div class="' . $color . ' rounded-xl px-4 py-3 mb-6 text-sm' . ($actionHtml !== '' ? ' flex items-center justify-between gap-3 flex-wrap' : '') . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">';
    $out .= $actionHtml !== '' ? '<div class="min-w-0">' . $html . '</div><div class="shrink-0">' . $actionHtml . '</div>' : $html;
    return $out . '</div>';
}

// Several error lines in one red box.
function ui_alert_list(string $type, array $messages): string {
    if (empty($messages)) return '';
    $items = array_map(function ($m) { return '<p>' . htmlspecialchars($m) . '</p>'; }, $messages);
    return ui_alert($type, implode('', $items));
}
