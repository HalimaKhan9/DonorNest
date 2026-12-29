<?php
require __DIR__ . '/includes/init.php';

$pageTitle = 'About';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap about-top">
    <div>
        <h1>Help should be as close as the next classroom.</h1>
        <p class="lead">When someone needs blood, families often post in many groups and wait. DonorNest keeps willing donors in one place, so you can ask the right person first.</p>
    </div>
    <img src="<?= asset('images/heart-full.svg') ?>" alt="A heart filled with blood" width="270" height="332">
</div>

<div class="wrap about-body">
    <section class="reveal">
        <h2>Your phone number stays yours</h2>
        <p>Search results show a first name with an initial, the blood group and the area. A phone number is sent only to a person whose request the donor accepted.</p>
    </section>
    <section class="reveal">
        <h2>Donors get time to rest</h2>
        <p>After a donation, men are left out of the search for <?= REST_DAYS['Male'] ?> days and women for <?= REST_DAYS['Female'] ?>. They come back automatically.</p>
    </section>
    <section class="reveal about-wide">
        <h2>Which groups match</h2>
        <p>This table is for red cells. The donor groups are listed for each patient.</p>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Blood compatibility table">
            <table>
                <thead><tr><th scope="col">Patient</th><th scope="col">Can receive from</th></tr></thead>
                <tbody>
                <?php foreach (COMPATIBLE_DONORS as $patient => $donorGroups): ?>
                    <tr><th scope="row"><?= e($patient) ?></th><td><?= e(count($donorGroups) === 8 ? 'All groups' : implode(', ', $donorGroups)) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="notice"><?= HOSPITAL_NOTICE ?></p>
    </section>
    <section class="reveal about-wide">
        <h2>About DonorNest</h2>
        <p>DonorNest is a blood donor finder for campus communities. It brings donor search, blood group matching and requests together in one place, so people can reach a suitable donor quickly. Donors stay in control: they choose when they are available, which requests to accept and who sees their phone number.</p>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
