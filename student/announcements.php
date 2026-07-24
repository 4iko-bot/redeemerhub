<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';

// Define announcements data
$allAnnouncements = [
  [
    'id' => '1',
    'title' => 'Enrollment for S.Y. 2027–2028 is now open',
    'date' => 'May 1, 2027 · 9:00 AM',
    'author' => 'Admissions Office',
    'body' => 'We are pleased to announce that enrollment for School Year 2027–2028 is now open! Submit your application online through the enrollero. Early enrollment ends on May 20, 2027.',
    'category' => 'Enrollment',
    'pinned' => true,
    'audience' => 'everyone',
  ],
  [
    'id' => '2',
    'title' => 'Last day for scholarship applications',
    'date' => 'April 30, 2027 · 2:00 PM',
    'author' => 'School Administrator',
    'body' => 'Reminder: The deadline for scholarship applications is May 15, 2027. Make sure to submit all required documents before the deadline. Contact the registrar\'s office for any questions.',
    'category' => 'Scholarship',
    'pinned' => true,
    'audience' => 'students',
  ],
  [
    'id' => '3',
    'title' => 'Payment deadline reminder',
    'date' => 'April 25, 2027 · 3:00 PM',
    'author' => 'Finance Office',
    'body' => 'This is a reminder that the second installment payment is due on September 15, 2027. You can pay online through the payment portal or visit the cashier during office hours.',
    'category' => 'Finance',
    'pinned' => false,
    'audience' => 'students',
  ],
  [
    'id' => '4',
    'title' => 'Faculty meeting schedule change',
    'date' => 'April 20, 2027 · 10:00 AM',
    'author' => 'Principal\'s Office',
    'body' => 'This announcement is only relevant to staff and should never appear on a student\'s feed — confirms the audience filter is working.',
    'category' => 'General',
    'pinned' => false,
    'audience' => 'staff',
  ],
];

// Category badge colors
$categoryStyles = [
  'Enrollment' => 'bg-blue-50 text-primary',
  'Scholarship' => 'bg-status-green-bg text-status-green-text',
  'Finance' => 'bg-status-amber-bg text-status-amber-text',
  'General' => 'bg-gray-100 text-gray-600',
];

// Filter to only what a student should see (students + everyone)
$visibleAnnouncements = array_filter($allAnnouncements, function($a) {
  return $a['audience'] === 'students' || $a['audience'] === 'everyone';
});

// Sort by pinned first (descending), then by original order
usort($visibleAnnouncements, function($a, $b) {
  return ($b['pinned'] ? 1 : 0) - ($a['pinned'] ? 1 : 0);
});

// Re-index array
$visibleAnnouncements = array_values($visibleAnnouncements);

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!-- ===== ANNOUNCEMENTS CARD ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Announcements</h1>
    <p class="text-gray-500 text-sm md:text-base mb-6">Stay updated with school news and important notices</p>

    <!-- Announcements List -->
    <div class="space-y-4">
      <?php foreach ($visibleAnnouncements as $a): ?>
        <div class="border border-gray-200 rounded-xl p-6">
          <div class="flex items-start gap-4">
            <!-- Icon -->
            <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 <?= $a['pinned'] ? 'bg-status-amber-bg' : 'bg-blue-50' ?>">
              <?php if ($a['pinned']): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-status-amber-text">
                  <path d="M12 17v5m-5-9V4a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v9l2 3H5l2-3Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                  <path d="M6 4h9l3 3v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              <?php endif; ?>
            </div>

            <!-- Content -->
            <div class="min-w-0 flex-1">
              <div class="flex items-start justify-between gap-3 flex-wrap mb-1">
                <div class="flex items-center gap-2 flex-wrap">
                  <h2 class="font-semibold text-gray-900"><?= htmlspecialchars($a['title']) ?></h2>
                  <?php if ($a['pinned']): ?>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-amber-bg text-status-amber-text">
                      Pinned
                    </span>
                  <?php endif; ?>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md shrink-0 <?= $categoryStyles[$a['category']] ?? '' ?>">
                  <?= htmlspecialchars($a['category']) ?>
                </span>
              </div>
              <p class="text-xs text-gray-500 mb-3">
                <?= htmlspecialchars($a['date']) ?> · By <?= htmlspecialchars($a['author']) ?>
              </p>
              <p class="text-sm text-gray-600"><?= htmlspecialchars($a['body']) ?></p>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php
$pageContent = ob_get_clean();

render_app_shell([

    'pageContent' => $pageContent,
    'pageTitle' => 'Announcements — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>
