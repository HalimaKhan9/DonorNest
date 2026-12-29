<?php
/* Top of every page. Set $pageTitle before including it. */
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$loggedIn = currentUserId() !== null;

$navLink = function (string $page, string $label) use ($currentPage): void {
    $current = $page === $currentPage ? ' aria-current="page"' : '';
    echo '<a href="' . url($page) . '"' . $current . '>' . $label . '</a>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | DonorNest</title>
    <meta name="description" content="DonorNest helps students and staff find blood donors near campus.">
    <meta name="theme-color" content="#FBF4E9">
    <link rel="icon" href="<?= asset('images/logo.svg') ?>" type="image/svg+xml">
    <link rel="preload" href="<?= url('assets/fonts/gloock.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= url('assets/fonts/hanken.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
    <script src="<?= asset('js/main.js') ?>" defer></script>
</head>
<body>
<?php floatingBackground(in_array($currentPage, ['index.php', 'about.php'], true)); ?>
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="wrap header-row">
        <a class="logo" href="<?= url('index.php') ?>">
            <img src="<?= asset('images/logo.svg') ?>" alt="" width="40" height="40">
            <span>DonorNest</span>
        </a>
        <button class="menu-button" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
        <nav class="site-nav" id="site-nav" aria-label="Main">
            <?php $navLink('find-donors.php', 'Find donors'); ?>
            <?php $navLink('become-donor.php', 'Become a donor'); ?>
            <?php $navLink('about.php', 'About'); ?>
            <span class="nav-account">
            <?php if ($loggedIn): ?>
                <?php $navLink('dashboard.php', 'Dashboard'); ?>
                <form method="post" action="<?= url('logout.php') ?>">
                    <?= csrfField() ?>
                    <button class="button button-quiet button-small">Log out</button>
                </form>
            <?php else: ?>
                <?php $navLink('login.php', 'Log in'); ?>
                <a class="button button-small" href="<?= url('register.php') ?>">Register</a>
            <?php endif; ?>
            </span>
        </nav>
    </div>
</header>

<div class="toasts" role="status" aria-live="polite">
    <?php foreach (takeFlashes() as $flash): ?>
        <?php if ($flash['type'] === 'celebrate') { $celebrate = $flash['message']; continue; } ?>
        <div class="toast toast-<?= e($flash['type']) ?>">
            <p><?= e($flash['message']) ?></p>
            <button type="button" class="toast-close" aria-label="Close message">&times;</button>
        </div>
    <?php endforeach; ?>
</div>

<?php if (isset($celebrate)): ?>
    <div class="celebrate" role="status">
        <div class="celebrate-card">
            <?php include __DIR__ . '/heart-art.php'; ?>
            <p class="celebrate-title">Request accepted</p>
            <p><?= e($celebrate) ?></p>
        </div>
    </div>
<?php endif; ?>

<main id="main">
