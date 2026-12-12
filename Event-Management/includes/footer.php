<?php
/**
 * Shared Page Footer
 */
?>
        </main>

        <footer class="bg-white border-top px-4 py-2 text-muted small d-flex flex-wrap justify-content-between align-items-center">
            <span>&copy; <?= date('Y') ?> <?= e(APP_FULL_TITLE) ?></span>
            <span>Core PHP &bull; MySQLi &bull; Bootstrap 5</span>
        </footer>
    </div>
</div>

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Shared App JS -->
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<?= $extraFooterHtml ?? '' ?>
</body>
</html>
