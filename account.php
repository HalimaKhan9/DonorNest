<?php
require __DIR__ . '/includes/init.php';

$myUserId = requireLogin('account.php');
$user = findAccount($myUserId);

$errors = [];
$name = $user->name;
$phone = $user->phone;

if (isPost()) {
    checkCsrf();
    $action = inputText($_POST, 'action');

    if ($action === 'details') {
        $name = inputLine($_POST, 'name');
        $phone = inputText($_POST, 'phone');
        $formattedPhone = formatPhone($phone);

        $errors['name'] = nameError($name);
        $errors['phone'] = $formattedPhone === null ? PHONE_ERROR : null;
        $errors = array_filter($errors);

        if ($errors === []) {
            updateUser($myUserId, $name, $formattedPhone);
            $_SESSION['name'] = $name;
            flash('success', 'Your details are saved.');
            redirect('account.php');
        }
    } elseif ($action === 'password') {
        $newPassword = inputPassword('newPassword');

        if (tooManyAttempts('password', (string) $myUserId, MAX_PASSWORD_ATTEMPTS)) {
            $errors['currentPassword'] = WAIT_ERROR;
        } elseif (!passwordMatches(inputPassword('currentPassword'), $user)) {
            $errors['currentPassword'] = 'This is not your current password.';
        } else {
            clearAttempts('password', (string) $myUserId);
        }
        $errors['newPassword'] = passwordError($newPassword);
        $errors = array_filter($errors);

        if ($errors === []) {
            $sessionVersion = updatePassword($myUserId, hashPassword($newPassword));
            logInUser($myUserId, $user->name, $sessionVersion);
            flash('success', 'Your password is changed. Other devices are logged out.');
            redirect('account.php');
        }
    }
}

$pageTitle = 'Account settings';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap narrow">
    <a class="back-link" href="<?= url('dashboard.php') ?>">Back to dashboard</a>
    <h1>Account settings</h1>
    <p class="form-intro">You log in with <?= e($user->email) ?>.</p>

    <form class="form-panel" method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="details">
        <h2 class="form-title">Your details</h2>
        <div class="field">
            <label for="name">Full name</label>
            <input id="name" name="name" value="<?= e($name) ?>" autocomplete="name" maxlength="60" required<?= errorAttributes($errors, 'name') ?>>
            <?php fieldError($errors, 'name'); ?>
        </div>
        <div class="field">
            <label for="phone">Mobile number</label>
            <input id="phone" name="phone" type="tel" value="<?= e($phone) ?>" autocomplete="tel-national" maxlength="16" required<?= errorAttributes($errors, 'phone') ?>>
            <p class="hint">Only shown to someone whose request you accept.</p>
            <?php fieldError($errors, 'phone'); ?>
        </div>
        <button class="button">Save details</button>
    </form>

    <form class="form-panel" method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="password">
        <h2 class="form-title">Change password</h2>
        <div class="field">
            <label for="currentPassword">Current password</label>
            <input id="currentPassword" name="currentPassword" type="password" autocomplete="current-password" required<?= errorAttributes($errors, 'currentPassword') ?>>
            <?php fieldError($errors, 'currentPassword'); ?>
        </div>
        <div class="field">
            <label for="newPassword">New password</label>
            <input id="newPassword" name="newPassword" type="password" autocomplete="new-password" minlength="8" maxlength="72" required<?= errorAttributes($errors, 'newPassword') ?>>
            <p class="hint">At least 8 characters.</p>
            <?php fieldError($errors, 'newPassword'); ?>
        </div>
        <button class="button">Change password</button>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
