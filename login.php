<?php
require __DIR__ . '/includes/init.php';

if (currentUserId() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$email = '';

if (isPost()) {
    checkCsrf();

    $email = strtolower(inputText($_POST, 'email'));
    $password = inputPassword('password');

    if (tooManyLogins($email)) {
        $errors['login'] = 'Too many failed attempts. Please wait ' . LOGIN_WAIT_MINUTES . ' minutes and try again.';
    } else {
        $user = $email !== '' ? findUserByEmail($email) : null;

        if ($user !== null && password_verify($password, $user->passwordHash)) {
            clearFailedLogins($email);
            logInUser($user->_id, $user->name);
            flash('success', 'Welcome back, ' . $user->name . '.');
            goToReturnPage();
        }

        addFailedLogin($email);
        // Does not say which of the two was wrong
        $errors['login'] = 'The email and password do not match. Check both and try again.';
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap auth">
    <div class="auth-art" aria-hidden="true"><img src="<?= asset('images/heart-full.svg') ?>" alt="" width="270" height="332"></div>
    <div class="form-panel">
        <h1>Welcome back</h1>
        <p class="form-intro">Log in to send requests and answer the ones you receive.</p>
        <?php if (isset($errors['login'])): ?>
            <p class="form-error" role="alert"><?= e($errors['login']) ?></p>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button class="button button-large button-wide">Log in</button>
        </form>
        <p class="form-switch">New here? <a href="<?= url('register.php') ?>">Create an account</a></p>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
