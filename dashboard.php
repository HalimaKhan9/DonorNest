<?php
require __DIR__ . '/includes/init.php';

$myUserId = requireLogin('dashboard.php');
$myDonor = findDonorByUser($myUserId);

if (isPost()) {
    checkCsrf();
    $action = inputText($_POST, 'action');
    $requestId = toObjectId(inputText($_POST, 'request'));

    $donorId = $myDonor?->_id;

    if ($action === 'availability' && $myDonor !== null) {
        $available = inputText($_POST, 'available') === '1';
        updateAvailability($myUserId, $available);
        flash('success', $available ? 'You are switched on for requests.' : 'You are switched off. New people will not find you.');

    } elseif ($action === 'cancel' && $requestId !== null) {
        cancelRequest($requestId, $myUserId)
            ? flash('success', 'Your request is removed.')
            : flash('error', 'This request can no longer be cancelled.');

    } elseif ($requestId === null || $myDonor === null) {
        flash('error', 'That did not work. Please try again.');

    } elseif ($action === 'reject') {
        answerRequest($requestId, $donorId, 'Rejected')
            ? flash('success', 'You rejected the request.')
            : flash('error', 'This request can no longer be answered.');

    } elseif (isResting($myDonor)) {
        flash('error', 'You donated in the last ' . restDays($myDonor) . ' days. You can donate again on ' . restEndsOn($myDonor) . '.');

    } elseif ($action === 'accept') {
        answerRequest($requestId, $donorId, 'Accepted')
            ? flash('celebrate', 'Thank you. They can now see your phone number.')
            : flash('error', 'This request can no longer be answered.');

    } elseif ($action === 'complete') {
        completeRequest($requestId, $donorId)
            ? flash('success', 'Thank you for donating. You are resting for the next ' . restDays($myDonor) . ' days.')
            : flash('error', 'Only an accepted request can be completed.');
    }

    redirect('dashboard.php');
}

$sent = findSentRequests($myUserId);
$received = $myDonor !== null ? findReceivedRequests($myDonor->_id) : [];

// Urgent requests first, then other open ones, then accepted ones. The rest stay newest first.
$priority = fn(object $request): int => match (requestStatus($request)) {
    'Pending'  => $request->urgency === 'Urgent' ? 0 : 1,
    'Accepted' => 2,
    default    => 3,
};
usort($sent, fn($a, $b) => $priority($a) <=> $priority($b));
usort($received, fn($a, $b) => $priority($a) <=> $priority($b));

$sentDonors = findDonorsByIds(array_map(fn($request) => $request->donorId, $sent));
$names = findUserNames(array_merge(
    array_values(array_map(fn($donor) => $donor->userId, $sentDonors)),
    array_map(fn($request) => $request->requesterId, $received)
));
$phones = array_filter($sent, sharesPhone(...)) !== [] ? findSharedPhones($myUserId) : [];
$waiting = count(array_filter($received, fn($request) => requestStatus($request) === 'Pending'));

$cardClass = fn(object $request): string =>
    'request-card' . ($priority($request) === 0 ? ' is-urgent' : '');

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="wrap page-head">
    <h1>Hello, <?= e($_SESSION['name']) ?></h1>
    <p><?= $waiting === 0 ? 'No requests are waiting for your answer.'
        : $waiting . ($waiting === 1 ? ' request is' : ' requests are') . ' waiting for your answer.' ?></p>
    <a class="back-link" href="<?= url('account.php') ?>">Account settings</a>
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
                    <?php requestSummary($request, $names[(string) $request->requesterId] ?? 'Someone'); ?>
                    <?php if (requestStatus($request) === 'Pending'): ?>
                        <div class="button-row">
                            <?php requestButton($request, 'accept', 'Accept'); ?>
                            <?php requestButton($request, 'reject', 'Reject', true, 'Reject this request? You cannot change your answer later.'); ?>
                        </div>
                    <?php elseif ($request->status === 'Accepted'): ?>
                        <p class="request-note"><?= sharesPhone($request) ? 'They can see your phone number and will call you.' : 'The date has passed, so your phone number is hidden again.' ?></p>
                        <?php if (!isResting($myDonor)): ?>
                            <?php requestButton($request, 'complete', 'I donated', false, 'Did you give blood for this request? You will be hidden from the search for ' . restDays($myDonor) . ' days.'); ?>
                        <?php endif; ?>
                    <?php elseif ($request->status === 'Completed'): ?>
                        <p class="request-note">You donated on <?= showDate($request->completedAt) ?>. Thank you.</p>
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
                $title = $donor === null
                    ? 'Donor no longer available'
                    : shortName($names[(string) $donor->userId] ?? 'Donor') . ', ' . $donor->bloodGroup;
                $status = requestStatus($request);
                $phone = sharesPhone($request) && $donor !== null ? ($phones[(string) $donor->userId] ?? null) : null;
                ?>
                <article class="<?= $cardClass($request) ?>">
                    <?php requestSummary($request, $title, $donor === null); ?>
                    <?php if ($phone !== null): ?>
                        <a class="phone" href="tel:<?= e(str_replace('-', '', $phone)) ?>">Call <?= e($phone) ?></a>
                    <?php elseif ($status === 'Pending'): ?>
                        <?php requestButton($request, 'cancel', 'Cancel request', true, 'Cancel this request? It will be deleted.'); ?>
                    <?php elseif ($status === 'Expired'): ?>
                        <?php requestButton($request, 'cancel', 'Remove', true, 'Remove this expired request?'); ?>
                    <?php elseif ($status === 'Accepted'): ?>
                        <p class="request-note">The date has passed, so the phone number is hidden again.</p>
                    <?php elseif ($status === 'Completed'): ?>
                        <p class="request-note">This donor gave blood on <?= showDate($request->completedAt) ?>.</p>
                    <?php elseif ($status === 'Rejected'): ?>
                        <p class="request-note"><a href="<?= url('find-donors.php?group=' . urlencode($request->bloodGroup)) ?>">Find another donor</a></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</div>
<div class="wrap"><p class="notice"><?= HOSPITAL_NOTICE ?></p></div>

<?php require __DIR__ . '/includes/footer.php'; ?>
