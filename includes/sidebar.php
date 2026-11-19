<?php
// includes/sidebar.php — ONE sidebar renderer for student, staff, and shared pages
require_once __DIR__ . '/ui.php';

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
    // so every page shows where you are. [parent file, breadcrumb label]
    $detailPages = [
        'staff' => [
            'admissions_view.php'      => ['admissions.php', 'Application'],
            'scholarship_view.php'     => ['scholarships.php', 'Application'],
            'student_record_view.php'  => [(($_GET['from'] ?? '') === 'enrolled') ? 'enrolled_students.php' : 'student_records.php', 'Student Record'],
            'section_students.php'     => ['sections.php', 'Section Students'],
            'payment_add.php'          => ['payment_transactions.php', 'Record Payment'],
        ],
        'student' => [
            'select_student.php'       => [null, 'Your Children'],
        ],
    ];
    $detailLabel = null;
    if (isset($detailPages[$currentDir][$currentFile])) {
        [$detailParent, $detailLabel] = $detailPages[$currentDir][$currentFile];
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
                ['folder' => 'staff', 'file' => 'admissions.php', 'label' => 'Applications Review', 'roles' => ['admissions'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><path d="m9 14 2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'interviews.php', 'label' => 'SHS Interviews', 'roles' => ['guidance', 'admissions', 'principal', 'ict_head'], 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'payment_transactions.php', 'label' => 'Payment Transactions', 'roles' => ['treasury'], 'accentColor' => '#F59E0B', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'payment_verification.php', 'label' => 'Payment Verification', 'roles' => ['treasury'], 'accentColor' => '#FBBF24', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 10h20" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'fee_schedule.php', 'label' => 'Fee Schedule', 'roles' => ['principal', 'treasury'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'enrolled_students.php', 'label' => 'Enrolled Students', 'roles' => ['registrar'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><circle cx="9" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'student_records.php', 'label' => 'Student Records', 'roles' => ['registrar'], 'accentColor' => '#818CF8', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'scholarships.php', 'label' => 'Scholarship Applications', 'roles' => ['principal'], 'accentColor' => '#A78BFA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 10 12 5 2 10l10 5 10-5Z" stroke-linecap="round" stroke-linejoin="round" /><path d="M6 12v5c0 1.1 2.7 2 6 2s6-.9 6-2v-5" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'scholarship_programs.php', 'label' => 'Scholarship Programs', 'roles' => ['principal'], 'accentColor' => '#F59E0B', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 2v20M2 12h20" stroke-linecap="round" stroke-linejoin="round" /><circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'ADMINISTRATION',
            'links' => [
                ['folder' => 'staff', 'file' => 'school_years.php', 'label' => 'School Years', 'roles' => ['principal', 'ict_head'], 'accentColor' => '#22D3EE', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['folder' => 'staff', 'file' => 'curriculum.php', 'label' => 'Curriculum', 'roles' => ['principal', 'registrar'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>'],
                ['folder' => 'staff', 'file' => 'sections.php', 'label' => 'Sections', 'roles' => ['principal', 'registrar'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>'],
                ['folder' => 'staff', 'file' => 'user_management.php', 'label' => 'User Management', 'roles' => ['ict_head'], 'accentColor' => '#A78BFA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="9" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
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
            return empty($link['roles']) || in_array($normalizedRole, $link['roles'], true);
        });
        if (!empty($visibleLinks)) {
            $visibleNavItems[] = ['section' => $group['section'], 'links' => array_values($visibleLinks)];
        }
    }

    // Compute the correct href + active-state for every visible link to make shared pages work
    $currentLink = null;
    foreach ($visibleNavItems as &$group) {
        foreach ($group['links'] as &$link) {
            $link['computedHref'] = ($link['folder'] === $currentDir)
                ? $link['file']
                : '../' . $link['folder'] . '/' . $link['file'];

            $link['isActive'] = ($link['folder'] === $currentDir && $link['file'] === $currentFile);
            if ($link['isActive']) {
                $currentLink = $link;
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
      <?php require __DIR__ . '/css_assets.php'; ?>
    </head>
    <body class="min-h-screen bg-page text-slate-800">
    <div class="min-h-screen flex bg-page">
      <aside class="w-64 shrink-0 bg-[#16233f] text-gray-300 sticky top-0 h-screen flex-col hidden md:flex">
        <div class="px-5 py-5 border-b border-white/10 shrink-0">
          <span class="text-lg font-semibold">
            <span class="text-logo-green">HRSK</span>
            <span class="text-logo-blue"> • RedeemerHub</span>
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
          <a href="<?= $currentDir === 'student' ? 'select_student.php' : '../student/select_student.php' ?>" class="px-5 py-2.5 flex items-center justify-between gap-2 border-b border-white/10 shrink-0 text-xs text-gray-300 hover:text-white hover:bg-white/5 transition-colors">
            <span class="truncate">
              <span class="text-gray-500">Viewing:</span>
              <?= $activeChildName ? htmlspecialchars($activeChildName) : 'Select a child' ?>
            </span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 shrink-0"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </a>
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
          <nav class="flex items-center gap-1.5 text-sm text-gray-500 flex-wrap">
            <span><?= htmlspecialchars($displayRole) ?></span>
            <?php if (!empty($options['breadcrumbs'])): ?>
              <?php foreach ($options['breadcrumbs'] as $crumb): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <?php if (!empty($crumb['href'])): ?>
                  <a href="<?= htmlspecialchars($crumb['href']) ?>" class="hover:text-gray-700 transition-colors"><?= htmlspecialchars($crumb['label']) ?></a>
                <?php else: ?>
                  <span class="text-gray-900 font-medium"><?= htmlspecialchars($crumb['label']) ?></span>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php elseif ($currentLink): ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
              <?php if ($detailLabel): ?>
                <a href="<?= htmlspecialchars($currentLink['computedHref']) ?>" class="hover:text-gray-700 transition-colors"><?= htmlspecialchars($currentLink['label']) ?></a>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <span class="text-gray-900 font-medium"><?= htmlspecialchars($detailLabel) ?></span>
              <?php else: ?>
                <span class="text-gray-900 font-medium"><?= htmlspecialchars($currentLink['label']) ?></span>
              <?php endif; ?>
            <?php elseif ($detailLabel): ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
              <span class="text-gray-900 font-medium"><?= htmlspecialchars($detailLabel) ?></span>
            <?php endif; ?>
          </nav>
        </div>
        <?= $pageContent ?>
      </div>
    </div>
    </body>
    </html>
    <?php
}
?>