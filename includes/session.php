<?php
// Session, login state, CSRF tokens and flash messages.

use MongoDB\BSON\ObjectId;

const SESSION_IDLE_SECONDS = 2 * 60 * 60;

function startSession(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_IDLE_SECONDS);
    session_name('donornest_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => appConfig()['base_url'] . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => isHttps(),
    ]);
    session_start();

    // PHP removes old session files only now and then, so the time is checked here too
    if (time() - ($_SESSION['lastSeen'] ?? time()) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['lastSeen'] = time();
}

function isHttps(): bool
{
    return ($_SERVER['HTTPS'] ?? 'off') !== 'off';
}

function logInUser(ObjectId $userId, string $name, int $sessionVersion = 0): void
{
    session_regenerate_id(true);
    $_SESSION['userId'] = (string) $userId;
    $_SESSION['name'] = $name;
    $_SESSION['version'] = $sessionVersion;
    unset($_SESSION['csrf']);
}

// A password change raises the version in the database, which ends every older session.
function currentUserId(): ?ObjectId
{
    static $checked = false;
    static $userId = null;

    if (!$checked) {
        $checked = true;
        $id = toObjectId($_SESSION['userId'] ?? '');
        $user = $id !== null ? findUserById($id) : null;

        if ($user !== null && ($user->sessionVersion ?? 0) === ($_SESSION['version'] ?? 0)) {
            $userId = $id;
        } else {
            unset($_SESSION['userId'], $_SESSION['name'], $_SESSION['version']);
        }
    }
    return $userId;
}

// Visitors go to the login page first and return to $returnTo afterwards.
function requireLogin(string $returnTo): ObjectId
{
    $userId = currentUserId();
    if ($userId !== null) {
        return $userId;
    }

    $_SESSION['returnTo'] = $returnTo;
    flash('info', 'Please log in to continue.');
    redirect('login.php');
}

function goToReturnPage(): never
{
    $page = $_SESSION['returnTo'] ?? 'dashboard.php';
    unset($_SESSION['returnTo']);
    redirect($page);
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . csrfToken() . '">';
}

function checkCsrf(): void
{
    if (!hash_equals(csrfToken(), inputText($_POST, 'csrf'))) {
        $page = basename($_SERVER['SCRIPT_NAME']);
        flash('error', 'That form was open for too long. Please try again.');
        redirect($page === 'logout.php' ? 'index.php' : $page);
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function takeFlashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}
