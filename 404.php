<?php
require __DIR__ . '/includes/init.php';
http_response_code(404);

$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap message-page">
    <img src="<?= asset('images/heart-missed.svg') ?>" alt="A drop that landed next to an empty heart" width="190" height="190">
    <h1>This page skipped a beat</h1>
    <p>The link may be old or typed wrongly.</p>
    <div class="button-row">
        <a class="button" href="<?= url('index.php') ?>">Go to the home page</a>
        <a class="button button-quiet" href="<?= url('find-donors.php') ?>">Find donors</a>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
