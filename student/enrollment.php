<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/enroll_tracker.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/review_reasons.php';
require_once __DIR__ . '/../includes/child_cards.php';

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];
require_once __DIR__ . '/../includes/curriculum.php';
$gradeLevels = get_grade_level_names();
$shsGrades = get_strand_grade_names();   // Grade 11/12: cluster is assigned after the career interview
$inputClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';
$disabledInputClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';
$selectClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary appearance-none pr-10';
$labelClass = 'block text-sm font-medium text-gray-700 mb-1.5';
$sectionHeaderClass = 'text-lg font-bold text-gray-900 mb-5';

function calculateAge($birthDateStr) {
  if (!$birthDateStr) return null;
  $birthDate = new DateTime($birthDateStr);
  $today = new DateTime('today');
  $age = $today->diff($birthDate)->y;
  return $age >= 0 ? $age : null;
}

// Saves or clears one guardian row (father/mother/guardian) for a student.
function upsertGuardian(PDO $pdo, int $studentId, string $relationship, ?string $name, ?string $occupation, ?string $contact): void {
    $existing = $pdo->prepare('SELECT guardian_id FROM guardians WHERE guardian_student_id = ? AND guardian_relationship = ?');
    $existing->execute([$studentId, $relationship]);
    $row = $existing->fetch();

    if ($name === null && $occupation === null && $contact === null) {
        if ($row) {
            $pdo->prepare('DELETE FROM guardians WHERE guardian_id = ?')->execute([$row['guardian_id']]);
        }
        return;
    }

    if ($row) {
        $pdo->prepare('UPDATE guardians SET guardian_name = ?, guardian_occupation = ?, guardian_contact = ? WHERE guardian_id = ?')
            ->execute([$name, $occupation, $contact, $row['guardian_id']]);
    } else {
        $pdo->prepare('INSERT INTO guardians (guardian_student_id, guardian_relationship, guardian_name, guardian_occupation, guardian_contact) VALUES (?, ?, ?, ?, ?)')
            ->execute([$studentId, $relationship, $name, $occupation, $contact]);
    }
}

$currentSy = get_current_school_year($pdo);

// "Switch" button in the Your Children panel at the bottom of this page.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_to'])) {
    set_active_student($pdo, $loggedInUserId, (int) $_POST['switch_to']);
    header('Location: enrollment.php');
    exit;
}

//WHICH CHILD ARE WE WORKING ON? =====
$newChildMode = isset($_GET['new']);
$studentId = null;
$student = null;
$enrollment = null;
$guardianRows = ['father' => null, 'mother' => null, 'guardian' => null];

$isStudentRole = strtolower($loggedInUserRole) === 'student';

// A student account only ever represents the one person signed in — it
// should never see the "pick a child" screen. If it has no student record
// yet, drop it straight into a blank form for itself (as if ?new=1 was
// passed) instead of redirecting through select_student.php.
if (!$newChildMode && empty(get_linked_students($pdo, $loggedInUserId))) {
    $newChildMode = true; // no child yet (student OR parent): show the blank form right away
}

// A student account can only ever register itself once — if it already has
// a linked record, "new child" mode doesn't apply; just go edit that record.
if ($newChildMode && $isStudentRole && !empty(get_linked_students($pdo, $loggedInUserId))) {
    $newChildMode = false;
}

if (!$newChildMode) {
    $studentId = require_active_student($pdo, $loggedInUserId, $loggedInUserRole);

    $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        clear_active_student();
        header('Location: ' . no_active_student_url($pdo, $loggedInUserId));
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
    $stmt->execute([$studentId, $currentSy['sy_id']]);
    $enrollment = $stmt->fetch();

    $gStmt = $pdo->prepare('SELECT * FROM guardians WHERE guardian_student_id = ?');
    $gStmt->execute([$studentId]);
    foreach ($gStmt->fetchAll() as $g) {
        $guardianRows[$g['guardian_relationship']] = $g;
    }
}

//FIELD DEFAULTS: existing record first =====
$formData = [
  'lrn'                   => $student['student_lrn'] ?? '',
  'lastName'              => $student['student_last_name'] ?? '',
  'firstName'             => $student['student_first_name'] ?? '',
  'middleName'            => $student['student_middle_name'] ?? '',
  'extensionName'         => $student['student_extension_name'] ?? '',
  'birthDate'             => $student['student_birth_date'] ?? '',
  'sex'                   => $student['student_sex'] ?? '',
  'religion'              => $student['student_religion'] ?? '',
  'address'               => $student['student_address'] ?? '',
  'gradeLevel'            => $enrollment['enrollment_grade_level'] ?? '',
  'intendedCourse'        => $enrollment['enrollment_intended_course'] ?? '',
  'lastSchool'            => $enrollment['enrollment_last_school_attended'] ?? '',
  'schoolAddress'         => $enrollment['enrollment_school_address'] ?? '',
  'generalAverage'        => $enrollment['enrollment_general_average'] ?? '',
  'reasonsForLeaving'     => $enrollment['enrollment_reasons_for_leaving'] ?? '',
  'fatherName'            => $guardianRows['father']['guardian_name'] ?? '',
  'fatherOccupation'      => $guardianRows['father']['guardian_occupation'] ?? '',
  'fatherContact'         => $guardianRows['father']['guardian_contact'] ?? '',
  'motherName'            => $guardianRows['mother']['guardian_name'] ?? '',
  'motherOccupation'      => $guardianRows['mother']['guardian_occupation'] ?? '',
  'motherContact'         => $guardianRows['mother']['guardian_contact'] ?? '',
  'guardianName'          => $guardianRows['guardian']['guardian_name'] ?? '',
  'guardianContact'       => $guardianRows['guardian']['guardian_contact'] ?? '',
  'guardianRelationship'  => '',
];

$errors = [];
$saved = false;

$enrollmentOpen = is_enrollment_open($currentSy);
$blocksNewApplication = !$enrollmentOpen && (!$enrollment || $enrollment['enrollment_status'] === 'draft');

//HANDLE FORM SUBMISSION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formData as $key => $_) {
        if (isset($_POST[$key])) {
            $formData[$key] = trim($_POST[$key]);
        }
    }

    if (isset($_POST['save_record'])) {
        // Closed period: stop NEW applications (no record yet, or still a draft).
        // Already-submitted applications can keep being corrected and processed.
        if (!$enrollmentOpen && (!$enrollment || $enrollment['enrollment_status'] === 'draft')) {
            $errors[] = enrollment_closed_message($currentSy) . ' New applications are not being accepted.';
        }
        $isShsSave = in_array($formData['gradeLevel'], $shsGrades, true);
        if (!$isShsSave) $formData['intendedCourse'] = '';
        if ($formData['lrn'] === '') $errors[] = 'LRN is required.';
        elseif (!preg_match('/^\d{12}$/', $formData['lrn'])) $errors[] = 'LRN must be exactly 12 digits.';
        if ($formData['lastName'] === '') $errors[] = 'Last Name is required.';
        if ($formData['firstName'] === '') $errors[] = 'First Name is required.';
        if ($formData['birthDate'] === '') $errors[] = 'Birth Date is required.';
        if (!in_array($formData['sex'], ['male', 'female'], true)) $errors[] = 'Sex is required.';
        if ($formData['religion'] === '') $errors[] = 'Religion is required.';
        if ($formData['address'] === '') $errors[] = 'Address is required.';
        if ($formData['gradeLevel'] === '') $errors[] = 'Incoming Grade Level is required.';
        if ($isShsSave && $formData['intendedCourse'] === '') {
            $errors[] = 'Intended college course or career is required for Grade 11/12.';
        }
        if (mb_strlen($formData['intendedCourse']) > 150) $errors[] = 'Intended course is too long (150 characters max).';
        if ($formData['gradeLevel'] !== '' && !in_array($formData['gradeLevel'], $gradeLevels, true)) $errors[] = 'Please pick a valid grade level.';
        if ($formData['lastSchool'] === '') $errors[] = 'Last School Attended is required.';
        if ($formData['schoolAddress'] === '') $errors[] = 'Address of School is required.';
        if ($formData['generalAverage'] === '') $errors[] = 'General Average is required.';
        if ($formData['fatherName'] === '' && $formData['motherName'] === '' && $formData['guardianName'] === '') {
            $errors[] = 'Please provide at least one parent or guardian (father, mother, or guardian name).';
        }
        if ($formData['fatherName'] !== '' && $formData['fatherOccupation'] === '') $errors[] = "Father's occupation is required.";
        if ($formData['motherName'] !== '' && $formData['motherOccupation'] === '') $errors[] = "Mother's occupation is required.";

        if (empty($errors)) {
            // No duplicates: the LRN may not belong to ANY other student (this child's own record is fine).
            $dupe = $pdo->prepare('SELECT student_id FROM students WHERE student_lrn = ? AND student_id <> ? LIMIT 1');
            $dupe->execute([$formData['lrn'], (int) $studentId]);
            if ($dupe->fetch()) {
                $errors[] = 'That LRN is already registered to another student in the system.';
            }
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                if ($newChildMode) {
                    $ins = $pdo->prepare(
                        'INSERT INTO students (student_lrn, student_last_name, student_first_name, student_middle_name, student_extension_name, student_birth_date, student_sex, student_religion, student_address)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $formData['lrn'], $formData['lastName'], $formData['firstName'],
                        $formData['middleName'] !== '' ? $formData['middleName'] : null,
                        $formData['extensionName'] !== '' ? $formData['extensionName'] : null,
                        $formData['birthDate'], $formData['sex'], $formData['religion'], $formData['address'],
                    ]);
                    $studentId = (int) $pdo->lastInsertId();
                    $relationship = $loggedInUserRole === 'student' ? 'self' : 'guardian';
                    link_student_to_user($pdo, $loggedInUserId, $studentId, $relationship);
                } else {
                    $upd = $pdo->prepare(
                        'UPDATE students SET student_lrn = ?, student_last_name = ?, student_first_name = ?, student_middle_name = ?, student_extension_name = ?, student_birth_date = ?, student_sex = ?, student_religion = ?, student_address = ? WHERE student_id = ?'
                    );
                    $upd->execute([
                        $formData['lrn'], $formData['lastName'], $formData['firstName'],
                        $formData['middleName'] !== '' ? $formData['middleName'] : null,
                        $formData['extensionName'] !== '' ? $formData['extensionName'] : null,
                        $formData['birthDate'], $formData['sex'], $formData['religion'], $formData['address'],
                        $studentId,
                    ]);
                }

                // Grade 11/12: the cluster is NOT picked here. It is assigned by the school after the career interview.
                // Other grades: no cluster, no interview.
                $keepStrand = $isShsSave ? ($enrollment['enrollment_strand'] ?? null) : null;
                $oldIv = $enrollment['enrollment_interview_status'] ?? 'not_required';
                $newIv = $isShsSave ? ($oldIv === 'not_required' ? 'pending' : $oldIv) : 'not_required';
                $newWin = $newIv === 'scheduled' || $newIv === 'completed' ? ($enrollment['enrollment_interview_window_id'] ?? null) : null;
                $intended = $formData['intendedCourse'] !== '' ? $formData['intendedCourse'] : null;

                if ($enrollment) {
                    $updE = $pdo->prepare(
                        'UPDATE enrollments SET enrollment_grade_level = ?, enrollment_strand = ?, enrollment_intended_course = ?, enrollment_interview_status = ?, enrollment_interview_window_id = ?, enrollment_last_school_attended = ?, enrollment_school_address = ?, enrollment_general_average = ?, enrollment_reasons_for_leaving = ?, enrollment_status = "submitted", enrollment_review_reason = NULL, enrollment_review_note = NULL WHERE enrollment_id = ?'
                    );
                    $updE->execute([
                        $formData['gradeLevel'], $keepStrand, $intended, $newIv, $newWin,
                        $formData['lastSchool'], $formData['schoolAddress'], $formData['generalAverage'],
                        $formData['reasonsForLeaving'] !== '' ? $formData['reasonsForLeaving'] : null,
                        $enrollment['enrollment_id'],
                    ]);
                } else {
                    $insE = $pdo->prepare(
                        'INSERT INTO enrollments (enrollment_student_id, enrollment_sy_id, enrollment_grade_level, enrollment_intended_course, enrollment_interview_status, enrollment_last_school_attended, enrollment_school_address, enrollment_general_average, enrollment_reasons_for_leaving, enrollment_status, enrollment_submitted_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "draft", ?)'
                    );
                    $insE->execute([
                        $studentId, $currentSy['sy_id'], $formData['gradeLevel'], $intended, $newIv,
                        $formData['lastSchool'], $formData['schoolAddress'], $formData['generalAverage'],
                        $formData['reasonsForLeaving'] !== '' ? $formData['reasonsForLeaving'] : null,
                        $loggedInUserId,
                    ]);
                }

                upsertGuardian($pdo, $studentId, 'father', $formData['fatherName'] ?: null, $formData['fatherOccupation'] ?: null, $formData['fatherContact'] ?: null);
                upsertGuardian($pdo, $studentId, 'mother', $formData['motherName'] ?: null, $formData['motherOccupation'] ?: null, $formData['motherContact'] ?: null);
                upsertGuardian($pdo, $studentId, 'guardian', $formData['guardianName'] ?: null, null, $formData['guardianContact'] ?: null);

                $pdo->commit();
                $_SESSION['active_student_id'] = $studentId;
            } catch (PDOException $e) {
                $pdo->rollBack();
                if (($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'That LRN is already registered to another student in the system.';
                } else {
                    error_log('enrollment.php save failed: ' . $e->getMessage());
                    $errors[] = 'Your record could not be saved. If this keeps happening, please contact the school. (Details were logged.)';
                }
            }

            if (empty($errors)) {
                header('Location: enrollment.php?saved=1');
                exit;
            }
        }
    }
}

$saved = isset($_GET['saved']);
$currentStep = ($studentId && !$newChildMode) ? get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']) : 0;

$age = calculateAge($formData['birthDate']);
$isSeniorHigh = in_array($formData['gradeLevel'], $shsGrades, true);
$activeChildName = $student ? ($student['student_first_name'] . ' ' . $student['student_last_name']) : ($newChildMode ? 'New Child' : null);

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Enrollment', 'Complete the registration form for S.Y. ' . htmlspecialchars($currentSy['sy_label']) . '.') ?>

  <?php if ($enrollment && $enrollment['enrollment_status'] === 'rejected'): ?>
    <?php $rejText = review_text($enrollment['enrollment_review_reason'] ?? null, $enrollment['enrollment_review_note'] ?? null, ADMISSIONS_REJECT_REASONS); ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm">
      <p class="font-semibold">Your application was returned by the Admissions Office.</p>
      <?php if ($rejText !== ''): ?><p class="mt-1">Reason: <?= htmlspecialchars($rejText) ?></p><?php endif; ?>
      <p class="mt-1">Please correct the form or documents and submit again.</p>
    </div>
  <?php endif; ?>

  <?php if ($blocksNewApplication): ?>
    <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm">
      <?= htmlspecialchars(enrollment_closed_message($currentSy)) ?> You can't submit a new application right now.
    </div>
  <?php endif; ?>

  <?php if ($newChildMode && $isStudentRole): ?>
    <div class="bg-status-blue-bg text-status-blue-text rounded-xl px-4 py-3 mb-6 text-sm">
      Let's get you registered — fill out the form below to start your enrollment.
    </div>
  <?php elseif ($newChildMode): ?>
    <div class="bg-status-blue-bg text-status-blue-text rounded-xl px-4 py-3 mb-6 text-sm">
      <?php if (!empty(get_linked_students($pdo, $loggedInUserId))): ?>
        You're registering a <span class="font-semibold">new child</span>. <a href="enrollment.php" class="underline">Back to your children</a>
      <?php else: ?>
        Welcome! Fill out your child's registration form below to start the enrollment.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($saved): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm">
      <span class="font-semibold">Registration form saved.</span> It stays a draft until you upload the required documents and press <span class="font-semibold">Submit Application</span> on the
      <a href="requirements.php" class="underline font-semibold">Requirements</a> page.
    </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <?= ui_alert_list('error', $errors) ?>
  <?php endif; ?>

  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Enrollment Steps</h2>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
      <?php foreach ($steps as $index => $step): ?>
        <?php $isComplete = $index < $currentStep; $isCurrent = $index === $currentStep; ?>
        <div class="flex items-center gap-2">
          <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 <?= $isComplete ? 'bg-forest text-white' : ($isCurrent ? 'bg-primary text-white' : 'bg-gray-200 text-gray-500') ?>">
            <?= $isComplete ? '✓' : ($index + 1) ?>
          </div>
          <div>
            <p class="text-sm font-medium <?= $isComplete || $isCurrent ? 'text-gray-900' : 'text-gray-400' ?>"><?= htmlspecialchars($step['label']) ?></p>
            <?php if ($isComplete): ?><p class="text-xs text-forest">Complete</p><?php endif; ?>
            <?php if ($isCurrent): ?><p class="text-xs text-primary">In progress</p><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <form class="space-y-6" method="post">
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <h2 class="<?= $sectionHeaderClass ?>">Student Information</h2>
      <div class="grid md:grid-cols-2 gap-x-8 gap-y-6">
        <div><label class="<?= $labelClass ?>">Student Number:</label><input type="text" placeholder="Assigned upon approval" disabled class="<?= $disabledInputClass ?>" value="<?= htmlspecialchars($student['student_number'] ?? '') ?>"></div>
        <div><label class="<?= $labelClass ?>">LRN:<span class="text-red-500">*</span></label><input type="text" name="lrn" value="<?= htmlspecialchars($formData['lrn']) ?>" required maxlength="12" minlength="12" pattern="[0-9]{12}" title="12-digit LRN" inputmode="numeric" id="lrnField" data-exclude="<?= (int) $studentId ?>" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="12-digit LRN" class="<?= $inputClass ?>"><p id="lrnWarn" class="hidden text-xs text-status-red-text mt-1.5">This LRN is already registered to another student. Please check the number, or contact the school if this is your child.</p></div>
        <div><label class="<?= $labelClass ?>">First Name:<span class="text-red-500">*</span></label><input type="text" name="firstName" value="<?= htmlspecialchars($formData['firstName']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Last Name:<span class="text-red-500">*</span></label><input type="text" name="lastName" value="<?= htmlspecialchars($formData['lastName']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Middle Name:</label><input type="text" name="middleName" value="<?= htmlspecialchars($formData['middleName']) ?>" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Extension Name:</label><input type="text" name="extensionName" value="<?= htmlspecialchars($formData['extensionName']) ?>" placeholder="e.g. Jr, Sr, III" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Birth Date:<span class="text-red-500">*</span></label><input type="date" id="birthDate" name="birthDate" required value="<?= htmlspecialchars($formData['birthDate']) ?>" max="<?= date('Y-m-d') ?>" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Age:</label><input type="text" id="ageField" value="<?= $age !== null ? htmlspecialchars($age) : '' ?>" placeholder="—" disabled class="<?= $disabledInputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Sex:<span class="text-red-500">*</span></label><select required name="sex" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><option value="male" <?= $formData['sex'] === 'male' ? 'selected' : '' ?>>Male</option><option value="female" <?= $formData['sex'] === 'female' ? 'selected' : '' ?>>Female</option></select></div>
        <div><label class="<?= $labelClass ?>">Religion:<span class="text-red-500">*</span></label><input type="text" name="religion" value="<?= htmlspecialchars($formData['religion']) ?>" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address:<span class="text-red-500">*</span></label><input type="text" name="address" value="<?= htmlspecialchars($formData['address']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Incoming Grade Level:<span class="text-red-500">*</span></label><select required id="gradeLevel" name="gradeLevel" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><?php foreach ($gradeLevels as $grade): ?><option value="<?= htmlspecialchars($grade) ?>" <?= $formData['gradeLevel'] === $grade ? 'selected' : '' ?>><?= htmlspecialchars($grade) ?></option><?php endforeach; ?></select></div>
        <div id="courseWrap" class="md:col-span-2 <?= $isSeniorHigh ? '' : 'hidden' ?>">
          <label class="<?= $labelClass ?>">Intended College Course / Career:<span class="text-red-500">*</span></label>
          <input type="text" id="intendedCourse" name="intendedCourse" maxlength="150" <?= $isSeniorHigh ? 'required' : 'disabled' ?> value="<?= htmlspecialchars($formData['intendedCourse']) ?>" placeholder="e.g. BS Nursing, BS Accountancy, Education, Culinary" class="<?= $inputClass ?>">
          <p class="text-xs text-gray-500 mt-1.5">You don't pick a strand here. After your application is submitted, the school will schedule a short career interview and assign the best cluster based on this answer.</p>
        </div>
      </div>
    </div>

    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <h2 class="<?= $sectionHeaderClass ?>">Educational Background</h2>
      <div class="grid md:grid-cols-2 gap-x-8 gap-y-6">
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Last School Attended:<span class="text-red-500">*</span></label><input type="text" name="lastSchool" value="<?= htmlspecialchars($formData['lastSchool']) ?>" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address of School:<span class="text-red-500">*</span></label><input type="text" name="schoolAddress" value="<?= htmlspecialchars($formData['schoolAddress']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">General Average:<span class="text-red-500">*</span></label><input type="number" step="0.01" name="generalAverage" value="<?= htmlspecialchars($formData['generalAverage']) ?>" required class="<?= $inputClass ?> max-w-[140px]"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Reasons for Leaving:</label><textarea name="reasonsForLeaving" placeholder="Optional..." rows="3" class="<?= $inputClass ?>"><?= htmlspecialchars($formData['reasonsForLeaving']) ?></textarea></div>
      </div>
    </div>

    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <h2 class="<?= $sectionHeaderClass ?> !mb-2">Family Background</h2>
      <p class="text-sm text-gray-500 mb-6">Provide at least one parent or guardian <span class="text-red-500">*</span></p>
      <p id="guardianError" class="hidden bg-status-red-bg text-status-red-text rounded-lg px-4 py-2.5 mb-6 text-sm">Please fill in at least one of: Father's Name, Mother's Name, or Guardian's Name.</p>
      <div class="grid md:grid-cols-2 gap-x-10 gap-y-6">
        <div>
          <h3 class="text-sm font-semibold text-gray-800 mb-3">Father's Information</h3>
          <div class="space-y-4">
            <div><label class="<?= $labelClass ?>">Father's Name:</label><input type="text" name="fatherName" id="fatherName" value="<?= htmlspecialchars($formData['fatherName']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" name="fatherOccupation" id="fatherOccupation" value="<?= htmlspecialchars($formData['fatherOccupation']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="fatherContact" value="<?= htmlspecialchars($formData['fatherContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
          </div>
        </div>
        <div>
          <h3 class="text-sm font-semibold text-gray-800 mb-3">Mother's Information</h3>
          <div class="space-y-4">
            <div><label class="<?= $labelClass ?>">Mother's Name:</label><input type="text" name="motherName" id="motherName" value="<?= htmlspecialchars($formData['motherName']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" name="motherOccupation" id="motherOccupation" value="<?= htmlspecialchars($formData['motherOccupation']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="motherContact" value="<?= htmlspecialchars($formData['motherContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
          </div>
        </div>
      </div>
      <div class="mt-6">
        <h3 class="text-sm font-semibold text-gray-800 mb-3">Guardian Information</h3>
        <div class="grid md:grid-cols-3 gap-x-6 gap-y-6">
          <div><label class="<?= $labelClass ?>">Guardian's Name:</label><input type="text" name="guardianName" value="<?= htmlspecialchars($formData['guardianName']) ?>" class="<?= $inputClass ?>"></div>
          <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="guardianContact" value="<?= htmlspecialchars($formData['guardianContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap gap-3 pb-4">
      <button type="submit" name="save_record" value="1" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Save Record</button>
      <a href="requirements.php" class="border border-primary text-primary hover:bg-blue-50 font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">Upload Requirements</a>
    </div>
  </form>

  <?php if (!$isStudentRole): ?>
    <div class="mt-6"><?= render_children_panel($pdo, $loggedInUserId, $currentSy, $studentId ? (int) $studentId : null, 'enrollment.php', $newChildMode) ?></div>
  <?php endif; ?>
</div>
<script>
  (function () {
    // Occupation is required for any parent whose name is filled in.
    ['father', 'mother'].forEach(function (p) {
      var n = document.getElementById(p + 'Name'), o = document.getElementById(p + 'Occupation');
      if (!n || !o) return;
      function sync() { o.required = n.value.trim() !== ''; }
      n.addEventListener('input', sync); sync();
    });
    // Live duplicate-LRN warning.
    var lrn = document.getElementById('lrnField'), warn = document.getElementById('lrnWarn'), t;
    if (lrn) lrn.addEventListener('input', function () {
      clearTimeout(t);
      warn.classList.add('hidden'); lrn.setCustomValidity('');
      if (lrn.value.length !== 12) return;
      t = setTimeout(function () {
        fetch('check_lrn.php?lrn=' + lrn.value + '&exclude=' + lrn.dataset.exclude)
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d.exists) { warn.classList.remove('hidden'); lrn.setCustomValidity('This LRN is already registered.'); lrn.classList.add('border-status-red-text'); }
            else lrn.classList.remove('border-status-red-text');
          }).catch(function () {});
      }, 300);
    });
    // Age updates as soon as a birth date is picked.
    var birth = document.getElementById('birthDate');
    var ageField = document.getElementById('ageField');
    function updateAge() {
      if (!birth.value) { ageField.value = ''; return; }
      var b = new Date(birth.value + 'T00:00:00'), t = new Date();
      var age = t.getFullYear() - b.getFullYear();
      var m = t.getMonth() - b.getMonth();
      if (m < 0 || (m === 0 && t.getDate() < b.getDate())) age--;
      ageField.value = age >= 0 ? age : '';
    }
    birth.addEventListener('input', updateAge);
    birth.addEventListener('change', updateAge);

    // The intended course only applies to Grade 11/12; toggled in place, no page reload.
    var grade = document.getElementById('gradeLevel');
    var wrap = document.getElementById('courseWrap');
    var course = document.getElementById('intendedCourse');
    function toggleStrand() {
      var shs = <?= json_encode($shsGrades) ?>.indexOf(grade.value) !== -1;
      wrap.classList.toggle('hidden', !shs);
      course.disabled = !shs;
      course.required = shs;
      if (!shs) course.value = '';
    }
    grade.addEventListener('change', toggleStrand);

    // At least one parent/guardian name is required.
    var names = ['fatherName', 'motherName', 'guardianName'].map(function (n) { return document.querySelector('[name="' + n + '"]'); });
    var errBox = document.getElementById('guardianError');
    function hasGuardian() { return names.some(function (el) { return el.value.trim() !== ''; }); }
    names.forEach(function (el) {
      el.addEventListener('input', function () { if (hasGuardian()) errBox.classList.add('hidden'); });
    });
    document.querySelector('form').addEventListener('submit', function (e) {
      if (!hasGuardian()) {
        e.preventDefault();
        errBox.classList.remove('hidden');
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        names[0].focus();
      }
    });
  })();
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Enrollment — RedeemerHub',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'activeChildName' => $activeChildName,
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'RedeemerHub',
    'signOutHref' => '../logout.php',
]);
?>