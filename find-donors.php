<?php
require __DIR__ . '/includes/init.php';

// Read the search. Anything that is not in our own lists is ignored.
$group = inputText($_GET, 'group');
$city = inputText($_GET, 'city');
$area = inputText($_GET, 'area');

if (!in_array($group, BLOOD_GROUPS, true)) {
    $group = '';
}
if (!isset(PLACES[$city])) {
    $city = '';
}
$knownAreas = $city !== '' ? PLACES[$city] : array_merge(...array_values(PLACES));
if (!in_array($area, $knownAreas, true)) {
    $area = '';
}

// Without a patient group we show donors of every group
$allowedGroups = $group !== '' ? COMPATIBLE_DONORS[$group] : BLOOD_GROUPS;
$donors = searchDonors($allowedGroups, $city, $area);

// The patient's own group comes first, so rare O- donors are kept for those who need them
if ($group !== '') {
    usort($donors, fn($a, $b) => array_search($a->bloodGroup, $allowedGroups) <=> array_search($b->bloodGroup, $allowedGroups));
}

$names = findUserNames(array_map(fn($donor) => $donor->userId, $donors));

// Mark donors that already have a pending request from me
$myUserId = currentUserId();
$pendingDonorIds = [];
if ($myUserId !== null) {
    foreach (findSentRequests($myUserId) as $request) {
        if ($request->status === 'Pending') {
            $pendingDonorIds[] = (string) $request->donorId;
        }
    }
}

// JavaScript asks only for the list of cards
if (isset($_GET['partial'])) {
    require __DIR__ . '/includes/donor-results.php';
    exit;
}

$pageTitle = 'Find donors';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap page-head">
    <h1>Find donors</h1>
    <p>Choose the patient's blood group to see everyone who can safely give red cells.</p>
</div>

<div class="wrap finder">
    <form class="finder-form" method="get" data-search data-checker>
        <fieldset>
            <legend>Patient's blood group</legend>
            <?php bloodGroupPicker('group', $group); ?>
        </fieldset>
        <div class="finder-match">
            <p class="checker-label">Compatible donor groups</p>
            <?php compatibleDrops($group); ?>
            <p class="visually-hidden" data-checker-text aria-live="polite"></p>
        </div>
        <div class="finder-place">
            <div class="field">
                <label for="city">City</label>
                <select id="city" name="city" data-city><?php cityOptions($city, 'All cities'); ?></select>
            </div>
            <div class="field">
                <label for="area">Area</label>
                <select id="area" name="area" data-area><?php areaOptions($city, $area, 'All areas'); ?></select>
            </div>
            <button class="button">Search donors</button>
            <a class="finder-clear" href="<?= url('find-donors.php') ?>">Clear search</a>
        </div>
    </form>

    <section class="results" data-results aria-live="polite" aria-label="Search results">
        <?php require __DIR__ . '/includes/donor-results.php'; ?>
    </section>

    <template data-skeleton>
        <p class="results-count">Searching&hellip;</p>
        <ul class="donor-grid" aria-hidden="true">
            <?php for ($i = 0; $i < 6; $i++): ?>
                <li class="donor-card skeleton"><span class="bone bone-drop"></span><div class="donor-info"><span class="bone"></span><span class="bone bone-short"></span></div></li>
            <?php endfor; ?>
        </ul>
    </template>

    <p class="notice"><?= HOSPITAL_NOTICE ?></p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
