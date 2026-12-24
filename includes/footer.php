<?php
/**
 * Shared page footer: closes the layout opened by header.php and loads the scripts.
 *
 * Optional variables:
 *   $pageScripts (array) Script files or URLs used by this page only, loaded in order.
 *   $hideFooter  (bool)  true = no copyright line (used by the printable certificate).
 */
?>
<?php if ($layout === 'app'): ?>
        </main>
<?php endif; ?>

<?php if (empty($hideFooter)): ?>
    <footer class="site-footer">© <?= date('Y') ?> EvenzA. All rights reserved.</footer>
<?php endif; ?>

<?php if ($layout === 'app'): ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<?php foreach ($pageScripts ?? [] as $script): ?>
    <script src="<?= e(preg_match('~^https?://~', $script) ? $script : asset($script)) ?>"></script>
<?php endforeach; ?>
    <script src="<?= e(asset('assets/js/scroll-list.js')) ?>" defer></script>
</body>
</html>
