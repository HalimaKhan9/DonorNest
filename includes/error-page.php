<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong | DonorNest</title>
    <link rel="icon" href="<?= asset('images/logo.svg') ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
</head>
<body>
<main class="wrap message-page">
    <img src="<?= asset('images/heart-empty.svg') ?>" alt="" width="130" height="160">
    <?php if ($databaseDown): ?>
        <h1>We can't reach the donor list</h1>
        <p>The database is not answering. Check that the MongoDB service is running, then try again.</p>
    <?php else: ?>
        <h1>Something went wrong</h1>
        <p>The page could not be loaded. Please try again in a moment.</p>
    <?php endif; ?>
    <p><a class="button" href="<?= url('index.php') ?>">Try again</a></p>
</main>
</body>
</html>
