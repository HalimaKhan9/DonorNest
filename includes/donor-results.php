<?php
// Expects $donors, $total, $names, $group, $myUserId and $pendingDonorIds from find-donors.php.
?>
<h2 class="results-count">
    <?= $total ?> available <?= $total === 1 ? 'donor' : 'donors' ?><?php
    if ($group !== '') { echo ' who can give to ' . ($group[0] === 'B' ? 'a ' : 'an ') . e($group) . ' patient'; } ?>
</h2>

<?php if ($donors === []): ?>
    <div class="empty">
        <img src="<?= asset('images/heart-empty.svg') ?>" alt="" width="110" height="135">
        <h3>No donors here right now</h3>
        <p>Try all areas or another city. Donors who gave blood in the last 90 days are resting and are not listed.</p>
        <a class="button button-quiet" href="<?= url('find-donors.php' . ($group !== '' ? '?group=' . urlencode($group) : '')) ?>">Search all cities</a>
    </div>
<?php else: ?>
    <ul class="donor-grid">
        <?php foreach ($donors as $index => $donor): ?>
            <?php $donorId = (string) $donor->_id; ?>
            <li class="donor-card" style="--i:<?= min($index, 11) ?>">
                <div class="drop is-on"><?= dropSvg($donor->bloodGroup) ?></div>
                <div class="donor-info">
                    <h3><?= e(shortName($names[(string) $donor->userId] ?? 'Donor')) ?></h3>
                    <p><?= e($donor->area) ?>, <?= e($donor->city) ?></p>
                    <p class="status"><span class="pulse-dot"></span>Available now</p>
                </div>
                <?php if ($myUserId !== null && $donor->userId == $myUserId): ?>
                    <p class="card-note">This is your profile</p>
                <?php elseif (in_array($donorId, $pendingDonorIds, true)): ?>
                    <p class="card-note">Request sent, waiting for an answer</p>
                <?php else: ?>
                    <a class="button button-small" href="<?= url('request.php?donor=' . $donorId . ($group !== '' ? '&amp;group=' . urlencode($group) : '')) ?>">Request blood</a>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($total > count($donors)): ?>
        <p class="card-note">Showing the first <?= count($donors) ?>. Choose a city or area to see donors closer to you.</p>
    <?php endif; ?>
<?php endif; ?>
