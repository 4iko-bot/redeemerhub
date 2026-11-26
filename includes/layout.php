<?php
// includes/layout.php — everything that makes pages look the same: page <head>, UI helpers (headers, cards, badges…),
// the login-page side panel, the red "*" on required fields, and the sidebar + breadcrumb shell (render_shell).


// <head> tags shared by every page (fonts, brand colors for Tailwind, base styles).
// $base is unused now; kept so pages can keep calling ui_head('../').
function ui_head(string $base = ''): string {
    ob_start(); ?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>html { scrollbar-gutter: stable; }</style>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        colors: {
          sidebar: '#021F42',
          primary: {
            DEFAULT: '#003F85',
            hover: '#002d61',
          },
          forest: {
            DEFAULT: '#4A7C44',
            hover: '#3d6538',
          },
          accent: '#45B411',
          logo: {
            green: '#478448',
            blue: '#74B9EC',
          },
          page: '#FAFAFA',
          card: '#FFFFFF',
          danger: '#991B1B',
          gray: {
            DEFAULT: '#6B7280',
          },
          status: {
            'green-bg': '#DCFCE7',
            'green-text': '#166534',
            'amber-bg': '#FEF3C7',
            'amber-text': '#92400E',
            'red-bg': '#FEE2E2',
            'red-text': '#991B1B',
            'blue-bg': '#DBEAFE',
            'blue-text': '#1E40AF',
          },
        },
        fontFamily: {
          sans: ['Inter', 'Arial', 'Helvetica', 'sans-serif'],
        },
      },
    },
  };
</script>
<style>
  :root {
    --color-sidebar: #021F42;
  }

  body {
    background: #FAFAFA;
    color: #171717;
    font-family: 'Inter', Arial, Helvetica, sans-serif;
  }
</style><?php
    return ob_get_clean();
}

// Left blue panel on login / sign-up / forgot-password.
function ui_account_panel(string $base = ''): void { ?>
<div class="hidden md:flex flex-col items-center justify-center bg-gradient-to-b from-[#2E6BB0] to-[#0d3a75] px-10 text-center py-12">
  <div class="w-56 h-56 rounded-full bg-white/10 flex items-center justify-center mb-6 overflow-hidden">
    <img
      src="<?= $base ?>images/hrsk_logo.png"
      alt="Holy Redeemer School of Kalookan seal"
      class="w-full h-full object-cover"
    >
  </div>

  <div class="border border-white/30 rounded-xl px-10 py-6 mb-5 max-w-sm w-fit backdrop-blur-md bg-white/10 shadow-xl">
    <p class="text-white text-2xl font-medium leading-snug tracking-wide">
      Holy Redeemer School<br>
      of Kalookan, Inc.
    </p>
  </div>

  <p class="text-white/70 italic text-base tracking-wide drop-shadow-md">
    Scientia, Sapientia, Cordum
  </p>
</div>
<?php }

// Adds a red * to every label whose field is `required`; call once before </body>.
function ui_required_marks(): void { ?>
<script>
(function () {
  function controlFor(label) {
    if (label.htmlFor) return document.getElementById(label.htmlFor);
    var c = label.querySelector('input,select,textarea');
    if (c) return c;
    var n = label.nextElementSibling;
    while (n && !n.matches('input,select,textarea')) {
      if (n.matches('label')) return null;
      var inner = n.querySelector && n.querySelector('input,select,textarea');
      if (inner) return inner;
      n = n.nextElementSibling;
    }
    return n;
  }
  function sync() {
    document.querySelectorAll('label').forEach(function (label) {
      var ctl = controlFor(label);
      if (!ctl || ctl.type === 'hidden' || ctl.type === 'checkbox' || ctl.type === 'radio' || ctl.type === 'file') return;
      var auto = label.querySelector('[data-auto-req]');
      var manual = /\*/.test(label.textContent.replace(auto ? auto.textContent : '', ''));
      if (ctl.required && !manual && !auto) {
        var s = document.createElement('span');
        s.className = 'text-red-500'; s.textContent = ' *'; s.setAttribute('data-auto-req', '1');
        label.appendChild(s);
      } else if (!ctl.required && auto) {
        auto.remove();
      }
    });
  }
  window.syncRequiredMarks = sync;
  document.addEventListener('DOMContentLoaded', sync);
  if (document.readyState !== 'loading') sync();
  new MutationObserver(sync).observe(document.documentElement, { attributes: true, attributeFilter: ['required'], subtree: true });
})();
</script>
<?php }

// ===== UI building blocks =====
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
    return '<span class="text-xs font-semibold px-2.5 py-1 rounded-md ' . ($tones[$tone] ?? $tones['gray']) . '">' . htmlspecialchars(strtoupper($text)) . '</span>';
}

// Page title card. $actionsHtml (buttons/links) is optional and sits on the right.
function ui_header(string $title, string $subtitle = '', string $actionsHtml = ''): string {
    $html  = '<div class="' . UI_CARD . ' p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">';
    $html .= '<div class="min-w-0 flex-1 basis-72">';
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

// ===== Sidebar + breadcrumb shell =====

function render_shell(array $options): void {
    $pageContent = $options['pageContent'] ?? '';
    $pageTitle   = $options['pageTitle'] ?? 'RedeemerHub';
    $userName    = $options['userName'] ?? 'User';
    $userRole    = $options['userRole'] ?? 'student';
    $signOutHref = $options['signOutHref'] ?? '../logout.php';
    $activeChildName = $options['activeChildName'] ?? null;
    $showChildSwitcher = strtolower($userRole) === 'parent';

    $roleLabels = ['ict_head' => 'ICT Head'];
    $displayRole = $roleLabels[strtolower($userRole)] ?? ucfirst($userRole);

    // Which folder + file is the CURRENT page? (e.g. "student" / "enrollment.php")
    $currentDir  = basename(dirname($_SERVER['SCRIPT_NAME']));
    $currentFile = basename($_SERVER['SCRIPT_NAME']);
    // Detail pages that aren't in the sidebar: highlight their parent link and add a last breadcrumb,
    // so every page shows where you are. [parent page in the same folder, breadcrumb label]
    $detailPages = [
            'admissions_view.php'      => ['admissions.php', 'Application'],
            'fee_schedule.php'         => ['finance.php', 'Fee Schedule'],
            'scholarship_programs.php' => ['finance.php', 'Scholarship Programs'],
            'scholarships.php'         => ['finance.php', 'Applications'],
            'scholarship_view.php'     => ['finance.php', 'Applications'],
            'student_record_view.php'  => [(($_GET['from'] ?? '') === 'enrolled') ? 'enrolled_students.php' : 'student_records.php', 'Student Record'],
            'section_students.php'     => ['sections.php', 'Section Students'],
            'employee_view.php'        => ['user_management.php', 'Employee Profile'],
            'class_roster.php'         => ['my_classes.php', 'Class Roster'],
            'grade_entry.php'          => ['my_classes.php', 'Grade Entry'],
            'payment_add.php'          => ['payment_transactions.php', 'Record Payment'],
            'select_student.php'       => [null, 'Your Children'],
    ];
    $detailLabel = null;
    if (isset($detailPages[$currentFile])) {
        [$detailParent, $detailLabel] = $detailPages[$currentFile];
        if ($detailParent !== null) $currentFile = $detailParent;
    }

    // Navigation items for the sidebar. Each item has a section, label, href, and optional roles.
    // 'roles' => ['admissions'] etc. = visible only to that role. If omitted = shared/accessible to all
    $navItems = [
        [
            'section' => 'REGISTRATION',
            'links' => [
                ['folder' => 'student', 'file' => 'enrollment.php', 'label' => 'Enrollment', 'roles' => ['student', 'parent'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'student', 'file' => 'requirements.php', 'label' => 'Requirements', 'roles' => ['student', 'parent'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /><path d="m9 14 2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'student', 'file' => 'assessment.php', 'label' => 'Assessment', 'roles' => ['student', 'parent'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 11l3 3L22 4" stroke-linecap="round" stroke-linejoin="round" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'student', 'file' => 'payments.php', 'label' => 'Payments', 'roles' => ['student', 'parent'], 'accentColor' => '#FBBF24', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 10h20" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'student', 'file' => 'certificate.php', 'label' => 'Certificate of Registration', 'roles' => ['student', 'parent'], 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" stroke-linecap="round" stroke-linejoin="round" /><path d="M14 2v6h6M9 15l2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'student', 'file' => 'scholarship.php', 'label' => 'Apply for Scholarship', 'roles' => ['student', 'parent'], 'accentColor' => '#A78BFA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 10 12 5 2 10l10 5 10-5Z" stroke-linecap="round" stroke-linejoin="round" /><path d="M6 12v5c0 1.1 2.7 2 6 2s6-.9 6-2v-5" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'REVIEW',
            'links' => [
                ['folder' => 'admissions', 'file' => 'admissions.php', 'label' => 'Applications Review', 'roles' => ['admissions'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><path d="m9 14 2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'guidance', 'file' => 'interviews.php', 'label' => 'SHS Interviews', 'roles' => ['guidance', 'admissions', 'principal', 'ict_head'], 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'treasury', 'file' => 'payment_transactions.php', 'label' => 'Payment Transactions', 'roles' => ['treasury'], 'accentColor' => '#F59E0B', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'treasury', 'file' => 'payment_verification.php', 'label' => 'Payment Verification', 'roles' => ['treasury'], 'accentColor' => '#FBBF24', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 10h20" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'finance', 'file' => 'finance.php', 'label' => 'Fees & Scholarships', 'roles' => ['principal', 'treasury'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'registrar', 'file' => 'enrolled_students.php', 'label' => 'Enrolled Students', 'roles' => ['registrar'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><circle cx="9" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'registrar', 'file' => 'student_records.php', 'label' => 'Student Records', 'roles' => ['registrar'], 'accentColor' => '#818CF8', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'ADMINISTRATION',
            'links' => [
                ['folder' => 'ict', 'file' => 'school_years.php', 'label' => 'School Years', 'roles' => ['principal', 'ict_head'], 'accentColor' => '#22D3EE', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'registrar', 'file' => 'curriculum.php', 'label' => 'Curriculum', 'roles' => ['principal', 'registrar'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>'],
                ['folder' => 'registrar', 'file' => 'sections.php', 'label' => 'Sections', 'roles' => ['principal', 'registrar'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>'],
                ['folder' => 'registrar', 'file' => 'teaching_load.php', 'label' => 'Teaching Load', 'roles' => ['principal', 'registrar'], 'accentColor' => '#FB923C', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>'],
                ['folder' => 'ict', 'file' => 'user_management.php', 'label' => 'User Management', 'roles' => ['ict_head'], 'accentColor' => '#A78BFA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="9" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'links' => [
                ['folder' => 'student', 'file' => 'grades.php', 'label' => 'Grades', 'roles' => ['student', 'parent'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 12h-4l-3 9L9 3l-3 9H2" stroke-linecap="round" stroke-linejoin="round"/></svg>'],
            ],
        ],
        [
            'section' => 'TEACHING',
            'links' => [
                ['folder' => 'faculty', 'file' => 'my_classes.php', 'label' => 'My Classes', 'roles' => ['faculty'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>'],
            ],
        ],
        [
            'section' => 'RESOURCES',
            'links' => [
                ['folder' => 'shared', 'file' => 'announcements.php', 'label' => 'Announcements', 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="m3 11 18-5v12L3 14v-3z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'shared', 'file' => 'calendar.php', 'label' => 'Academic Calendar', 'accentColor' => '#22D3EE', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'shared', 'file' => 'documents.php', 'label' => 'Document Repository', 'accentColor' => '#FB923C', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2Z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'ACCOUNT',
            'links' => [
                ['folder' => 'shared', 'file' => 'profile.php', 'label' => 'My Profile', 'accentColor' => '#4ADE80', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="9" cy="10" r="2" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
    ];

    $normalizedRole = strtolower($userRole);
    $visibleNavItems = [];
    foreach ($navItems as $group) {
        $visibleLinks = array_filter($group['links'], function ($link) use ($normalizedRole) {
            if (empty($link['roles']) || in_array($normalizedRole, $link['roles'], true)) return true;
            // ICT Head (super admin) sees every staff page, but not the parent/student enrollment pages.
            return $normalizedRole === 'ict_head' && $link['folder'] !== 'student';
        });
        if (!empty($visibleLinks)) {
            $visibleNavItems[] = ['section' => $group['section'], 'links' => array_values($visibleLinks)];
        }
    }

    // Compute the correct href + active-state for every visible link to make shared pages work
    $currentLink = null;
    $currentGroupLabel = null;
    foreach ($visibleNavItems as &$group) {
        foreach ($group['links'] as &$link) {
            $link['computedHref'] = ($link['folder'] === $currentDir)
                ? $link['file']
                : '../' . $link['folder'] . '/' . $link['file'];

            $link['isActive'] = ($link['folder'] === $currentDir && $link['file'] === $currentFile);
            if ($link['isActive']) {
                $currentLink = $link;
                $currentGroupLabel = ucfirst(strtolower($group['section']));
            }
        }
    }
    unset($group, $link);
    ?>
    <!DOCTYPE html>
    <html lang="en" class="h-full antialiased">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title><?= htmlspecialchars($pageTitle) ?></title>
      <?= ui_head('../') ?>
    </head>
    <body class="min-h-screen bg-page text-slate-800">
    <div class="min-h-screen flex bg-page">
      <aside class="w-64 shrink-0 bg-[#16233f] text-gray-300 sticky top-0 h-screen flex-col hidden md:flex">
        <div class="px-5 py-5 border-b border-white/10 shrink-0">
          <span class="text-lg font-semibold flex items-center gap-2">
            <?php /* Drop your RedeemerHub logo at images/redeemerhub_logo.svg (or .png) — it appears here; if the file is missing nothing breaks. */ ?>
            <img src="../images/redeemerhub_logo.svg" alt="" class="h-7 w-auto" onerror="if(!this.dataset.f){this.dataset.f=1;this.src='../images/redeemerhub_logo.png';}else{this.remove();}">
            <span><span class="text-logo-green">HRSK</span>
            <span class="text-logo-blue"> • RedeemerHub</span></span>
          </span>
        </div>
        <div class="px-5 py-4 flex items-center gap-3 border-b border-white/10 shrink-0">
          <div class="w-9 h-9 rounded-full bg-white/10 flex items-center justify-center text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><circle cx="12" cy="8" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </div>
          <div>
            <p class="text-white text-sm font-medium"><?= htmlspecialchars($userName) ?></p>
            <p class="text-xs text-gray-400"><?= htmlspecialchars($displayRole) ?></p>
          </div>
        </div>
        <?php if ($showChildSwitcher): ?>
          <div class="px-5 py-2.5 border-b border-white/10 shrink-0 text-xs text-gray-300 truncate">
            <span class="text-gray-500">Viewing:</span>
            <?= $activeChildName ? htmlspecialchars($activeChildName) : 'No child selected' ?>
          </div>
        <?php endif; ?>
        <nav class="flex-1 py-4 overflow-y-auto min-h-0">
          <?php foreach ($visibleNavItems as $groupIndex => $group): ?>
            <div class="mb-5">
              <div class="px-5 flex items-center gap-2 mb-2<?= $groupIndex > 0 ? ' pt-4 border-t border-white/10' : '' ?>">
                <p class="text-[11px] font-bold text-gray-500 tracking-widest"><?= htmlspecialchars($group['section']) ?></p>
              </div>
              <?php foreach ($group['links'] as $link): ?>
                <a href="<?= htmlspecialchars($link['computedHref']) ?>" class="flex items-center gap-2.5 px-5 py-2 text-sm border-l-[6px] transition-colors <?= $link['isActive'] ? 'border-accent bg-white/5 text-white font-medium' : 'border-transparent text-gray-400 hover:text-white hover:bg-white/5' ?>">
                  <span class="shrink-0 transition-colors" style="color: <?= $link['isActive'] ? $link['accentColor'] : '#9CA3AF' ?>;"><?= $link['icon'] ?></span>
                  <?= htmlspecialchars($link['label']) ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </nav>
        <div class="border-t border-white/10 px-5 py-4 shrink-0">
          <a href="<?= htmlspecialchars($signOutHref) ?>" class="flex items-center gap-2.5 text-sm text-gray-400 hover:text-white transition-colors">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 17l5-5-5-5M21 12H9" stroke-linecap="round" stroke-linejoin="round" /></svg>
            Sign Out
          </a>
        </div>
      </aside>
      <div class="flex-1 min-w-0">
        <div class="border-b border-gray-200 bg-white px-6 md:px-8 py-3">
          <?php
            // Breadcrumb: Role (home) > Group > Page > (Detail). Role links to that role's home page.
            $homeHref = '../' . role_home_path(strtolower($userRole) === 'parent' ? 'student' : strtolower($userRole));
            $crumbs = [['label' => $displayRole, 'href' => $homeHref]];
            if (!empty($options['breadcrumbs'])) {
                foreach ($options['breadcrumbs'] as $c) $crumbs[] = $c;
            } elseif ($currentLink) {
                if ($currentGroupLabel) $crumbs[] = ['label' => $currentGroupLabel, 'href' => null, 'muted' => true];
                $crumbs[] = ['label' => $currentLink['label'], 'href' => $detailLabel ? $currentLink['computedHref'] : null];
                if ($detailLabel) $crumbs[] = ['label' => $detailLabel, 'href' => null];
            } elseif ($detailLabel) {
                $crumbs[] = ['label' => $detailLabel, 'href' => null];
            }
            $lastCrumb = count($crumbs) - 1;
          ?>
          <nav class="flex items-center gap-1.5 text-sm text-gray-500 flex-wrap" aria-label="Breadcrumb">
            <?php foreach ($crumbs as $ci => $crumb): ?>
              <?php if ($ci > 0): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg><?php endif; ?>
              <?php if ($ci === $lastCrumb): ?>
                <span class="text-gray-900 font-medium" aria-current="page"><?= htmlspecialchars($crumb['label']) ?></span>
              <?php elseif (!empty($crumb['href'])): ?>
                <a href="<?= htmlspecialchars($crumb['href']) ?>" class="hover:text-gray-900 hover:underline transition-colors"><?= htmlspecialchars($crumb['label']) ?></a>
              <?php else: ?>
                <span><?= htmlspecialchars($crumb['label']) ?></span>
              <?php endif; ?>
            <?php endforeach; ?>
          </nav>
        </div>
        <?= $pageContent ?>
      </div>
    </div>
    <?php ui_required_marks(); ?>
    </body>
    </html>
    <?php
}
