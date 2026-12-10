<?php
declare(strict_types=1);
$localBootstrapJs = ROOT_PATH . '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js';
?>
<?php if (is_logged_in()): ?>
        </main>
        <footer class="app-footer">
            <div class="small text-muted">
                <strong><?= e(APP_FULL_NAME) ?></strong> &mdash; <?= e(DEMO_DISCLAIMER) ?>
            </div>
        </footer>
    </div>
</div>
<?php else: ?>
<footer class="bg-white border-top py-4 mt-5">
    <div class="container text-center text-muted small">
        <div class="fw-semibold text-dark mb-1"><?= e(APP_FULL_NAME) ?> (<?= e(APP_NAME) ?>)</div>
        <div><?= e(DEMO_DISCLAIMER) ?></div>
    </div>
</footer>
<?php endif; ?>

<?php if (file_exists($localBootstrapJs)): ?>
    <script src="<?= e(BASE_URL) ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php else: ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
