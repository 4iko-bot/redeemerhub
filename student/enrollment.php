<?php
require_once __DIR__ . '/../includes/navbar_side.php';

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

$gradeLevel = $_POST['gradeLevel'] ?? '';
$birthDate = $_POST['birthDate'] ?? '';
$age = calculateAge($birthDate);
$currentStep = 0;
$isSeniorHigh = in_array($gradeLevel, $shsGrades, true);
ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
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
        <div><label class="<?= $labelClass ?>">Student Number:</label><input type="text" placeholder="HRSK-XXXXX" disabled class="<?= $disabledInputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">LRN:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">First Name:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Last Name:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Middle Name:</label><input type="text" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Extension Name:</label><input type="text" placeholder="e.g. Jr, Sr, III" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Birth Date:<span class="text-red-500">*</span></label><input type="date" required value="<?= htmlspecialchars($birthDate) ?>" name="birthDate" max="<?= date('Y-m-d') ?>" class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Age:</label><input type="text" value="<?= $age !== null ? htmlspecialchars($age) : '' ?>" placeholder="—" disabled class="<?= $disabledInputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Sex:<span class="text-red-500">*</span></label><select required name="sex" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><option value="male">Male</option><option value="female">Female</option></select></div>
        <div><label class="<?= $labelClass ?>">Religion:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">Incoming Grade Level:<span class="text-red-500">*</span></label><select required name="gradeLevel" class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;" onchange="this.form.submit()"><option value="">Select</option><?php foreach ($gradeLevels as $grade): ?><option value="<?= htmlspecialchars($grade) ?>" <?= $gradeLevel === $grade ? 'selected' : '' ?>><?= htmlspecialchars($grade) ?></option><?php endforeach; ?></select></div>
        <?php if ($isSeniorHigh): ?><div><label class="<?= $labelClass ?>">Strand:<span class="text-red-500">*</span></label><select required class="<?= $selectClass ?>" style="background-image:url('data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236B7280' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 1rem center;background-size:16px;"><option value="">Select</option><option>Academic Track</option><option>Technical Professional Track</option></select></div><?php endif; ?>
      </div>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl p-8">
      <h2 class="<?= $sectionHeaderClass ?>">Educational Background</h2>
      <div class="grid md:grid-cols-2 gap-x-8 gap-y-6">
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Last School Attended:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Address of School:<span class="text-red-500">*</span></label><input type="text" required class="<?= $inputClass ?>"></div>
        <div><label class="<?= $labelClass ?>">General Average:<span class="text-red-500">*</span></label><input type="number" step="0.01" required class="<?= $inputClass ?> max-w-[140px]"></div>
        <div class="md:col-span-2"><label class="<?= $labelClass ?>">Reasons for Leaving:</label><textarea placeholder="Optional..." rows="3" class="<?= $inputClass ?>"></textarea></div>
      </div>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl p-8">
      <h2 class="<?= $sectionHeaderClass ?>">Family Background</h2>
      <div class="grid md:grid-cols-2 gap-x-10 gap-y-6">
        <div><h3 class="text-sm font-semibold text-gray-800 mb-3">Father's Information</h3><div class="space-y-4"><div><label class="<?= $labelClass ?>">Father's Name:</label><input type="text" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" class="<?= $inputClass ?>"></div></div></div>
        <div><h3 class="text-sm font-semibold text-gray-800 mb-3">Mother's Information</h3><div class="space-y-4"><div><label class="<?= $labelClass ?>">Mother's Name:</label><input type="text" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Occupation:</label><input type="text" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" class="<?= $inputClass ?>"></div></div></div>
      </div>
      <div class="mt-6"><h3 class="text-sm font-semibold text-gray-800 mb-3">Guardian Information</h3><div class="grid md:grid-cols-3 gap-x-6 gap-y-6"><div><label class="<?= $labelClass ?>">Guardian's Name:</label><input type="text" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Contact Number:</label><input type="tel" class="<?= $inputClass ?>"></div><div><label class="<?= $labelClass ?>">Relationship to Student:</label><input type="text" class="<?= $inputClass ?>"></div></div></div>
    </div>

    <div class="flex flex-wrap gap-3 pb-4">
      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium px-6 py-2.5 rounded-lg transition-colors">Save Record</button>
      <button type="button" class="border border-primary text-primary hover:bg-blue-50 font-medium px-6 py-2.5 rounded-lg transition-colors">Upload Requirements</button>
    </div>
  </form>
</div>
<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Enrollment — enrollero',
    'sectionLabel' => 'Student',
    'userName' => 'Juan Dela Cruz',
    'userRole' => 'Student',
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../login.php',
]);
?>