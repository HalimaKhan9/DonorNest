<?php
require __DIR__ . '/includes/init.php';

const PENDING_ERROR = 'You already have a pending request with this donor.';

$donorIdText = inputText(isPost() ? $_POST : $_GET, 'donor');
$group = inputBloodGroup(isPost() ? $_POST : $_GET, 'group');

$donorId = toObjectId($donorIdText);
$returnTo = $donorId === null ? 'find-donors.php'
    : 'request.php?donor=' . $donorId . ($group !== '' ? '&group=' . urlencode($group) : '');
$myUserId = requireLogin($returnTo);

if (isPost()) {
    checkCsrf();
}

$donor = $donorId !== null ? findDonorById($donorId) : null;
$problem = null;
if ($donor === null) {
    $problem = 'This donor is no longer available. Please choose another one.';
} elseif ($donor->userId == $myUserId) {
    $problem = 'This is your own profile, so you cannot send it a request.';
} elseif (!$donor->available || isResting($donor)) {
    $problem = 'This donor is not available right now. Please choose another one.';
} elseif (hasPendingRequest($myUserId, $donorId)) {
    $problem = PENDING_ERROR;
} elseif (countOpenRequests($myUserId) >= MAX_OPEN_REQUESTS) {
    $problem = 'You already have ' . MAX_OPEN_REQUESTS . ' open requests. Wait for an answer or cancel one first.';
}
if ($problem !== null) {
    flash('error', $problem);
    redirect('find-donors.php');
}

$errors = [];
$hospital = $neededBy = $note = '';
$units = '1';
$urgency = 'Normal';
$lastDay = today()->modify('+' . MAX_DAYS_AHEAD . ' days')->format('Y-m-d');

if (isPost()) {
    $hospital = inputLine($_POST, 'hospital');
    $units = inputText($_POST, 'units');
    $neededBy = inputText($_POST, 'neededBy');
    $neededDate = dateFromInput($neededBy);
    $urgency = inputText($_POST, 'urgency');
    $note = inputText($_POST, 'note');

    if ($group === '') {
        $errors['group'] = "Choose the patient's blood group.";
    } elseif (!canDonateTo($donor->bloodGroup, $group)) {
        $errors['group'] = $donor->bloodGroup . ' red cells are not safe for ' . $group . ' patients. Choose another donor.';
    }
    if (mb_strlen($hospital) < 3 || mb_strlen($hospital) > 100) {
        $errors['hospital'] = 'Enter the hospital name using 3 to 100 characters.';
    }
    if (!ctype_digit($units) || (int) $units < 1 || (int) $units > MAX_UNITS) {
        $errors['units'] = 'Enter a number from 1 to ' . MAX_UNITS . '.';
    }
    if ($neededDate === null || $neededBy < date('Y-m-d') || $neededBy > $lastDay) {
        $errors['neededBy'] = 'Choose a date from today up to ' . MAX_DAYS_AHEAD . ' days ahead.';
    }
    if (mb_strlen($note) > 200) {
        $errors['note'] = 'Keep the note under 200 characters.';
    }
    if (!in_array($urgency, ['Normal', 'Urgent'], true)) {
        $errors['urgency'] = 'Choose Normal or Urgent.';
        $urgency = 'Normal';
    }

    if ($errors === []) {
        $requestId = createRequest($myUserId, $donorId, $group, (int) $units, $hospital, $neededDate, $urgency, $note);
        if ($requestId !== null) {
            flash('success', 'Request sent. You will see the answer on this page.');
        } else {
            flash('error', PENDING_ERROR);
        }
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

    <form class="form-panel" method="post" action="<?= url('request.php') ?>">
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
        <div class="field-pair">
            <div class="field">
                <label for="units">Units needed</label>
                <input id="units" name="units" type="number" value="<?= e($units) ?>" min="1" max="<?= MAX_UNITS ?>" required<?= errorAttributes($errors, 'units') ?>>
                <p class="hint">One donor gives one unit.</p>
                <?php fieldError($errors, 'units'); ?>
            </div>
            <div class="field">
                <label for="neededBy">Needed by</label>
                <input id="neededBy" name="neededBy" type="date" value="<?= e($neededBy) ?>" min="<?= date('Y-m-d') ?>" max="<?= $lastDay ?>" required<?= errorAttributes($errors, 'neededBy') ?>>
                <p class="hint">The request closes after this day.</p>
                <?php fieldError($errors, 'neededBy'); ?>
            </div>
        </div>
        <fieldset class="field">
            <legend>How urgent is it?</legend>
            <div class="choices">
                <label class="choice"><input type="radio" name="urgency" value="Normal"<?= $urgency === 'Normal' ? ' checked' : '' ?>><span>Normal</span></label>
                <label class="choice choice-urgent"><input type="radio" name="urgency" value="Urgent"<?= $urgency === 'Urgent' ? ' checked' : '' ?>><span>Urgent</span></label>
            </div>
            <?php fieldError($errors, 'urgency'); ?>
        </fieldset>
        <div class="field">
            <label for="note">Note for the donor (optional)</label>
            <textarea id="note" name="note" rows="3" maxlength="200"<?= errorAttributes($errors, 'note') ?>><?= e($note) ?></textarea>
            <?php fieldError($errors, 'note'); ?>
        </div>
        <button class="button button-large button-wide">Send request</button>
        <p class="hint">You will see the donor's phone number if they accept.</p>
    </form>
    <p class="notice"><?= HOSPITAL_NOTICE ?></p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
