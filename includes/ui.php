<?php
// includes/ui.php — shared UI building blocks so every page looks the same.
//
//   ui_header($title, $subtitle, $actionsHtml)  page title card (one per page)
//   ui_alert($type, $html, $actionHtml)         success | error | warning | info message
//   UI_CARD / UI_H2                             class strings for content cards / section titles
//
// ---- DESIGN STANDARDS (use these on every page; don't invent new sizes) -------------------
// Page wrapper ........ UI_PAGE            p-6 md:p-8, max-w-6xl, centered
// Page title card ..... ui_header()        h1 text-2xl md:text-3xl, subtitle text-sm md:text-base
// Content card ........ UI_CARD_BODY       white card, p-6          (UI_CARD alone = flush, for tables)
// Filter / toolbar .... UI_CARD + p-4
// Empty state ......... UI_EMPTY           p-8, centered
// Section title ....... UI_H2              text-lg bold, mb-5      (sub-section: UI_H3)
// Tables .............. wrap in overflow-x-auto; th = UI_TH, td = UI_TD, head row = UI_THEAD_ROW
// Buttons ............. UI_BTN_* (text-sm px-4 py-2) or UI_BTN_*_SM (text-xs px-3 py-1.5)
//                       create/add = FOREST, main action = PRIMARY, secondary = OUTLINE,
//                       neutral = NEUTRAL, destructive = DANGER
// Status pills ........ ui_badge($tone, $text)  green | amber | red | blue | gray
// Messages ............ ui_alert() / ui_alert_list()
// Colors: only theme tokens (primary, forest, danger, status-*-bg/text, gray-*) — no raw blue/green/red.

const UI_PAGE   = 'p-6 md:p-8 max-w-6xl w-full mx-auto';
const UI_CARD   = 'bg-card border border-gray-200 rounded-xl';
const UI_CARD_BODY = 'bg-card border border-gray-200 rounded-xl p-6';
const UI_EMPTY  = 'bg-card border border-gray-200 rounded-xl p-8 text-center';
const UI_H2     = 'text-lg font-bold text-gray-900 mb-5';
const UI_H3     = 'text-sm font-semibold text-gray-800 mb-3';

const UI_THEAD_ROW = 'text-left text-xs font-semibold text-gray-500';
const UI_TH     = 'px-5 py-3';
const UI_TD     = 'px-5 py-3';

const UI_LABEL  = 'block text-xs font-medium text-gray-600 mb-1';
const UI_INPUT  = 'border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

const UI_BTN_PRIMARY = 'bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors';
const UI_BTN_FOREST  = 'bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors';
const UI_BTN_OUTLINE = 'border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors';
const UI_BTN_NEUTRAL = 'border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors';
const UI_BTN_DANGER  = 'border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-sm px-4 py-2 rounded-lg transition-colors';
const UI_BTN_PRIMARY_SM = 'bg-primary hover:bg-primary-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors';
const UI_BTN_FOREST_SM  = 'bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors';
const UI_BTN_OUTLINE_SM = 'border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors';
const UI_BTN_NEUTRAL_SM = 'border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors';
const UI_BTN_DANGER_SM  = 'border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-xs px-3 py-1.5 rounded-lg transition-colors';

// Status pill. $tone: green | amber | red | blue | gray
function ui_badge(string $tone, string $text): string {
    $tones = [
        'green' => 'bg-status-green-bg text-status-green-text',
        'amber' => 'bg-status-amber-bg text-status-amber-text',
        'red'   => 'bg-status-red-bg text-status-red-text',
        'blue'  => 'bg-status-blue-bg text-status-blue-text',
        'gray'  => 'bg-gray-100 text-gray-600',
    ];
    return '<span class="text-xs font-semibold px-2.5 py-1 rounded-md ' . ($tones[$tone] ?? $tones['gray']) . '">' . htmlspecialchars($text) . '</span>';
}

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
