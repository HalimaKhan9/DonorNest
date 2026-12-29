<?php
require __DIR__ . '/includes/init.php';

$myUserId = requireLogin('dashboard.php');
$myDonor = findDonorByUser($myUserId);

/* ---------- Buttons on this page ---------- */
if (isPost()) {
    checkCsrf();
    $action = inputText($_POST, 'action');
    $requestId = toObjectId(inputText($_POST, 'request'));

    if ($action === 'availability' && $myDonor !== null) {
        $available = inputText($_POST, 'available') === '1';
        updateAvailability($myUserId, $available);
        flash('success', $available ? 'You are switched on for requests.' : 'You are switched off. New people will not find you.');

    } elseif ($action === 'cancel' && $requestId !== null) {
        if (cancelRequest($requestId, $myUserId)) {
            flash('success', 'Your request is cancelled.');
        } else {
            flash('error', 'This request can no longer be cancelled.');
        }

    } elseif ($action === 'accept' && $requestId !== null && $myDonor !== null) {
        if (isResting($myDonor)) {
            flash('error', 'You donated in the last ' . REST_DAYS . ' days. You can accept again on ' . restEndsOn($myDonor) . '.');
        } elseif (answerRequest($requestId, $myDonor->_id, 'Accepted')) {
            flash('celebrate', 'Thank you. They can now see your phone number.');
        } else {
            flash('error', 'This request can no longer be answered.');
        }

    } elseif ($action === 'reject' && $requestId !== null && $myDonor !== null) {
        if (answerRequest($requestId, $myDonor->_id, 'Rejected')) {
            flash('success', 'You rejected the request.');
        } else {
            flash('error', 'This request can no longer be answered.');
        }

    } else {
        flash('error', 'That did not work. Please try again.');
    }

    redirect('dashboard.php');
}

/* ---------- Data for the page ---------- */
$sent = findSentRequests($myUserId);
$received = $myDonor !== null ? findReceivedRequests($myDonor->_id) : [];

// Waiting requests come first, and urgent ones before all others. The rest stay newest first.
$waitingFirst = fn(object $request): int => $request->status !== 'Pending' ? 2 : ($request->urgency === 'Urgent' ? 0 : 1);
usort($sent, fn($a, $b) => $waitingFirst($a) <=> $waitingFirst($b));
usort($received, fn($a, $b) => $waitingFirst($a) <=> $waitingFirst($b));

// Follow the references: request -> donor -> user
$sentDonors = findDonorsByIds(array_map(fn($request) => $request->donorId, $sent));
$names = findUserNames(array_merge(
    array_values(array_map(fn($donor) => $donor->userId, $sentDonors)),
    array_map(fn($request) => $request->requesterId, $received)
));
$waiting = count(array_filter($received, fn($request) => $request->status === 'Pending'));

$requestFacts = function (object $request): void { ?>
    <p class="request-facts">
        <span><?= e($request->bloodGroup) ?> patient</span>
        <span><?= e($request->hospital) ?></span>
        <span><?= showDate($request->createdAt) ?></span>
    </p>
<?php };

$requestTags = function (object $request): void { ?>
    <p class="request-tags">
        <?php if ($request->urgency === 'Urgent'): ?><span class="tag tag-urgent">Urgent</span><?php endif; ?>
        <span class="tag tag-<?= strtolower($request->status) ?>"><?= e($request->status) ?></span>
    </p>
<?php };

$cardClass = fn(object $request): string =>
    'request-card' . ($request->urgency === 'Urgent' && $request->status === 'Pending' ? ' is-urgent' : '');

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap page-head">
    <h1>Hello, <?= e($_SESSION['name']) ?></h1>
    <p><?= $waiting === 0 ? 'No requests are waiting for your answer.'
        : $waiting . ($waiting === 1 ? ' request is' : ' requests are') . ' waiting for your answer.' ?></p>
</div>

<div class="wrap dashboard">
    <aside class="profile" aria-labelledby="profile-title">
        <h2 id="profile-title">My donor profile</h2>
        <?php if ($myDonor === null): ?>
            <img src="<?= asset('images/heart-empty.svg') ?>" alt="" width="100" height="123">
            <p>You are not a donor yet. Add your blood group and area so people nearby can find you.</p>
            <a class="button" href="<?= url('become-donor.php') ?>">Become a donor</a>
        <?php else: ?>
            <div class="drop is-on drop-large"><?= dropSvg($myDonor->bloodGroup) ?></div>
            <p class="profile-place"><?= e($myDonor->area) ?>, <?= e($myDonor->city) ?></p>
            <?php if (isResting($myDonor)): ?>
                <p class="status status-off"><span class="pulse-dot"></span>Resting until <?= restEndsOn($myDonor) ?></p>
            <?php elseif ($myDonor->available): ?>
                <p class="status"><span class="pulse-dot"></span>Available now</p>
            <?php else: ?>
                <p class="status status-off"><span class="pulse-dot"></span>Not available</p>
            <?php endif; ?>
            <p class="profile-last">Last donation: <?= $myDonor->lastDonation === null ? 'none yet' : $myDonor->lastDonation->toDateTime()->format('j M Y') ?></p>

            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="availability">
                <input type="hidden" name="available" value="<?= $myDonor->available ? '0' : '1' ?>">
                <button class="switch" role="switch" aria-checked="<?= $myDonor->available ? 'true' : 'false' ?>">
                    <span class="switch-track"></span>Accept new requests
                </button>
            </form>
            <a class="button button-quiet button-wide" href="<?= url('become-donor.php') ?>">Edit profile</a>
        <?php endif; ?>
    </aside>

    <div class="request-columns">
        <section id="received" aria-labelledby="received-title">
            <h2 id="received-title">Requests for you</h2>
            <?php if ($received === []): ?>
                <p class="empty-line"><?= $myDonor === null ? 'Requests appear here after you become a donor.' : 'Nobody has asked you for blood yet. New requests will appear here.' ?></p>
            <?php endif; ?>
            <?php foreach ($received as $request): ?>
                <article class="<?= $cardClass($request) ?>">
                    <?php if ($request->urgency === 'Urgent' && $request->status === 'Pending') { echo heartbeatLine(); } ?>
                    <div class="request-top">
                        <h3><?= e($names[(string) $request->requesterId] ?? 'Someone') ?></h3>
                        <?php $requestTags($request); ?>
                    </div>
                    <?php $requestFacts($request); ?>
                    <?php if ($request->status === 'Pending'): ?>
                        <div class="button-row">
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="accept">
                                <input type="hidden" name="request" value="<?= e((string) $request->_id) ?>">
                                <button class="button button-small">Accept</button>
                            </form>
                            <form method="post" data-confirm="Reject this request? You cannot change your answer later." data-confirm-label="Reject request">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="request" value="<?= e((string) $request->_id) ?>">
                                <button class="button button-small button-quiet">Reject</button>
                            </form>
                        </div>
                    <?php elseif ($request->status === 'Accepted'): ?>
                        <p class="request-note">They can see your phone number and will call you.</p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>

        <section id="sent" aria-labelledby="sent-title">
            <h2 id="sent-title">Requests you sent</h2>
            <?php if ($sent === []): ?>
                <p class="empty-line">You have not asked anyone yet. <a href="<?= url('find-donors.php') ?>">Find a donor</a></p>
            <?php endif; ?>
            <?php foreach ($sent as $request): ?>
                <?php
                $donor = $sentDonors[(string) $request->donorId] ?? null;
                // The phone number is loaded only for my own accepted request
                $phone = $request->status === 'Accepted' ? findDonorPhone($request->_id, $myUserId) : null;
                ?>
                <article class="<?= $cardClass($request) ?>">
                    <?php if ($request->urgency === 'Urgent' && $request->status === 'Pending') { echo heartbeatLine(); } ?>
                    <div class="request-top">
                        <?php if ($donor === null): ?>
                            <h3 class="is-gone">Donor no longer available</h3>
                        <?php else: ?>
                            <h3><?= e(shortName($names[(string) $donor->userId] ?? 'Donor')) ?>, <?= e($donor->bloodGroup) ?></h3>
                        <?php endif; ?>
                        <?php $requestTags($request); ?>
                    </div>
                    <?php $requestFacts($request); ?>
                    <?php if ($phone !== null): ?>
                        <a class="phone" href="tel:<?= e(str_replace('-', '', $phone)) ?>">Call <?= e($phone) ?></a>
                    <?php elseif ($request->status === 'Pending'): ?>
                        <form method="post" data-confirm="Cancel this request? It will be deleted." data-confirm-label="Cancel request">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="request" value="<?= e((string) $request->_id) ?>">
                            <button class="button button-small button-quiet">Cancel request</button>
                        </form>
                    <?php elseif ($request->status === 'Rejected'): ?>
                        <p class="request-note"><a href="<?= url('find-donors.php?group=' . urlencode($request->bloodGroup)) ?>">Find another donor</a></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</div>
<div class="wrap"><p class="notice"><?= HOSPITAL_NOTICE ?></p></div>

<?php require __DIR__ . '/includes/footer.php'; ?>
