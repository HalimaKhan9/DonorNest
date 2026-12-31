</main>

<footer class="site-footer">
    <div class="wrap footer-grid">
        <div>
            <p class="footer-name">DonorNest</p>
            <p>Where donors are always close.</p>
        </div>
        <nav aria-label="Footer">
            <a href="<?= url('find-donors.php') ?>">Find donors</a>
            <a href="<?= url('become-donor.php') ?>">Become a donor</a>
            <a href="<?= url('about.php') ?>">About</a>
            <a href="<?= url('dashboard.php') ?>">Dashboard</a>
        </nav>
        <div class="footer-notice">
            <p><?= HOSPITAL_NOTICE ?> In an emergency, call 1122 first.</p>
            <p class="footer-sample">Donors listed here are sample profiles, not real people.</p>
        </div>
    </div>
</footer>

<dialog class="confirm" aria-labelledby="confirm-text">
    <p id="confirm-text"></p>
    <div class="confirm-actions">
        <button type="button" class="button button-quiet" data-confirm-no>Go back</button>
        <button type="button" class="button" data-confirm-yes>Continue</button>
    </div>
</dialog>
</body>
</html>
