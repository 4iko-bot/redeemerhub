<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];
$gradeLevels = ['Kinder 1','Kinder 2','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5','Grade 6','Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12'];
$shsGrades = ['Grade 11','Grade 12'];
$inputClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';
$disabledInputClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';
$selectClass = 'w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary appearance-none pr-10';
$labelClass = 'block text-sm font-medium text-gray-700 mb-1.5';
$sectionHeaderClass = 'text-xl font-bold text-gray-900 mb-6';

function calculateAge($birthDateStr) {
  if (!$birthDateStr) return null;
  $birthDate = new DateTime($birthDateStr);
  $today = new DateTime('today');
  $age = $today->diff($birthDate)->y;
  return $age >= 0 ? $age : null;
}

// ===== LOAD ANY EXISTING RECORD FOR THIS STUDENT =====
$existingStmt = $pdo->prepare('SELECT * FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
$existingStmt->execute([$loggedInUserId]);
$existingRecord = $existingStmt->fetch();

// ===== FIELD DEFAULTS: existing record first, then session name as fallback =====
$formData = [
  'lrn'                   => $existingRecord['enrec_lrn'] ?? '',
  'lastName'              => $existingRecord['enrec_last_name'] ?? $loggedInUserLastName,
  'firstName'             => $existingRecord['enrec_first_name'] ?? $loggedInUserName,
  'middleName'            => $existingRecord['enrec_middle_name'] ?? '',
  'extensionName'         => $existingRecord['enrec_extension_name'] ?? '',
  'birthDate'             => $existingRecord['enrec_birth_date'] ?? '',
  'sex'                   => $existingRecord['enrec_sex'] ?? '',
  'religion'              => $existingRecord['enrec_religion'] ?? '',
  'address'               => $existingRecord['enrec_address'] ?? '',
  'gradeLevel'            => $existingRecord['enrec_grade_level'] ?? '',
  'strand'                => $existingRecord['enrec_strand'] ?? '',
  'lastSchool'            => $existingRecord['enrec_last_school_attended'] ?? '',
  'schoolAddress'         => $existingRecord['enrec_school_address'] ?? '',
  'generalAverage'        => $existingRecord['enrec_general_average'] ?? '',
  'reasonsForLeaving'     => $existingRecord['enrec_reasons_for_leaving'] ?? '',
  'fatherName'            => $existingRecord['enrec_father_name'] ?? '',
  'fatherOccupation'      => $existingRecord['enrec_father_occupation'] ?? '',
  'fatherContact'         => $existingRecord['enrec_father_contact'] ?? '',
  'motherName'            => $existingRecord['enrec_mother_name'] ?? '',
  'motherOccupation'      => $existingRecord['enrec_mother_occupation'] ?? '',
  'motherContact'         => $existingRecord['enrec_mother_contact'] ?? '',
  'guardianName'          => $existingRecord['enrec_guardian_name'] ?? '',
  'guardianContact'       => $existingRecord['enrec_guardian_contact'] ?? '',
  'guardianRelationship'  => $existingRecord['enrec_guardian_relationship'] ?? '',
];

$errors = [];
$saved = false;

// ===== HANDLE FORM SUBMISSION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Overlay whatever was actually submitted (covers both the grade-level
    // auto-submit and a real Save Record click) so nothing typed gets lost.
    foreach ($formData as $key => $_) {
        if (isset($_POST[$key])) {
            $formData[$key] = trim($_POST[$key]);
        }
    }

    // Only actually save to the database if the real "Save Record" button
    // was clicked — the grade-level dropdown's onchange also submits the
    // form (to refresh the Strand field), but that submit has no
    // 'save_record' key since it's triggered via JS, not a button click.
    if (isset($_POST['save_record'])) {
        if ($formData['lrn'] === '') $errors[] = 'LRN is required.';
        if ($formData['lastName'] === '') $errors[] = 'Last Name is required.';
        if ($formData['firstName'] === '') $errors[] = 'First Name is required.';
        if ($formData['birthDate'] === '') $errors[] = 'Birth Date is required.';
        if (!in_array($formData['sex'], ['male', 'female'], true)) $errors[] = 'Sex is required.';
        if ($formData['religion'] === '') $errors[] = 'Religion is required.';
        if ($formData['address'] === '') $errors[] = 'Address is required.';
        if ($formData['gradeLevel'] === '') $errors[] = 'Incoming Grade Level is required.';
        if (in_array($formData['gradeLevel'], $shsGrades, true) && $formData['strand'] === '') {
            $errors[] = 'Strand is required for Grade 11/12.';
        }
        if ($formData['lastSchool'] === '') $errors[] = 'Last School Attended is required.';
        if ($formData['schoolAddress'] === '') $errors[] = 'Address of School is required.';
        if ($formData['generalAverage'] === '') $errors[] = 'General Average is required.';

        if (empty($errors)) {
            $params = [
                $formData['lrn'],
                $formData['lastName'],
                $formData['firstName'],
                $formData['middleName'] !== '' ? $formData['middleName'] : null,
                $formData['extensionName'] !== '' ? $formData['extensionName'] : null,
                $formData['birthDate'],
                $formData['sex'],
                $formData['religion'],
                $formData['address'],
                $formData['gradeLevel'],
                $formData['strand'] !== '' ? $formData['strand'] : null,
                $formData['lastSchool'],
                $formData['schoolAddress'],
                $formData['generalAverage'],
                $formData['reasonsForLeaving'] !== '' ? $formData['reasonsForLeaving'] : null,
                $formData['fatherName'] !== '' ? $formData['fatherName'] : null,
                $formData['fatherOccupation'] !== '' ? $formData['fatherOccupation'] : null,
                $formData['fatherContact'] !== '' ? $formData['fatherContact'] : null,
                $formData['motherName'] !== '' ? $formData['motherName'] : null,
                $formData['motherOccupation'] !== '' ? $formData['motherOccupation'] : null,
                $formData['motherContact'] !== '' ? $formData['motherContact'] : null,
                $formData['guardianName'] !== '' ? $formData['guardianName'] : null,
                $formData['guardianContact'] !== '' ? $formData['guardianContact'] : null,
                $formData['guardianRelationship'] !== '' ? $formData['guardianRelationship'] : null,
            ];

            if ($existingRecord) {
                // UPDATE existing record
                $stmt = $pdo->prepare(
                    'UPDATE enrollment_records SET
                        enrec_lrn = ?, enrec_last_name = ?, enrec_first_name = ?,
                        enrec_middle_name = ?, enrec_extension_name = ?, enrec_birth_date = ?,
                        enrec_sex = ?, enrec_religion = ?, enrec_address = ?,
                        enrec_grade_level = ?, enrec_strand = ?, enrec_last_school_attended = ?,
                        enrec_school_address = ?, enrec_general_average = ?, enrec_reasons_for_leaving = ?,
                        enrec_father_name = ?, enrec_father_occupation = ?, enrec_father_contact = ?,
                        enrec_mother_name = ?, enrec_mother_occupation = ?, enrec_mother_contact = ?,
                        enrec_guardian_name = ?, enrec_guardian_contact = ?, enrec_guardian_relationship = ?,
                        enrec_status = "submitted"
                     WHERE enrec_user_id = ?'
                );
                $stmt->execute(array_merge($params, [$loggedInUserId]));
            } else {
                // INSERT new record
                $stmt = $pdo->prepare(
                    'INSERT INTO enrollment_records (
                        enrec_lrn, enrec_last_name, enrec_first_name,
                        enrec_middle_name, enrec_extension_name, enrec_birth_date,
                        enrec_sex, enrec_religion, enrec_address,
                        enrec_grade_level, enrec_strand, enrec_last_school_attended,
                        enrec_school_address, enrec_general_average, enrec_reasons_for_leaving,
                        enrec_father_name, enrec_father_occupation, enrec_father_contact,
                        enrec_mother_name, enrec_mother_occupation, enrec_mother_contact,
                        enrec_guardian_name, enrec_guardian_contact, enrec_guardian_relationship,
                        enrec_status, enrec_user_id
                     ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        "submitted", ?
                     )'
                );
                $stmt->execute(array_merge($params, [$loggedInUserId]));
            }

            // Redirect after save (prevents duplicate submission on refresh)
            header('Location: enrollment.php?saved=1');
            exit;
        }
    }
}

$saved = isset($_GET['saved']);

// Re-check current status AFTER any save (or on a plain page load)
$existingStmt = $pdo->prepare('SELECT enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
$existingStmt->execute([$loggedInUserId]);
$statusRow = $existingStmt->fetch();
$currentStep = ($statusRow && $statusRow['enrec_status'] === 'submitted') ? 1 : 0;

$age = calculateAge($formData['birthDate']);
$isSeniorHigh = in_array($formData['gradeLevel'], $shsGrades, true);

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">

  <?php if ($saved): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      Your registration form has been saved successfully.
    </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm space-y-1">
      <?php foreach ($errors as $error): ?>
        <p><?= htmlspecialchars($error) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="bg-white border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-4">Enrollment Steps</h2>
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
    <div class="bg-white border border-gray-200 rounded-xl p-8">
      <h2 class="<?= $sectionHeaderClass ?>">Student Information</h2>
      <div class="grid md:grid-cols-2 gap-x-8 gap-y-6">
        <div><label class="<?= $labelClass ?>">Student Number:</label><input type="text" placeholder="Assigned upon approval" disabled class="<?= $disabledInputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">LRN:<span class="text-red-500">*</span></label><input type="text" name="lrn" value="<?= htmlspecialchars($formData['lrn']) ?>" required maxlength="12" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="12-digit LRN" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">First Name:<span class="text-red-500">*</span></label><input type="text" name="firstName" value="<?= htmlspecialchars($formData['firstName']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Last Name:<span class="text-red-500">*</span></label><input type="text" name="lastName" value="<?= htmlspecialchars($formData['lastName']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Middle Name:</label><input type="text" name="middleName" value="<?= htmlspecialchars($formData['middleName']) ?>" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Extension Name:</label><input type="text" name="extensionName" value="<?= htmlspecialchars($formData['extensionName']) ?>" placeholder="e.g. Jr, Sr, III" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Birth Date:<span class="text-red-500">*</span></label><input type="date" name="birthDate" required value="<?= htmlspecialchars($formData['birthDate']) ?>" max="<?= date('Y-m-d') ?>" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Age:</label><input type="text" value="<?= $age !== null ? htmlspecialchars($age) : '' ?>" placeholder="—" disabled class="<?= $disabledInputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Sex:<span class="text-red-500">*</span></label><select required name="sex" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><option value="male" <?= $formData['sex'] === 'male' ? 'selected' : '' ?>>Male</option><option value="female" <?= $formData['sex'] === 'female' ? 'selected' : '' ?>>Female</option></select></div>
        <div><label class="<?= $labelClass ?>">Religion:<span class="text-red-500">*</span></label><input type="text" name="religion" value="<?= htmlspecialchars($formData['religion']) ?>" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address:<span class="text-red-500">*</span></label><input type="text" name="address" value="<?= htmlspecialchars($formData['address']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Incoming Grade Level:<span class="text-red-500">*</span></label><select required name="gradeLevel" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;" onchange="this.form.submit()"><option value="">Select</option><?php foreach ($gradeLevels as $grade): ?><option value="<?= htmlspecialchars($grade) ?>" <?= $formData['gradeLevel'] === $grade ? 'selected' : '' ?>><?= htmlspecialchars($grade) ?></option><?php endforeach; ?></select></div>
        <?php if ($isSeniorHigh): ?><div><label class="<?= $labelClass ?>">Strand:<span class="text-red-500">*</span></label><select required name="strand" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><option <?= $formData['strand'] === 'Academic Track' ? 'selected' : '' ?>>Academic Track</option><option <?= $formData['strand'] === 'Technical Professional Track' ? 'selected' : '' ?>>Technical Professional Track</option></select></div><?php endif; ?>
      </div>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl p-8">
      <h2 class="<?= $sectionHeaderClass ?>">Educational Background</h2>
      <div class="grid md:grid-cols-2 gap-x-8 gap-y-6">
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Last School Attended:<span class="text-red-500">*</span></label><input type="text" name="lastSchool" value="<?= htmlspecialchars($formData['lastSchool']) ?>" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address of School:<span class="text-red-500">*</span></label><input type="text" name="schoolAddress" value="<?= htmlspecialchars($formData['schoolAddress']) ?>" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">General Average:<span class="text-red-500">*</span></label><input type="number" step="0.01" name="generalAverage" value="<?= htmlspecialchars($formData['generalAverage']) ?>" required class="<?= $inputClass ?> max-w-[140px]"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Reasons for Leaving:</label><textarea name="reasonsForLeaving" placeholder="Optional..." rows="3" class="<?= $inputClass ?>"><?= htmlspecialchars($formData['reasonsForLeaving']) ?></textarea></div>
      </div>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl p-8">
      <h2 class="<?= $sectionHeaderClass ?>">Family Background</h2>
      <div class="grid md:grid-cols-2 gap-x-10 gap-y-6">
        <div>
          <h3 class="text-sm font-semibold text-gray-800 mb-3">Father's Information</h3>
          <div class="space-y-4">
            <div><label class="<?= $labelClass ?>">Father's Name:</label><input type="text" name="fatherName" value="<?= htmlspecialchars($formData['fatherName']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" name="fatherOccupation" value="<?= htmlspecialchars($formData['fatherOccupation']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="fatherContact" value="<?= htmlspecialchars($formData['fatherContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
          </div>
        </div>
        <div>
          <h3 class="text-sm font-semibold text-gray-800 mb-3">Mother's Information</h3>
          <div class="space-y-4">
            <div><label class="<?= $labelClass ?>">Mother's Name:</label><input type="text" name="motherName" value="<?= htmlspecialchars($formData['motherName']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" name="motherOccupation" value="<?= htmlspecialchars($formData['motherOccupation']) ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="motherContact" value="<?= htmlspecialchars($formData['motherContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
          </div>
        </div>
      </div>
      <div class="mt-6">
        <h3 class="text-sm font-semibold text-gray-800 mb-3">Guardian Information</h3>
        <div class="grid md:grid-cols-3 gap-x-6 gap-y-6">
          <div><label class="<?= $labelClass ?>">Guardian's Name:</label><input type="text" name="guardianName" value="<?= htmlspecialchars($formData['guardianName']) ?>" class="<?= $inputClass ?>"></div>
          <div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" name="guardianContact" value="<?= htmlspecialchars($formData['guardianContact']) ?>" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="09XXXXXXXXX" class="<?= $inputClass ?>"></div>
          <div><label class="<?= $labelClass ?>">Relationship to Student:</label><input type="text" name="guardianRelationship" value="<?= htmlspecialchars($formData['guardianRelationship']) ?>" class="<?= $inputClass ?>"></div>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap gap-3 pb-4">
      <button type="submit" name="save_record" value="1" class="bg-forest hover:bg-forest-hover text-white font-medium px-6 py-2.5 rounded-lg transition-colors">Save Record</button>
      <a href="requirements.php" class="border border-primary text-primary hover:bg-blue-50 font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">Upload Requirements</a>
    </div>
  </form>
</div>
<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Enrollment — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>