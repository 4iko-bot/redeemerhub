<?php
// includes/staff_sidebar.php — shared sidebar for all staff roles.
function render_staff_shell(array $options): void {
    $pageContent = $options['pageContent'] ?? '';
    $pageTitle   = $options['pageTitle'] ?? 'Staff Portal';
    $userName    = $options['userName'] ?? 'Staff';
    $userRole    = $options['userRole'] ?? 'Staff';
    $signOutHref = $options['signOutHref'] ?? '../logout.php';

    $currentFile = basename($_SERVER['SCRIPT_NAME']);

    $navItems = [
        [
            'section' => 'REVIEW',
            'links' => [
                ['href' => 'adm_applications.php', 'label' => 'Applications Review', 'roles' => ['admissions'], 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><path d="m9 14 2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['href' => 'payment_verification.php', 'label' => 'Payment Verification', 'roles' => ['treasury'], 'accentColor' => '#FBBF24', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 10h20" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['href' => 'enrolled_students.php', 'label' => 'Enrolled Students', 'roles' => ['registrar'], 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><circle cx="9" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'SHARED',
            'links' => [
                ['href' => 'announcements.php', 'label' => 'Announcements', 'roles' => 'shared', 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="m3 11 18-5v12L3 14v-3z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['href' => 'calendar.php', 'label' => 'Academic Calendar', 'roles' => 'shared', 'accentColor' => '#22D3EE', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['href' => 'documents.php', 'label' => 'Document Repository', 'roles' => 'shared', 'accentColor' => '#FB923C', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2Z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
                ['href' => 'chatbot.php', 'label' => 'AI Chatbot', 'roles' => 'shared', 'accentColor' => '#818CF8', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><circle cx="12" cy="11" r="8" stroke-linecap="round" stroke-linejoin="round" /><path d="M8.5 19.5 7 22l3.3-1.7" stroke-linecap="round" stroke-linejoin="round" /><path d="M9 11h.01M12 11h.01M15 11h.01" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
        [
            'section' => 'ACCOUNT',
            'links' => [
                ['href' => 'profile.php', 'label' => 'My Profile', 'roles' => 'shared', 'accentColor' => '#4ADE80', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="9" cy="10" r="2" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
            ],
        ],
    ];

    $currentRole = $_SESSION['user_role'] ?? '';

    // Filter down to only the links this role is actually allowed to see
    $visibleNavItems = [];
    foreach ($navItems as $group) {
        $visibleLinks = array_filter($group['links'], function ($link) use ($currentRole) {
            return $link['roles'] === 'shared' || in_array($currentRole, $link['roles'], true);
        });
        if (!empty($visibleLinks)) {
            $visibleNavItems[] = ['section' => $group['section'], 'links' => array_values($visibleLinks)];
        }
    }

    $allLinks = [];
    foreach ($visibleNavItems as $group) {
        foreach ($group['links'] as $link) {
            $allLinks[] = $link;
        }
    }
    $currentLink = null;
    foreach ($allLinks as $link) {
        if ($link['href'] === $currentFile) {
            $currentLink = $link;
            break;
        }
    }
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
            <span class="text-logo-blue"> • enrollero</span>
          </span>
        </div>
        <div class="px-5 py-4 flex items-center gap-3 border-b border-white/10 shrink-0">
          <div class="w-9 h-9 rounded-full bg-white/10 flex items-center justify-center text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><circle cx="12" cy="8" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </div>
          <div>
            <p class="text-white text-sm font-medium"><?= htmlspecialchars($userName) ?></p>
            <p class="text-xs text-gray-400"><?= htmlspecialchars(ucfirst($userRole)) ?></p>
          </div>
        </div>
        <nav class="flex-1 py-4 overflow-y-auto min-h-0">
          <?php foreach ($visibleNavItems as $groupIndex => $group): ?>
            <div class="mb-5">
              <div class="px-5 flex items-center gap-2 mb-2<?= $groupIndex > 0 ? ' pt-4 border-t border-white/10' : '' ?>">
                <p class="text-[11px] font-bold text-gray-500 tracking-widest"><?= htmlspecialchars($group['section']) ?></p>
              </div>
              <?php foreach ($group['links'] as $link): ?>
                <?php $isActive = ($currentFile === $link['href']); ?>
                <a href="<?= htmlspecialchars($link['href']) ?>" class="flex items-center gap-2.5 px-5 py-2 text-sm border-l-[6px] transition-colors <?= $isActive ? 'border-accent bg-white/5 text-white font-medium' : 'border-transparent text-gray-400 hover:text-white hover:bg-white/5' ?>">
                  <span class="shrink-0 transition-colors" style="color: <?= $isActive ? $link['accentColor'] : '#9CA3AF' ?>;"><?= $link['icon'] ?></span>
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
          <nav class="flex items-center gap-1.5 text-sm text-gray-500">
            <span><?= htmlspecialchars(ucfirst($userRole)) ?></span>
            <?php if ($currentLink): ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
              <span class="text-gray-900 font-medium"><?= htmlspecialchars($currentLink['label']) ?></span>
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