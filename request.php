<?php
/* The form for sending a blood request to one donor. */
require __DIR__ . '/includes/init.php';

$donorIdText = inputText(isPost() ? $_POST : $_GET, 'donor');
$group = inputText(isPost() ? $_POST : $_GET, 'group');
if (!in_array($group, BLOOD_GROUPS, true)) {
    $group = '';
}

$donorId = toObjectId($donorIdText);
$returnTo = $donorId === null ? 'find-donors.php'
    : 'request.php?donor=' . $donorId . ($group !== '' ? '&group=' . urlencode($group) : '');
$myUserId = requireLogin($returnTo);

if (isPost()) {
    checkCsrf();
}

// Check that this donor can really be asked
$donor = $donorId !== null ? findDonorById($donorId) : null;
$problem = null;
if ($donor === null) {
    $problem = 'This donor is no longer available. Please choose another one.';
} elseif ($donor->userId == $myUserId) {
    $problem = 'This is your own profile, so you cannot send it a request.';
} elseif (!$donor->available || isResting($donor)) {
    $problem = 'This donor is not available right now. Please choose another one.';
} elseif (hasPendingRequest($myUserId, $donorId)) {
    $problem = 'You already have a pending request with this donor.';
}
if ($problem !== null) {
    flash('error', $problem);
    redirect('find-donors.php');
}

$errors = [];
$hospital = '';
$urgency = 'Normal';

if (isPost()) {
    $hospital = preg_replace('/\s+/u', ' ', inputText($_POST, 'hospital'));
    $urgency = inputText($_POST, 'urgency');

    if ($group === '') {
        $errors['group'] = "Choose the patient's blood group.";
    } elseif (!canDonateTo($donor->bloodGroup, $group)) {
        $errors['group'] = $donor->bloodGroup . ' red cells are not safe for ' . $group . ' patients. Choose another donor.';
    }
    if (mb_strlen($hospital) < 3 || mb_strlen($hospital) > 100) {
        $errors['hospital'] = 'Enter the hospital name using 3 to 100 characters.';
    }
    if (!in_array($urgency, ['Normal', 'Urgent'], true)) {
        $errors['urgency'] = 'Choose Normal or Urgent.';
        $urgency = 'Normal';
    }

    if ($errors === []) {
        createRequest($myUserId, $donorId, $group, $hospital, $urgency);
        flash('success', 'Request sent. You will see the answer on this page.');
        redirect('dashboard.php#sent');
    }
}

$donorName = shortName(findUserById($donor->userId)->name ?? 'Donor');

$pageTitle = 'Request blood';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap narrow">
    <a class="back-link" href="<?= url('find-donors.php' . ($group !== '' ? '?group=' . urlencode($group) : '')) ?>">Back to donors</a>
    <h1>Request blood</h1>

    <div class="donor-summary">
        <div class="drop is-on"><?= dropSvg($donor->bloodGroup) ?></div>
        <div>
            <p class="donor-summary-name"><?= e($donorName) ?></p>
            <p><?= e($donor->area) ?>, <?= e($donor->city) ?></p>
        </div>
    </div>

    <form class="form-panel" method="post" action="<?= url('request.php') ?>" data-form>
        <?= csrfField() ?>
        <input type="hidden" name="donor" value="<?= e((string) $donorId) ?>">
        <fieldset class="field"<?= errorAttributes($errors, 'group') ?>>
            <legend>Patient's blood group</legend>
            <?php bloodGroupPicker('group', $group, true); ?>
            <?php fieldError($errors, 'group'); ?>
        </fieldset>
        <div class="field">
            <label for="hospital">Hospital</label>
            <input id="hospital" name="hospital" value="<?= e($hospital) ?>" maxlength="100" required<?= errorAttributes($errors, 'hospital') ?>>
            <?php fieldError($errors, 'hospital'); ?>
        </div>
        <fieldset class="field">
            <legend>How urgent is it?</legend>
            <div class="choices">
                <label class="choice"><input type="radio" name="urgency" value="Normal"<?= $urgency === 'Normal' ? ' checked' : '' ?>><span>Normal</span></label>
                <label class="choice choice-urgent"><input type="radio" name="urgency" value="Urgent"<?= $urgency === 'Urgent' ? ' checked' : '' ?>><span>Urgent</span></label>
            </div>
            <?php fieldError($errors, 'urgency'); ?>
        </fieldset>
        <button class="button button-large button-wide">Send request</button>
        <p class="hint">You will see the donor's phone number if they accept.</p>
    </form>
    <p class="notice"><?= HOSPITAL_NOTICE ?></p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
