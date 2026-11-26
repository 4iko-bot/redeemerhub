<?php
// finance/_nav.php — the shared tab bar for the Fees & Scholarships module.
// Every page in the module shows it right under its header, so the four sections feel like one place.

function finance_tabs(string $active, string $role): string {
    $isPrincipal = in_array($role, ['principal', 'ict_head'], true);
    $tabs = [
        'overview'     => ['finance.php', 'Overview', true],
        'fees'         => ['fee_schedule.php', 'Fee Schedule', true],
        'programs'     => ['scholarship_programs.php', 'Scholarship Programs', $isPrincipal],
        'applications' => ['scholarships.php', 'Applications', $isPrincipal],
    ];
    $html = '<nav class="inline-flex flex-wrap gap-1 bg-gray-100 rounded-lg p-1 mb-6" aria-label="Fees and scholarships">';
    foreach ($tabs as $key => [$href, $label, $visible]) {
        if (!$visible) continue;
        $on = $key === $active;
        $cls = $on ? 'bg-white text-primary font-semibold shadow-sm ring-1 ring-gray-200' : 'text-gray-500 font-medium hover:text-gray-700';
        $html .= '<a href="' . $href . '" class="px-4 py-2 text-sm rounded-md transition-colors ' . $cls . '"' . ($on ? ' aria-current="page"' : '') . '>' . htmlspecialchars($label) . '</a>';
    }
    return $html . '</nav>';
}
