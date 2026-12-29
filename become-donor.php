<?php
require __DIR__ . '/includes/init.php';

$myUserId = requireLogin('become-donor.php');
$donor = findDonorByUser($myUserId);

if (isPost() && inputText($_POST, 'action') === 'delete') {
    checkCsrf();
    if (deleteDonor($myUserId)) {
        flash('success', 'Your donor profile is deleted.');
    } else {
        flash('error', 'There was no donor profile to delete.');
    }
    redirect('dashboard.php');
}

$errors = [];
$bloodGroup = $donor->bloodGroup ?? '';
$gender = $donor->gender ?? '';
$city = $donor->city ?? '';
$area = $donor->area ?? '';
$lastDonation = isset($donor->lastDonation) ? $donor->lastDonation->toDateTime()->format('Y-m-d') : '';

if (isPost()) {
    checkCsrf();

    $bloodGroup = inputBloodGroup($_POST, 'bloodGroup');
    $gender = inputText($_POST, 'gender');
    $city = inputText($_POST, 'city');
    $area = inputText($_POST, 'area');
    $lastDonation = inputText($_POST, 'lastDonation');
    $donationDate = $lastDonation === '' ? null : dateFromInput($lastDonation);

    if ($bloodGroup === '') {
        $errors['bloodGroup'] = 'Choose your blood group.';
    }
    if (!isset(REST_DAYS[$gender])) {
        $errors['gender'] = 'Choose your gender.';
    }
    if (!isset(PLACES[$city])) {
        $errors['city'] = 'Choose your city.';
    } elseif (!in_array($area, PLACES[$city], true)) {
        $errors['area'] = 'Choose an area in ' . $city . '.';
    }
    if ($lastDonation !== '' && ($donationDate === null || $lastDonation > date('Y-m-d') || $lastDonation < '1950-01-01')) {
        $errors['lastDonation'] = 'Choose a real date that is not in the future.';
    }
    if ($donor === null && inputText($_POST, 'adult') !== 'yes') {
        $errors['adult'] = 'You must be 18 or older to be a donor.';
    }

    if ($errors === []) {
        if ($donor === null) {
            try {
                createDonor($myUserId, $bloodGroup, $gender, $city, $area, $donationDate);
            } catch (MongoDB\Driver\Exception\BulkWriteException $error) {
                // The form was sent twice, so the profile is already there
                if (!isDuplicateKey($error)) {
                    throw $error;
                }
            }
            flash('success', 'You are now a donor. Thank you.');
        } else {
            updateDonor($myUserId, $bloodGroup, $gender, $city, $area, $donationDate);
            flash('success', 'Your donor profile is updated.');
        }
        redirect('dashboard.php');
    }
}

$pageTitle = $donor === null ? 'Become a donor' : 'Edit donor profile';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap narrow">
    <h1><?= e($pageTitle) ?></h1>
    <p class="form-intro"><?= $donor === null
        ? 'People who need blood can find you by group and area. Your phone number stays hidden until you accept a request.'
        : 'Keep this up to date so the right people find you.' ?></p>

    <form class="form-panel" method="post">
        <?= csrfField() ?>
        <fieldset class="field"<?= errorAttributes($errors, 'bloodGroup') ?>>
            <legend>Your blood group</legend>
            <?php bloodGroupPicker('bloodGroup', $bloodGroup, true); ?>
            <?php fieldError($errors, 'bloodGroup'); ?>
        </fieldset>
        <fieldset class="field"<?= errorAttributes($errors, 'gender') ?>>
            <legend>Gender</legend>
            <div class="choices">
                <?php foreach (array_keys(REST_DAYS) as $option): ?>
                    <label class="choice"><input type="radio" name="gender" value="<?= $option ?>"<?= $gender === $option ? ' checked' : '' ?> required><span><?= $option ?></span></label>
                <?php endforeach; ?>
            </div>
            <p class="hint">Not shown to anyone. Men rest <?= REST_DAYS['Male'] ?> days after a donation and women <?= REST_DAYS['Female'] ?>.</p>
            <?php fieldError($errors, 'gender'); ?>
        </fieldset>
        <div class="field-pair">
            <div class="field">
                <label for="city">City</label>
                <select id="city" name="city" data-city required<?= errorAttributes($errors, 'city') ?>><?php cityOptions($city, 'Choose a city'); ?></select>
                <?php fieldError($errors, 'city'); ?>
            </div>
            <div class="field">
                <label for="area">Area</label>
                <select id="area" name="area" data-area required<?= errorAttributes($errors, 'area') ?>><?php areaOptions($city, $area, 'Choose an area'); ?></select>
                <?php fieldError($errors, 'area'); ?>
            </div>
        </div>
        <div class="field">
            <label for="lastDonation">Last donation date (optional)</label>
            <input id="lastDonation" name="lastDonation" type="date" value="<?= e($lastDonation) ?>" min="1950-01-01" max="<?= date('Y-m-d') ?>"<?= errorAttributes($errors, 'lastDonation') ?>>
            <p class="hint">Leave it empty if you have never donated. You are listed again after you have rested.</p>
            <?php fieldError($errors, 'lastDonation'); ?>
        </div>
        <?php if ($donor === null): ?>
            <div class="field">
                <label class="check"><input type="checkbox" name="adult" value="yes" required<?= errorAttributes($errors, 'adult') ?>><span>I am 18 years old or older</span></label>
                <?php fieldError($errors, 'adult'); ?>
            </div>
        <?php endif; ?>
        <button class="button button-large button-wide"><?= $donor === null ? 'Create donor profile' : 'Save changes' ?></button>
    </form>

    <?php if ($donor !== null): ?>
        <form class="danger" method="post" data-confirm="Delete your donor profile? People will no longer find you, and old requests will say the donor is no longer available." data-confirm-label="Delete profile">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete">
            <p>Do you want to stop being a donor?</p>
            <button class="button button-quiet">Delete donor profile</button>
        </form>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
