<?php
require __DIR__ . '/includes/init.php';

if (currentUserId() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$name = $email = $phone = '';

if (isPost()) {
    checkCsrf();

    $name = inputLine($_POST, 'name');
    $email = strtolower(inputText($_POST, 'email'));
    $phone = inputText($_POST, 'phone');
    $formattedPhone = formatPhone($phone);
    $password = inputPassword('password');

    $errors['name'] = nameError($name);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $errors['email'] = 'Enter an email address like name@example.com.';
    }
    $errors['phone'] = $formattedPhone === null ? PHONE_ERROR : null;
    $errors['password'] = passwordError($password);
    $errors = array_filter($errors);

    if ($errors === [] && tooManyAttempts('register', visitorNetwork(), MAX_ACCOUNTS_PER_NETWORK)) {
        $errors['form'] = WAIT_ERROR;
    }

    if ($errors === []) {
        $userId = createUser($name, $email, hashPassword($password), $formattedPhone);

        if ($userId !== null) {
            logInUser($userId, $name);
            flash('success', 'Welcome to DonorNest, ' . $name . '.');
            goToReturnPage();
        }
        $errors['email'] = 'This email already has an account. Log in instead.';
    }
}

$pageTitle = 'Register';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap auth">
    <div class="auth-art" aria-hidden="true"><img src="<?= asset('images/heart-full.svg') ?>" alt="" width="270" height="332"></div>
    <div class="form-panel">
        <h1>Create your account</h1>
        <p class="form-intro">Use one account to ask for blood and to donate it.</p>
        <?php if (isset($errors['form'])): ?>
            <p class="form-error" role="alert"><?= e($errors['form']) ?></p>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <div class="field">
                <label for="name">Full name</label>
                <input id="name" name="name" value="<?= e($name) ?>" autocomplete="name" maxlength="60" required<?= errorAttributes($errors, 'name') ?>>
                <?php fieldError($errors, 'name'); ?>
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" maxlength="120" required<?= errorAttributes($errors, 'email') ?>>
                <?php fieldError($errors, 'email'); ?>
            </div>
            <div class="field">
                <label for="phone">Mobile number</label>
                <input id="phone" name="phone" type="tel" value="<?= e($phone) ?>" autocomplete="tel-national" placeholder="0300-0000000" maxlength="16" required<?= errorAttributes($errors, 'phone') ?>>
                <p class="hint">Only shown to someone whose request you accept.</p>
                <?php fieldError($errors, 'phone'); ?>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required<?= errorAttributes($errors, 'password') ?>>
                <p class="hint">At least 8 characters.</p>
                <?php fieldError($errors, 'password'); ?>
            </div>
            <button class="button button-large button-wide">Create account</button>
        </form>
        <p class="form-switch">Already registered? <a href="<?= url('login.php') ?>">Log in</a></p>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
