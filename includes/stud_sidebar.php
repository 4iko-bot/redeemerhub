<?php

$navItems = [
  [
    'section' => 'REGISTRATION',
    'links' => [
      ['href' => 'enrollment.php', 'label' => 'My Enrollment', 'accentColor' => '#60A5FA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'requirements.php', 'label' => 'Requirements', 'accentColor' => '#34D399', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" stroke-linecap="round" stroke-linejoin="round" /><rect x="9" y="3" width="6" height="4" rx="1" stroke-linecap="round" stroke-linejoin="round" /><path d="m9 14 2 2 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'payments.php', 'label' => 'Payments', 'accentColor' => '#FBBF24', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M2 10h20" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'scholarship.php', 'label' => 'Apply for Scholarship', 'accentColor' => '#A78BFA', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 10 12 5 2 10l10 5 10-5Z" stroke-linecap="round" stroke-linejoin="round" /><path d="M6 12v5c0 1.1 2.7 2 6 2s6-.9 6-2v-5" stroke-linecap="round" stroke-linejoin="round" /><path d="M22 10v6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
    ],
  ],
  [
    'section' => 'RESOURCES',
    'links' => [
      ['href' => 'announcements.php', 'label' => 'Announcements', 'accentColor' => '#F472B6', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="m3 11 18-5v12L3 14v-3z" stroke-linecap="round" stroke-linejoin="round" /><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'calendar.php', 'label' => 'Academic Calendar', 'accentColor' => '#22D3EE', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" /><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'documents.php', 'label' => 'Document Repository', 'accentColor' => '#FB923C', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2Z" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ['href' => 'chatbot.php', 'label' => 'AI Chatbot', 'accentColor' => '#818CF8', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><circle cx="12" cy="11" r="8" stroke-linecap="round" stroke-linejoin="round" /><path d="M8.5 19.5 7 22l3.3-1.7" stroke-linecap="round" stroke-linejoin="round" /><path d="M9 11h.01M12 11h.01M15 11h.01" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
      ],
  ],
  [
    'section' => 'ACCOUNT',
    'links' => [
      ['href' => 'profile.php', 'label' => 'My Profile', 'accentColor' => '#4ADE80', 'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect x="3" y="4" width="18" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="9" cy="10" r="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M15 8h4M15 12h4M6 16h12" stroke-linecap="round" stroke-linejoin="round" /></svg>'],
    ],
  ],
];

function render_app_shell(array $options): void {
    global $navItems;

    $pageContent = $options['pageContent'] ?? '';
    $pageTitle   = $options['pageTitle'] ?? 'Student Portal';
    $userName    = $options['userName'] ?? 'Student';
    $userRole    = $options['userRole'] ?? 'Student';
    $signOutHref = $options['signOutHref'] ?? '../logout.php';

    $currentFile = basename($_SERVER['SCRIPT_NAME']);

    $allLinks = [];
    foreach ($navItems as $group) {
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
            <span class="text-logo-green"><?= htmlspecialchars($options['brandPrimary'] ?? 'HRSK') ?></span>
            <span class="text-logo-blue"> • <?= htmlspecialchars($options['brandSecondary'] ?? 'enrollero') ?></span>
          </span>
        </div>
        <div class="px-5 py-4 flex items-center gap-3 border-b border-white/10 shrink-0">
          <div class="w-9 h-9 rounded-full bg-white/10 flex items-center justify-center text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><circle cx="12" cy="8" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </div>
          <div>
            <p class="text-white text-sm font-medium"><?= htmlspecialchars($userName) ?></p>
            <p class="text-xs text-gray-400"><?= htmlspecialchars($userRole) ?></p>
          </div>
        </div>
        <nav class="flex-1 py-4 overflow-y-auto min-h-0">
          <?php foreach ($navItems as $groupIndex => $group): ?>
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
            <?php
              $breadcrumbs = $options['breadcrumbs'] ?? null;
            ?>
            <?php if ($breadcrumbs): ?>
              <span><?= htmlspecialchars($options['sectionLabel'] ?? 'Student') ?></span>
              <?php foreach ($breadcrumbs as $crumb): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <?php if (!empty($crumb['href'])): ?>
                  <a href="<?= htmlspecialchars($crumb['href']) ?>" class="hover:text-gray-700 transition-colors"><?= htmlspecialchars($crumb['label']) ?></a>
                <?php else: ?>
                  <span class="text-gray-900 font-medium"><?= htmlspecialchars($crumb['label']) ?></span>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php else: ?>
              <span><?= htmlspecialchars($options['sectionLabel'] ?? 'Student') ?></span>
              <?php if ($currentLink): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5 text-gray-400"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <span class="text-gray-900 font-medium"><?= htmlspecialchars($currentLink['label']) ?></span>
              <?php endif; ?>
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