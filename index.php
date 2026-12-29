<?php
require __DIR__ . '/includes/init.php';

// Live numbers from the database
$availableDonors = searchDonors(BLOOD_GROUPS);
$donorCount = countAllDonors();
$acceptedCount = countAcceptedRequests();

// How many available donors there are in each blood group
$perGroup = array_fill_keys(BLOOD_GROUPS, 0);
foreach ($availableDonors as $donor) {
    $perGroup[$donor->bloodGroup]++;
}

$pageTitle = 'Find a blood donor near campus';
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="wrap hero-grid">
        <div class="hero-text">
            <h1>Where donors are always close.</h1>
            <p class="lead">DonorNest connects patients with blood donors on campus and in the areas around it. Pick a blood group, see who can help, and send a request.</p>
            <div class="button-row">
                <a class="button button-large" href="<?= url('find-donors.php') ?>">Find a Donor</a>
                <a class="button button-large button-quiet" href="<?= url('become-donor.php') ?>">Become a Donor</a>
            </div>
        </div>
        <div class="hero-art"><?php include __DIR__ . '/includes/heart-art.php'; ?></div>
    </div>
</section>

<section class="checker" id="checker" data-checker data-counts="<?= e(json_encode($perGroup)) ?>" data-find-url="<?= url('find-donors.php') ?>">
    <div class="wrap">
        <div class="section-head reveal">
            <h2>Who can give to whom?</h2>
            <p>Choose the patient's blood group. The donor groups that match will fill up.</p>
        </div>
        <form class="checker-panel reveal" action="<?= url('find-donors.php') ?>" method="get">
            <fieldset>
                <legend>Patient's blood group</legend>
                <?php bloodGroupPicker('group', '', true); ?>
            </fieldset>
            <div class="checker-answer">
                <p class="checker-label">Donors who can help</p>
                <?php compatibleDrops(''); ?>
            </div>
            <div class="checker-foot">
                <p data-checker-text aria-live="polite">No group chosen yet.</p>
                <button class="button">See these donors</button>
            </div>
        </form>
    </div>
</section>

<section class="steps">
    <div class="wrap">
        <div class="section-head reveal">
            <h2>From need to help in three steps</h2>
        </div>
        <ol class="step-list">
            <li class="reveal">
                <span class="step-drop" aria-hidden="true">1</span>
                <h3>Search</h3>
                <p>Choose the patient's blood group and your area. You only see donors who are free and rested.</p>
            </li>
            <li class="reveal">
                <span class="step-drop" aria-hidden="true">2</span>
                <h3>Request</h3>
                <p>Tell the donor which hospital it is and how urgent it is. They accept or reject.</p>
            </li>
            <li class="reveal">
                <span class="step-drop" aria-hidden="true">3</span>
                <h3>Connect</h3>
                <p>When the donor accepts, their phone number appears on your dashboard. Nobody else can see it.</p>
            </li>
        </ol>
    </div>
</section>

<section class="numbers">
    <?= heartbeatLine() ?>
    <div class="wrap">
        <h2 class="reveal">On DonorNest right now</h2>
        <dl class="number-list">
            <div class="reveal"><dd data-count-to="<?= count($availableDonors) ?>"><?= count($availableDonors) ?></dd><dt>donors available now</dt></div>
            <div class="reveal"><dd data-count-to="<?= $donorCount ?>"><?= $donorCount ?></dd><dt>donors registered</dt></div>
            <div class="reveal"><dd data-count-to="<?= $acceptedCount ?>"><?= $acceptedCount ?></dd><dt>requests accepted</dt></div>
        </dl>
    </div>
</section>

<section class="wrap closing reveal">
    <h2>One donor profile can be the one someone needs.</h2>
    <p>It takes about a minute, and you can switch it off whenever you like.</p>
    <a class="button button-large" href="<?= url('become-donor.php') ?>">Become a Donor</a>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
