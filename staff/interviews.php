<?php
// Senior High career interviews: set the days/hours applicants can visit, schedule them (parents are notified),
// and record the result — which assigns the student's cluster.
$allowedRoles = ['guidance', 'admissions', 'principal', 'ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/curriculum.php';
require_once __DIR__ . '/../includes/mailer.php';

$currentSy = get_current_school_year($pdo);
$syId = (int) $currentSy['sy_id'];
$clusters = get_strand_names(true);

$messages = [];
$errors = [];

$tabs = ['pending' => 'Needs schedule', 'scheduled' => 'Scheduled', 'completed' => 'Completed'];
$tab = $_REQUEST['tab'] ?? 'pending';
if (!isset($tabs[$tab])) $tab = 'pending';

// Loads one applicant with the parent's email and the window they're booked into.
function load_applicant(PDO $pdo, int $enrollmentId, int $syId): ?array {
    $stmt = $pdo->prepare(
        'SELECT e.*, s.student_first_name, s.student_last_name, u.user_email
         FROM enrollments e
         JOIN students s ON s.student_id = e.enrollment_student_id
         LEFT JOIN users u ON u.user_id = e.enrollment_submitted_by
         WHERE e.enrollment_id = ? AND e.enrollment_sy_id = ? AND e.enrollment_interview_status <> "not_required"'
    );
    $stmt->execute([$enrollmentId, $syId]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_window') {
        $date  = $_POST['date'] ?? '';
        $start = $_POST['start'] ?? '';
        $end   = $_POST['end'] ?? '';
        $venue = trim($_POST['venue'] ?? '');
        $note  = trim($_POST['note'] ?? '');
        $cap   = trim($_POST['capacity'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) $errors[] = 'Pick the interview date.';
        elseif ($date < date('Y-m-d')) $errors[] = 'The interview date cannot be in the past.';
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) $errors[] = 'Enter the start and end time.';
        elseif ($end <= $start) $errors[] = 'The end time must be after the start time.';
        if ($venue === '' || mb_strlen($venue) > 150) $errors[] = 'Enter the venue (150 characters max).';
        if (mb_strlen($note) > 255) $errors[] = 'The note is too long (255 characters max).';
        if ($cap !== '' && (!ctype_digit($cap) || (int) $cap < 1)) $errors[] = 'Capacity must be a whole number, or left blank for no limit.';

        if (!$errors) {
            $pdo->prepare('INSERT INTO interview_windows (iw_sy_id, iw_date, iw_start, iw_end, iw_venue, iw_note, iw_capacity, iw_created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$syId, $date, $start, $end, $venue, $note !== '' ? $note : null, $cap !== '' ? (int) $cap : null, $loggedInUserId]);
            $messages[] = 'Interview day added.';
        }
    }

    if ($action === 'delete_window') {
        $wid = (int) ($_POST['window_id'] ?? 0);
        $used = $pdo->prepare('SELECT COUNT(*) FROM enrollments WHERE enrollment_interview_window_id = ?');
        $used->execute([$wid]);
        if ((int) $used->fetchColumn() > 0) {
            $errors[] = 'Applicants are booked into that day. Move them to another day first.';
        } else {
            $pdo->prepare('DELETE FROM interview_windows WHERE iw_id = ? AND iw_sy_id = ?')->execute([$wid, $syId]);
            $messages[] = 'Interview day removed.';
        }
    }

    if ($action === 'schedule') {
        $wid = (int) ($_POST['window_id'] ?? 0);
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['enrollment_ids'] ?? []))));

        $wStmt = $pdo->prepare('SELECT w.*, (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_interview_window_id = w.iw_id) AS booked FROM interview_windows w WHERE iw_id = ? AND iw_sy_id = ?');
        $wStmt->execute([$wid, $syId]);
        $win = $wStmt->fetch();

        if (!$win) $errors[] = 'Pick an interview day.';
        if (!$ids) $errors[] = 'Tick at least one applicant.';
        if ($win && $ids && $win['iw_capacity'] !== null && (int) $win['booked'] + count($ids) > (int) $win['iw_capacity']) {
            $left = max(0, (int) $win['iw_capacity'] - (int) $win['booked']);
            $errors[] = 'That day only has ' . $left . ' slot(s) left.';
        }

        if (!$errors) {
            $ok = 0; $mailed = 0; $noEmail = 0;
            foreach ($ids as $eid) {
                $a = load_applicant($pdo, $eid, $syId);
                if (!$a || $a['enrollment_interview_status'] !== 'pending') continue;
                $pdo->prepare('UPDATE enrollments SET enrollment_interview_status = "scheduled", enrollment_interview_window_id = ? WHERE enrollment_id = ?')
                    ->execute([$wid, $eid]);
                $ok++;
                if (!empty($a['user_email'])) {
                    [$subject, $body] = build_interview_email($a, $win);
                    if (send_system_email($pdo, $a['user_email'], $subject, $body, $eid)) $mailed++;
                } else {
                    $noEmail++;
                }
            }
            $msg = $ok . ' applicant(s) scheduled.';
            if ($ok && !MAIL_ENABLED) $msg .= ' Email is switched off for now, so parents will see the schedule under Assessment in their account.';
            elseif ($ok) {
                $msg .= ' ' . $mailed . ' email(s) sent; the schedule also shows under Assessment in each parent\'s account.';
                if ($mailed < $ok - $noEmail) $msg .= ' Some emails could not be delivered by the mail server (see Recent Emails below).';
            }
            $messages[] = $msg;
        }
    }

    if ($action === 'unschedule') {
        $eid = (int) ($_POST['enrollment_id'] ?? 0);
        $pdo->prepare('UPDATE enrollments SET enrollment_interview_status = "pending", enrollment_interview_window_id = NULL WHERE enrollment_id = ? AND enrollment_sy_id = ? AND enrollment_interview_status = "scheduled"')
            ->execute([$eid, $syId]);
        $messages[] = 'Moved back to "Needs schedule".';
        $tab = 'pending';
    }

    if ($action === 'record_result') {
        $eid     = (int) ($_POST['enrollment_id'] ?? 0);
        $cluster = $_POST['cluster'] ?? '';
        $notes   = trim($_POST['notes'] ?? '');
        $a = load_applicant($pdo, $eid, $syId);

        if (!$a) $errors[] = 'Applicant not found.';
        if (!in_array($cluster, $clusters, true)) $errors[] = 'Pick the cluster the student is assigned to.';
        if (mb_strlen($notes) > 1000) $errors[] = 'Notes are too long (1000 characters max).';
        if ($a && $a['enrollment_section_id'] && ($a['enrollment_strand'] ?? '') !== $cluster) {
            $errors[] = 'This student is already placed in a section. Remove them from it (Sections) before changing the cluster.';
        }

        if (!$errors) {
            $pdo->prepare(
                'UPDATE enrollments SET enrollment_strand = ?, enrollment_interview_status = "completed", enrollment_interview_notes = ?,
                        enrollment_interviewed_by = ?, enrollment_interviewed_at = NOW() WHERE enrollment_id = ?'
            )->execute([$cluster, $notes !== '' ? $notes : null, $loggedInUserId, $eid]);

            if (!empty($a['user_email'])) {
                $nm = $a['student_first_name'] . ' ' . $a['student_last_name'];
                send_system_email($pdo, $a['user_email'], 'Senior High interview result for ' . $nm,
                    "Good day!\n\nThe career interview for " . $nm . " is done. The student has been assigned to the \"" . $cluster . "\" cluster.\n"
                    . "You can now continue with payment under \"Payments\" once the Admissions office has approved the application.\n\nHRSK RedeemerHub", $eid);
            }
            $messages[] = 'Result saved. ' . $a['student_first_name'] . ' ' . $a['student_last_name'] . ' is assigned to ' . $cluster . '.';
            $tab = 'completed';
        }
    }
}

// Interview days (this school year)
$wStmt = $pdo->prepare(
    'SELECT w.*, (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_interview_window_id = w.iw_id) AS booked
     FROM interview_windows w WHERE iw_sy_id = ? ORDER BY iw_date, iw_start'
);
$wStmt->execute([$syId]);
$windows = $wStmt->fetchAll();
$openWindows = array_filter($windows, function ($w) { return $w['iw_date'] >= date('Y-m-d') && ($w['iw_capacity'] === null || (int) $w['booked'] < (int) $w['iw_capacity']); });

// Tab counts + list
$cStmt = $pdo->prepare(
    "SELECT enrollment_interview_status AS st, COUNT(*) AS n FROM enrollments
     WHERE enrollment_sy_id = ? AND enrollment_status IN ('submitted','approved') AND enrollment_interview_status <> 'not_required'
     GROUP BY enrollment_interview_status"
);
$cStmt->execute([$syId]);
$counts = array_fill_keys(array_keys($tabs), 0);
foreach ($cStmt->fetchAll() as $r) $counts[$r['st']] = (int) $r['n'];

$lStmt = $pdo->prepare(
    "SELECT e.*, s.student_first_name, s.student_last_name, w.iw_date, w.iw_start, w.iw_end, w.iw_venue
     FROM enrollments e
     JOIN students s ON s.student_id = e.enrollment_student_id
     LEFT JOIN interview_windows w ON w.iw_id = e.enrollment_interview_window_id
     WHERE e.enrollment_sy_id = ? AND e.enrollment_status IN ('submitted','approved') AND e.enrollment_interview_status = ?
     ORDER BY w.iw_date, w.iw_start, s.student_last_name, s.student_first_name"
);
$lStmt->execute([$syId, $tab]);
$rows = $lStmt->fetchAll();

$emails = [];
try {
    $emails = $pdo->query('SELECT email_to, email_subject, email_sent, email_created_at FROM email_log ORDER BY email_id DESC LIMIT 8')->fetchAll();
} catch (PDOException $e) { /* table not created yet */ }

$inputCls = UI_INPUT . ' w-full';

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('SHS Interviews', 'Grade 11/12 applicants have a short career interview before paying. Set the days and hours, schedule applicants (parents are emailed), then record the result to assign their cluster. S.Y. ' . htmlspecialchars($currentSy['sy_label']) . '.') ?>

  <?php foreach ($messages as $m): ?><?= ui_alert('success', htmlspecialchars($m)) ?><?php endforeach; ?>
  <?= ui_alert_list('error', $errors) ?>

  <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-6 mb-6">
    <div class="<?= UI_CARD_BODY ?> min-w-0 self-start">
      <h2 class="<?= UI_H2 ?>">Interview Days</h2>
      <?php if (!$windows): ?>
        <p class="text-sm text-gray-500">No interview days yet. Add the days and hours applicants may visit the school.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?>">Date &amp; time</th><th class="<?= UI_TH ?>">Venue</th><th class="<?= UI_TH ?>">Booked</th><th class="<?= UI_TH ?>"></th></tr></thead>
            <tbody class="divide-y divide-gray-100">
            <?php foreach ($windows as $w): ?>
              <tr>
                <td class="<?= UI_TD ?>"><?= htmlspecialchars(format_interview_when($w)) ?><?php if ($w['iw_date'] < date('Y-m-d')): ?> <?= ui_badge('gray', 'Past') ?><?php endif; ?></td>
                <td class="<?= UI_TD ?>"><?= htmlspecialchars($w['iw_venue']) ?></td>
                <td class="<?= UI_TD ?>"><?= (int) $w['booked'] ?><?= $w['iw_capacity'] !== null ? ' / ' . (int) $w['iw_capacity'] : '' ?></td>
                <td class="<?= UI_TD ?> text-right">
                  <?php if ((int) $w['booked'] === 0): ?>
                  <form method="POST" onsubmit="return confirm('Remove this interview day?');" class="inline">
                    <input type="hidden" name="action" value="delete_window"><input type="hidden" name="window_id" value="<?= (int) $w['iw_id'] ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
                    <button class="<?= UI_BTN_DANGER_SM ?>">Remove</button>
                  </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <form method="POST" class="<?= UI_CARD_BODY ?>">
      <h2 class="<?= UI_H2 ?>">Add Interview Day</h2>
      <input type="hidden" name="action" value="add_window"><input type="hidden" name="tab" value="<?= $tab ?>">
      <div class="space-y-3">
        <div><label class="<?= UI_LABEL ?>">Date</label><input type="date" name="date" required min="<?= date('Y-m-d') ?>" class="<?= $inputCls ?>"></div>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="<?= UI_LABEL ?>">From</label><input type="time" name="start" value="08:00" required class="<?= $inputCls ?>"></div>
          <div><label class="<?= UI_LABEL ?>">To</label><input type="time" name="end" value="11:00" required class="<?= $inputCls ?>"></div>
        </div>
        <div><label class="<?= UI_LABEL ?>">Venue</label><input type="text" name="venue" maxlength="150" required placeholder="e.g. Guidance Office" class="<?= $inputCls ?>"></div>
        <div><label class="<?= UI_LABEL ?>">Max applicants <span class="text-gray-400">(optional)</span></label><input type="number" name="capacity" min="1" class="<?= $inputCls ?>"></div>
        <div><label class="<?= UI_LABEL ?>">Note to parents <span class="text-gray-400">(optional)</span></label><input type="text" name="note" maxlength="255" placeholder="e.g. Bring a valid ID" class="<?= $inputCls ?>"></div>
        <button class="<?= UI_BTN_PRIMARY ?> w-full">Add day</button>
      </div>
    </form>
  </div>

  <div class="flex flex-wrap gap-2 mb-4">
    <?php foreach ($tabs as $k => $label): ?>
      <a href="?tab=<?= $k ?>" class="<?= $tab === $k ? UI_BTN_PRIMARY : UI_BTN_NEUTRAL ?>"><?= $label ?> (<?= $counts[$k] ?>)</a>
    <?php endforeach; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="<?= UI_EMPTY ?>"><p class="text-sm text-gray-500">No applicants in this list.</p></div>
  <?php elseif ($tab === 'pending'): ?>
    <form method="POST" class="<?= UI_CARD ?>">
      <input type="hidden" name="action" value="schedule"><input type="hidden" name="tab" value="pending">
      <div class="p-4 border-b border-gray-100 flex flex-wrap items-end gap-3">
        <div class="min-w-[240px]">
          <label class="<?= UI_LABEL ?>">Schedule ticked applicants into</label>
          <select name="window_id" required class="<?= $inputCls ?>">
            <option value="">Select an interview day</option>
            <?php foreach ($openWindows as $w): ?><option value="<?= (int) $w['iw_id'] ?>"><?= htmlspecialchars(format_interview_when($w) . ' — ' . $w['iw_venue']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <button class="<?= UI_BTN_PRIMARY ?>">Schedule applicants</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?> w-10"><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)"></th><th class="<?= UI_TH ?>">Student</th><th class="<?= UI_TH ?>">Grade</th><th class="<?= UI_TH ?>">Intended course</th><th class="<?= UI_TH ?>">Application</th><th class="<?= UI_TH ?>"></th></tr></thead>
          <tbody class="divide-y divide-gray-100">
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="<?= UI_TD ?>"><input type="checkbox" class="pick" name="enrollment_ids[]" value="<?= (int) $r['enrollment_id'] ?>"></td>
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($r['student_last_name'] . ', ' . $r['student_first_name']) ?></td>
              <td class="<?= UI_TD ?>"><?= htmlspecialchars($r['enrollment_grade_level']) ?></td>
              <td class="<?= UI_TD ?>"><?= htmlspecialchars($r['enrollment_intended_course'] ?? '—') ?></td>
              <td class="<?= UI_TD ?>"><?= ui_badge($r['enrollment_status'] === 'approved' ? 'green' : 'amber', $r['enrollment_status'] === 'approved' ? 'Approved' : 'Under review') ?></td>
              <td class="<?= UI_TD ?> text-right"><button type="button" class="<?= UI_BTN_OUTLINE_SM ?>" onclick='openResult(<?= json_encode(['id' => (int) $r['enrollment_id'], 'name' => $r['student_first_name'] . ' ' . $r['student_last_name'], 'course' => $r['enrollment_intended_course'], 'cluster' => $r['enrollment_strand'], 'notes' => $r['enrollment_interview_notes']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'>Walk-in result</button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </form>
  <?php else: ?>
    <div class="<?= UI_CARD ?> overflow-x-auto">
      <table class="w-full text-sm">
        <thead><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?>">Student</th><th class="<?= UI_TH ?>">Grade</th><th class="<?= UI_TH ?>">Intended course</th><th class="<?= UI_TH ?>"><?= $tab === 'scheduled' ? 'Interview' : 'Cluster' ?></th><th class="<?= UI_TH ?>"></th></tr></thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($r['student_last_name'] . ', ' . $r['student_first_name']) ?></td>
            <td class="<?= UI_TD ?>"><?= htmlspecialchars($r['enrollment_grade_level']) ?></td>
            <td class="<?= UI_TD ?>"><?= htmlspecialchars($r['enrollment_intended_course'] ?? '—') ?></td>
            <td class="<?= UI_TD ?>">
              <?php if ($tab === 'scheduled'): ?>
                <?= htmlspecialchars(format_interview_when($r)) ?><br><span class="text-xs text-gray-500"><?= htmlspecialchars($r['iw_venue']) ?></span>
              <?php else: ?>
                <?= ui_badge('green', (string) $r['enrollment_strand']) ?>
                <?php if (!empty($r['enrollment_interview_notes'])): ?><p class="text-xs text-gray-500 mt-1 max-w-xs"><?= htmlspecialchars($r['enrollment_interview_notes']) ?></p><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="<?= UI_TD ?> text-right whitespace-nowrap">
              <button type="button" class="<?= $tab === 'scheduled' ? UI_BTN_PRIMARY_SM : UI_BTN_OUTLINE_SM ?>" onclick='openResult(<?= json_encode(['id' => (int) $r['enrollment_id'], 'name' => $r['student_first_name'] . ' ' . $r['student_last_name'], 'course' => $r['enrollment_intended_course'], 'cluster' => $r['enrollment_strand'], 'notes' => $r['enrollment_interview_notes']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'><?= $tab === 'scheduled' ? 'Record result' : 'Edit result' ?></button>
              <?php if ($tab === 'scheduled'): ?>
              <form method="POST" class="inline" onsubmit="return confirm('Remove this booking so it can be rescheduled?');">
                <input type="hidden" name="action" value="unschedule"><input type="hidden" name="enrollment_id" value="<?= (int) $r['enrollment_id'] ?>">
                <button class="<?= UI_BTN_NEUTRAL_SM ?>">Reschedule</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($emails): ?>
  <div class="<?= UI_CARD_BODY ?> mt-6">
    <h2 class="<?= UI_H2 ?>">Recent Emails</h2>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?>">To</th><th class="<?= UI_TH ?>">Subject</th><th class="<?= UI_TH ?>">Mail server</th><th class="<?= UI_TH ?>">When</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($emails as $m): ?>
          <tr>
            <td class="<?= UI_TD ?>"><?= htmlspecialchars($m['email_to']) ?></td>
            <td class="<?= UI_TD ?>"><?= htmlspecialchars($m['email_subject']) ?></td>
            <td class="<?= UI_TD ?>"><?= $m['email_sent'] ? ui_badge('green', 'Accepted') : ui_badge('gray', MAIL_ENABLED ? 'Not delivered' : 'Logged only') ?></td>
            <td class="<?= UI_TD ?> text-gray-500"><?= htmlspecialchars(date('M j, g:i A', strtotime($m['email_created_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<div id="resModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4 overflow-y-auto">
  <form method="POST" class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <h3 class="text-lg font-bold text-gray-900 mb-1">Interview Result</h3>
    <p id="resName" class="text-sm text-gray-500 mb-4"></p>
    <input type="hidden" name="action" value="record_result"><input type="hidden" name="tab" value="<?= $tab ?>">
    <input type="hidden" name="enrollment_id" id="resId">
    <div class="space-y-4 mb-5">
      <p class="text-sm text-gray-600">Intended course: <span id="resCourse" class="font-medium text-gray-900"></span></p>
      <div>
        <label class="<?= UI_LABEL ?>">Assigned cluster</label>
        <select name="cluster" id="resCluster" required class="<?= $inputCls ?>">
          <option value="">Select a cluster</option>
          <?php foreach ($clusters as $c): ?><option><?= htmlspecialchars($c) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="<?= UI_LABEL ?>">Interview notes <span class="text-gray-400">(optional)</span></label>
        <textarea name="notes" id="resNotes" rows="3" maxlength="1000" class="<?= $inputCls ?>"></textarea>
      </div>
    </div>
    <div class="flex justify-end gap-2">
      <button type="button" onclick="closeResult()" class="<?= UI_BTN_NEUTRAL ?>">Cancel</button>
      <button class="<?= UI_BTN_PRIMARY ?>">Save result</button>
    </div>
  </form>
</div>
<script>
  function openResult(r) {
    document.getElementById('resId').value = r.id;
    document.getElementById('resName').textContent = r.name;
    document.getElementById('resCourse').textContent = r.course || '—';
    document.getElementById('resCluster').value = r.cluster || '';
    document.getElementById('resNotes').value = r.notes || '';
    var m = document.getElementById('resModal');
    m.classList.remove('hidden'); m.classList.add('flex');
  }
  function closeResult() {
    var m = document.getElementById('resModal');
    m.classList.add('hidden'); m.classList.remove('flex');
  }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'SHS Interviews — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
