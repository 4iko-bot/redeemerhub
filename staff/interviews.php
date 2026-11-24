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
        if (!$ids) $errors[] = 'Pick an applicant.';
        if ($win && $ids && $win['iw_capacity'] !== null && (int) $win['booked'] + count($ids) > (int) $win['iw_capacity']) {
            $left = max(0, (int) $win['iw_capacity'] - (int) $win['booked']);
            $errors[] = 'That day only has ' . $left . ' slot(s) left.';
        }

        if (!$errors) {
            $ok = 0; $mailed = 0; $noEmail = 0;
            foreach ($ids as $eid) {
                $a = load_applicant($pdo, $eid, $syId);
                if (!$a || !in_array($a['enrollment_interview_status'], ['pending', 'scheduled'], true)) continue;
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
$today = date('Y-m-d');
$upcoming = array_values(array_filter($windows, function ($w) use ($today) { return $w['iw_date'] >= $today; }));
$openWindows = array_values(array_filter($upcoming, function ($w) { return $w['iw_capacity'] === null || (int) $w['booked'] < (int) $w['iw_capacity']; }));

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
$nextDay = $upcoming[0] ?? null;

function applicant_json(array $r): string {
    return json_encode(['id' => (int) $r['enrollment_id'], 'name' => $r['student_first_name'] . ' ' . $r['student_last_name'],
        'course' => $r['enrollment_intended_course'], 'cluster' => $r['enrollment_strand'], 'notes' => $r['enrollment_interview_notes']],
        JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG);
}

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('SHS Interviews', 'Grade 11/12 applicants have a short career interview before they can pay. Open interview days, book applicants into them, then record the result to assign their cluster. S.Y. ' . htmlspecialchars($currentSy['sy_label']) . '.') ?>

  <?php foreach ($messages as $m): ?><?= ui_alert('success', htmlspecialchars($m)) ?><?php endforeach; ?>
  <?= ui_alert_list('error', $errors) ?>

  <!-- Overview -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <?php foreach ([['Needs schedule', $counts['pending'], 'text-status-amber-text'], ['Scheduled', $counts['scheduled'], 'text-primary'], ['Completed', $counts['completed'], 'text-status-green-text']] as [$l, $n, $c]): ?>
      <div class="<?= UI_CARD ?> p-5"><p class="text-xs font-semibold text-gray-500 uppercase tracking-wide"><?= $l ?></p><p class="text-2xl font-bold mt-1 <?= $c ?>"><?= (int) $n ?></p></div>
    <?php endforeach; ?>
    <div class="<?= UI_CARD ?> p-5"><p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Next interview day</p>
      <p class="text-sm font-semibold text-gray-900 mt-2"><?= $nextDay ? htmlspecialchars(date('D, M j', strtotime($nextDay['iw_date']))) : 'None set' ?></p></div>
  </div>

  <!-- Step 1: interview days -->
  <div class="<?= UI_CARD_BODY ?> mb-6">
    <div class="flex items-start justify-between gap-3 flex-wrap mb-5">
      <div>
        <h2 class="text-lg font-bold text-gray-900">1. Interview days</h2>
        <p class="text-sm text-gray-500">The days and hours applicants may come to school.</p>
      </div>
      <button type="button" onclick="toggleModal('dayModal', true)" class="<?= UI_BTN_FOREST ?>">+ Add interview day</button>
    </div>
    <?php if (!$windows): ?>
      <p class="text-sm text-gray-500 border border-dashed border-gray-300 rounded-xl p-6 text-center">No interview days yet. Add one to start booking applicants.</p>
    <?php else: ?>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($windows as $w):
            $past = $w['iw_date'] < $today;
            $full = $w['iw_capacity'] !== null && (int) $w['booked'] >= (int) $w['iw_capacity'];
            $pct = $w['iw_capacity'] ? min(100, round(100 * (int) $w['booked'] / (int) $w['iw_capacity'])) : 0;
        ?>
          <div class="rounded-xl border border-gray-200 p-4 flex gap-4 <?= $past ? 'opacity-60' : '' ?>">
            <div class="w-14 shrink-0 text-center rounded-lg bg-blue-50 text-primary py-2">
              <p class="text-[11px] font-bold uppercase"><?= htmlspecialchars(date('M', strtotime($w['iw_date']))) ?></p>
              <p class="text-xl font-bold leading-none"><?= htmlspecialchars(date('j', strtotime($w['iw_date']))) ?></p>
              <p class="text-[11px] text-gray-500 mt-1"><?= htmlspecialchars(date('D', strtotime($w['iw_date']))) ?></p>
            </div>
            <div class="min-w-0 flex-1">
              <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars(date('g:i A', strtotime($w['iw_start'])) . ' – ' . date('g:i A', strtotime($w['iw_end']))) ?></p>
              <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars($w['iw_venue']) ?></p>
              <p class="text-xs text-gray-600 mt-2"><?= (int) $w['booked'] ?> booked<?= $w['iw_capacity'] !== null ? ' of ' . (int) $w['iw_capacity'] : '' ?>
                <?= $past ? ui_badge('gray', 'Past') : ($full ? ui_badge('red', 'Full') : '') ?></p>
              <?php if ($w['iw_capacity'] !== null): ?><div class="h-1.5 bg-gray-100 rounded-full mt-1.5"><div class="h-1.5 rounded-full bg-primary" style="width: <?= $pct ?>%"></div></div><?php endif; ?>
              <?php if ((int) $w['booked'] === 0): ?>
                <form method="POST" onsubmit="return confirm('Remove this interview day?');" class="mt-2">
                  <input type="hidden" name="action" value="delete_window"><input type="hidden" name="window_id" value="<?= (int) $w['iw_id'] ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
                  <button class="text-xs text-status-red-text hover:underline">Remove</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Step 2: applicants -->
  <div class="<?= UI_CARD ?> overflow-hidden">
    <div class="p-6 pb-4">
      <h2 class="text-lg font-bold text-gray-900">2. Applicants</h2>
      <p class="text-sm text-gray-500 mb-4">Only applications already submitted by the family appear here.</p>
      <div class="flex flex-wrap gap-2">
        <?php foreach ($tabs as $k => $label): ?>
          <a href="?tab=<?= $k ?>" class="<?= $tab === $k ? UI_BTN_PRIMARY_SM : UI_BTN_NEUTRAL_SM ?>"><?= $label ?> (<?= $counts[$k] ?>)</a>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (!$rows): ?>
      <p class="text-sm text-gray-500 text-center py-10 border-t border-gray-200">
        <?= ['pending' => 'Nobody is waiting for a schedule.', 'scheduled' => 'No scheduled interviews yet.', 'completed' => 'No completed interviews yet.'][$tab] ?>
      </p>
    <?php else: ?>
    <div class="overflow-x-auto border-t border-gray-200">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
          <th class="<?= UI_TH ?>">Student</th>
          <th class="<?= UI_TH ?>">Intended course</th>
          <th class="<?= UI_TH ?>"><?= $tab === 'pending' ? 'Book into' : ($tab === 'scheduled' ? 'Interview' : 'Cluster') ?></th>
          <th class="<?= UI_TH ?> text-right">Action</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($rows as $r): ?>
          <tr class="hover:bg-gray-50 align-top">
            <td class="<?= UI_TD ?>">
              <p class="font-medium text-gray-900"><?= htmlspecialchars($r['student_last_name'] . ', ' . $r['student_first_name']) ?></p>
              <p class="text-xs text-gray-500"><?= htmlspecialchars($r['enrollment_grade_level']) ?> · <?= $r['enrollment_status'] === 'approved' ? 'Application approved' : 'Application under review' ?></p>
            </td>
            <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($r['enrollment_intended_course'] ?? '—') ?></td>
            <td class="<?= UI_TD ?>">
              <?php if ($tab === 'completed'): ?>
                <?= ui_badge('green', (string) $r['enrollment_strand']) ?>
                <?php if (!empty($r['enrollment_interview_notes'])): ?><p class="text-xs text-gray-500 mt-1 max-w-xs"><?= htmlspecialchars($r['enrollment_interview_notes']) ?></p><?php endif; ?>
              <?php else: ?>
                <form method="POST" class="flex items-center gap-2 flex-wrap">
                  <input type="hidden" name="action" value="schedule"><input type="hidden" name="tab" value="<?= $tab ?>">
                  <input type="hidden" name="enrollment_ids[]" value="<?= (int) $r['enrollment_id'] ?>">
                  <select name="window_id" required class="<?= UI_INPUT ?> max-w-[260px]">
                    <option value=""><?= $tab === 'pending' ? 'Choose a day…' : htmlspecialchars(format_interview_when($r)) . ' (change…)' ?></option>
                    <?php foreach ($openWindows as $w): ?>
                      <option value="<?= (int) $w['iw_id'] ?>"><?= htmlspecialchars(date('D, M j', strtotime($w['iw_date'])) . ' · ' . date('g:i A', strtotime($w['iw_start'])) . ' · ' . $w['iw_venue']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="<?= UI_BTN_NEUTRAL_SM ?>"><?= $tab === 'pending' ? 'Book' : 'Move' ?></button>
                </form>
                <?php if ($tab === 'scheduled'): ?><p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($r['iw_venue']) ?></p><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="<?= UI_TD ?> text-right whitespace-nowrap">
              <button type="button" class="<?= $tab === 'scheduled' ? UI_BTN_PRIMARY_SM : UI_BTN_OUTLINE_SM ?>" onclick='openResult(<?= applicant_json($r) ?>)'><?= $tab === 'scheduled' ? 'Record result' : ($tab === 'completed' ? 'Edit result' : 'Walk-in result') ?></button>
              <?php if ($tab === 'scheduled'): ?>
              <form method="POST" class="inline" onsubmit="return confirm('Remove this booking?');">
                <input type="hidden" name="action" value="unschedule"><input type="hidden" name="enrollment_id" value="<?= (int) $r['enrollment_id'] ?>">
                <button class="<?= UI_BTN_NEUTRAL_SM ?>">Unbook</button>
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

  <?php if ($emails): ?>
  <div class="<?= UI_CARD ?> mt-6 overflow-hidden">
    <div class="p-6 pb-4"><h2 class="text-lg font-bold text-gray-900">Notification log</h2>
      <p class="text-sm text-gray-500"><?= MAIL_ENABLED ? 'Emails sent to parents.' : 'Email sending is switched off for now. Messages are only logged here; parents see the schedule under Assessment in their account.' ?></p></div>
    <div class="overflow-x-auto border-t border-gray-200">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?>">To</th><th class="<?= UI_TH ?>">Subject</th><th class="<?= UI_TH ?>">Status</th><th class="<?= UI_TH ?>">When</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($emails as $m): ?>
          <tr class="hover:bg-gray-50">
            <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($m['email_to']) ?></td>
            <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($m['email_subject']) ?></td>
            <td class="<?= UI_TD ?>"><?= $m['email_sent'] ? ui_badge('green', 'Sent') : ui_badge('gray', MAIL_ENABLED ? 'Not delivered' : 'Logged only') ?></td>
            <td class="<?= UI_TD ?> text-gray-500"><?= htmlspecialchars(date('M j, g:i A', strtotime($m['email_created_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- Add interview day -->
<div id="dayModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4 overflow-y-auto">
  <form method="POST" class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <h3 class="text-lg font-bold text-gray-900 mb-4">Add interview day</h3>
    <input type="hidden" name="action" value="add_window"><input type="hidden" name="tab" value="<?= $tab ?>">
    <div class="space-y-4 mb-5">
      <div><label class="<?= UI_LABEL ?>">Date</label><input type="date" name="date" required min="<?= date('Y-m-d') ?>" class="<?= $inputCls ?>"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="<?= UI_LABEL ?>">From</label><input type="time" name="start" value="08:00" required class="<?= $inputCls ?>"></div>
        <div><label class="<?= UI_LABEL ?>">To</label><input type="time" name="end" value="11:00" required class="<?= $inputCls ?>"></div>
      </div>
      <div><label class="<?= UI_LABEL ?>">Venue</label><input type="text" name="venue" maxlength="150" required placeholder="e.g. Guidance Office" class="<?= $inputCls ?>"></div>
      <div><label class="<?= UI_LABEL ?>">Max applicants <span class="text-gray-400">(optional)</span></label><input type="number" name="capacity" min="1" class="<?= $inputCls ?>"></div>
      <div><label class="<?= UI_LABEL ?>">Note to parents <span class="text-gray-400">(optional)</span></label><input type="text" name="note" maxlength="255" placeholder="e.g. Bring a valid ID" class="<?= $inputCls ?>"></div>
    </div>
    <div class="flex justify-end gap-2">
      <button type="button" onclick="toggleModal('dayModal', false)" class="<?= UI_BTN_NEUTRAL ?>">Cancel</button>
      <button class="<?= UI_BTN_FOREST ?>">Add day</button>
    </div>
  </form>
</div>

<!-- Record result -->
<div id="resModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4 overflow-y-auto">
  <form method="POST" class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <h3 class="text-lg font-bold text-gray-900 mb-1">Interview result</h3>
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
      <button type="button" onclick="toggleModal('resModal', false)" class="<?= UI_BTN_NEUTRAL ?>">Cancel</button>
      <button class="<?= UI_BTN_PRIMARY ?>">Save result</button>
    </div>
  </form>
</div>
<script>
  function toggleModal(id, show) {
    var m = document.getElementById(id);
    m.classList.toggle('hidden', !show); m.classList.toggle('flex', show);
  }
  function openResult(r) {
    document.getElementById('resId').value = r.id;
    document.getElementById('resName').textContent = r.name;
    document.getElementById('resCourse').textContent = r.course || '—';
    document.getElementById('resCluster').value = r.cluster || '';
    document.getElementById('resNotes').value = r.notes || '';
    toggleModal('resModal', true);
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
