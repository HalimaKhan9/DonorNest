<?php
require __DIR__ . '/includes/init.php';

if (isPost()) {
    checkCsrf();
    $_SESSION = [];
    session_regenerate_id(true);
    flash('success', 'You are logged out.');
}

redirect('index.php');
