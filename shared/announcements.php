<?php
require_once __DIR__ . '/../includes/any_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head'];
$isStaff = in_array($loggedInUserRole, $staffRoles, true);

$categories = ['Enrollment', 'Scholarship', 'Finance', 'General'];
$categoryStyles = [
    'Enrollment' => 'bg-blue-50 text-primary',
    'Scholarship' => 'bg-status-green-bg text-status-green-text',
    'Finance' => 'bg-status-amber-bg text-status-amber-text',
    'General' => 'bg-gray-100 text-gray-600',
];

$message = '';

// ===== HANDLE CREATE / UPDATE / DELETE / PIN — STAFF ONLY =====
if ($isStaff && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $announceId = (int) ($_POST['announce_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $category = $_POST['category'] ?? 'General';
        $audience = $_POST['audience'] ?? 'everyone';
        $pinned = isset($_POST['pinned']) ? 1 : 0;

        if ($title !== '' && $body !== '' && in_array($category, $categories, true) && in_array($audience, ['students', 'staff', 'everyone'], true)) {
            if ($announceId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE announcements SET announce_title = ?, announce_body = ?, announce_category = ?, announce_audience = ?, announce_pinned = ?
                     WHERE announce_id = ?'
                );
                $stmt->execute([$title, $body, $category, $audience, $pinned, $announceId]);
                $message = 'Announcement updated.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO announcements (announce_title, announce_body, announce_category, announce_audience, announce_pinned, announce_author_id)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$title, $body, $category, $audience, $pinned, $loggedInUserId]);
                $message = 'Announcement posted.';
            }
        }
    }

    if ($action === 'delete') {
        $announceId = (int) ($_POST['announce_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM announcements WHERE announce_id = ?');
        $stmt->execute([$announceId]);
        $message = 'Announcement deleted.';
    }

    if ($action === 'toggle_pin') {
        $announceId = (int) ($_POST['announce_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE announcements SET announce_pinned = NOT announce_pinned WHERE announce_id = ?');
        $stmt->execute([$announceId]);
    }
}

// ===== LOAD ANNOUNCEMENTS =====
// Staff see everything (so they can manage posts meant for any audience).
// Students only see posts meant for 'students' or 'everyone'.
if ($isStaff) {
    $sql = "SELECT a.*, s.staff_first_name AS user_first_name, s.staff_last_name AS user_last_name
            FROM announcements a
            LEFT JOIN staff s ON s.staff_id = a.announce_author_id
            ORDER BY a.announce_pinned DESC, a.announce_created_at DESC";
    $stmt = $pdo->query($sql);
} else {
    $sql = "SELECT a.*, s.staff_first_name AS user_first_name, s.staff_last_name AS user_last_name
            FROM announcements a
            LEFT JOIN staff s ON s.staff_id = a.announce_author_id
            WHERE a.announce_audience IN ('students', 'everyone')
            ORDER BY a.announce_pinned DESC, a.announce_created_at DESC";
    $stmt = $pdo->query($sql);
}
$announcements = $stmt->fetchAll();

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Announcements</h1>
      <p class="text-gray-500 text-sm md:text-base">Stay updated with school news and important notices</p>
    </div>
    <?php if ($isStaff): ?>
      <button type="button" onclick="openAnnounceModal()" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2.5 rounded-lg transition-colors shrink-0">
        + New Announcement
      </button>
    <?php endif; ?>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>

  <?php if (empty($announcements)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No announcements yet.</p>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($announcements as $a): ?>
        <?php
          $authorName = trim(($a['user_first_name'] ?? '') . ' ' . ($a['user_last_name'] ?? ''));
          $displayDate = date('F j, Y · g:i A', strtotime($a['announce_created_at']));
        ?>
        <div class="bg-card border border-gray-200 rounded-xl p-6">
          <div class="flex items-start gap-4">
            <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 <?= $a['announce_pinned'] ? 'bg-status-amber-bg' : 'bg-blue-50' ?>">
              <?php if ($a['announce_pinned']): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-status-amber-text">
                  <path d="M12 17v5m-5-9V4a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v9l2 3H5l2-3Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                  <path d="M6 4h9l3 3v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              <?php endif; ?>
            </div>

            <div class="min-w-0 flex-1">
              <div class="flex items-start justify-between gap-3 flex-wrap mb-1">
                <div class="flex items-center gap-2 flex-wrap">
                  <h2 class="font-semibold text-gray-900"><?= htmlspecialchars($a['announce_title']) ?></h2>
                  <?php if ($a['announce_pinned']): ?>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-amber-bg text-status-amber-text">Pinned</span>
                  <?php endif; ?>
                  <?php if ($isStaff): ?>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-gray-100 text-gray-600">
                      <?= htmlspecialchars(strtoupper($a['announce_audience'])) ?>
                    </span>
                  <?php endif; ?>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md shrink-0 <?= $categoryStyles[$a['announce_category']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars($a['announce_category']) ?>
                </span>
              </div>
              <p class="text-xs text-gray-500 mb-3">
                <?= htmlspecialchars($displayDate) ?><?= $authorName ? ' · By ' . htmlspecialchars($authorName) : '' ?>
              </p>
              <p class="text-sm text-gray-600 mb-3"><?= nl2br(htmlspecialchars($a['announce_body'])) ?></p>

              <?php if ($isStaff): ?>
                <div class="flex items-center gap-2 pt-2 border-t border-gray-100">
                  <button type="button"
                    onclick='openAnnounceModal(<?= json_encode([
                      "id" => $a["announce_id"],
                      "title" => $a["announce_title"],
                      "body" => $a["announce_body"],
                      "category" => $a["announce_category"],
                      "audience" => $a["announce_audience"],
                      "pinned" => (bool) $a["announce_pinned"],
                    ]) ?>)'
                    class="text-xs font-medium text-primary hover:underline">
                    Edit
                  </button>
                  <form method="POST" class="inline">
                    <input type="hidden" name="action" value="toggle_pin">
                    <input type="hidden" name="announce_id" value="<?= $a['announce_id'] ?>">
                    <button type="submit" class="text-xs font-medium text-gray-500 hover:text-gray-700">
                      <?= $a['announce_pinned'] ? 'Unpin' : 'Pin' ?>
                    </button>
                  </form>
                  <form method="POST" class="inline" onsubmit="return confirm('Delete this announcement? This cannot be undone.')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="announce_id" value="<?= $a['announce_id'] ?>">
                    <button type="submit" class="text-xs font-medium text-status-red-text hover:underline">
                      Delete
                    </button>
                  </form>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($isStaff): ?>
<!-- ===== CREATE/EDIT MODAL — STAFF ONLY ===== -->
<div id="announceModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-lg p-6">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="announceModalTitle">New Announcement</h3>
      <button type="button" onclick="closeAnnounceModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>

    <form method="POST" class="space-y-4">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="announce_id" id="modal_announce_id" value="">

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Title <span class="text-red-500">*</span></label>
        <input type="text" name="title" id="modal_title" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Body <span class="text-red-500">*</span></label>
        <textarea name="body" id="modal_body" required rows="4" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"></textarea>
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Category</label>
          <select name="category" id="modal_category" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Audience</label>
          <select name="audience" id="modal_audience" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="everyone">Everyone</option>
            <option value="students">Students Only</option>
            <option value="staff">Staff Only</option>
          </select>
        </div>
      </div>

      <label class="flex items-center gap-2 cursor-pointer">
        <input type="checkbox" name="pinned" id="modal_pinned" class="w-4 h-4 rounded accent-primary">
        <span class="text-sm text-gray-700">Pin this announcement</span>
      </label>

      <div class="flex gap-3 pt-2">
        <button type="submit" class="flex-1 bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors">Save</button>
        <button type="button" onclick="closeAnnounceModal()" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openAnnounceModal(data) {
    document.getElementById('announceModal').classList.remove('hidden');
    document.getElementById('announceModal').classList.add('flex');

    if (data) {
      document.getElementById('announceModalTitle').textContent = 'Edit Announcement';
      document.getElementById('modal_announce_id').value = data.id;
      document.getElementById('modal_title').value = data.title;
      document.getElementById('modal_body').value = data.body;
      document.getElementById('modal_category').value = data.category;
      document.getElementById('modal_audience').value = data.audience;
      document.getElementById('modal_pinned').checked = data.pinned;
    } else {
      document.getElementById('announceModalTitle').textContent = 'New Announcement';
      document.getElementById('modal_announce_id').value = '';
      document.getElementById('modal_title').value = '';
      document.getElementById('modal_body').value = '';
      document.getElementById('modal_category').value = 'General';
      document.getElementById('modal_audience').value = 'everyone';
      document.getElementById('modal_pinned').checked = false;
    }
  }

  function closeAnnounceModal() {
    document.getElementById('announceModal').classList.add('hidden');
    document.getElementById('announceModal').classList.remove('flex');
  }
</script>
<?php endif; ?>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Announcements — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>