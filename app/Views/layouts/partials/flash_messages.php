<?php if (is_string($flashOk) && $flashOk !== ''): ?>
    <?= ui_component('components/alert_banner', [
        'variant' => 'success',
        'icon'    => 'check_circle',
        'role'    => 'status',
        'message' => $flashOk,
    ]) ?>
    <m-snackbar data-flash-snackbar message="<?= esc($flashOk) ?>" duration="short" dismissible close-label="Tutup notifikasi"></m-snackbar>
<?php endif; ?>

<?php if (is_string($flashError) && $flashError !== ''): ?>
    <?= ui_component('components/alert_banner', [
        'variant' => 'error',
        'icon'    => 'error',
        'role'    => 'alert',
        'message' => $flashError,
    ]) ?>
<?php endif; ?>
