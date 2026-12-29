<?php
require __DIR__ . '/includes/init.php';

if (currentUserId() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$name = $email = $phone = '';

if (isPost()) {
    checkCsrf();

    $name = preg_replace('/\s+/u', ' ', inputText($_POST, 'name'));
    $email = strtolower(inputText($_POST, 'email'));
    $phone = inputText($_POST, 'phone');
    $phoneDigits = preg_replace('/[\s-]/', '', $phone);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'-]{1,59}$/u", $name)) {
        $errors['name'] = 'Enter your name using 2 to 60 letters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $errors['email'] = 'Enter an email address like name@example.com.';
    }
    if (!preg_match('/^03\d{9}$/', $phoneDigits)) {
        $errors['phone'] = 'Enter an 11-digit mobile number that starts with 03.';
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors['password'] = 'Use a password with 8 to 72 characters.';
    }
    if ($errors === [] && findUserByEmail($email) !== null) {
        $errors['email'] = 'This email already has an account. Log in instead.';
    }

    if ($errors === []) {
        $phone = substr($phoneDigits, 0, 4) . '-' . substr($phoneDigits, 4);
        try {
            $userId = createUser($name, $email, password_hash($password, PASSWORD_DEFAULT), $phone);
        } catch (MongoDB\Driver\Exception\BulkWriteException $error) {
            // 11000 means the unique index on email found a duplicate
            if ($error->getCode() !== 11000) {
                throw $error;
            }
            $errors['email'] = 'This email already has an account. Log in instead.';
        }
    }

    if ($errors === []) {
        logInUser($userId, $name);
        flash('success', 'Welcome to DonorNest, ' . $name . '.');
        goToReturnPage();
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
        <form method="post" data-form>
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
