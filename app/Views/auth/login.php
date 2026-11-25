<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<section class="auth-card" aria-labelledby="login-heading">
    <div class="auth-brand">
        <h1 id="login-heading" class="auth-brand__wordmark">TugasMOT</h1>
        <p class="auth-brand__role-note">Catat laporan tugas yang selesai dikerjakan dan pantau status verifikasinya.</p>
    </div>

    <?php if (! empty($loggedOutNotice)): ?>
        <?= ui_component('components/alert_banner', [
            'variant' => 'info',
            'icon'    => 'info',
            'role'    => 'status',
            'message' => 'Anda telah keluar dari sesi.',
        ]) ?>
    <?php endif; ?>

    <?php if (! empty($rateLimit)): ?>
        <?= ui_component('components/alert_banner', [
            'variant' => 'error',
            'icon'    => 'gpp_maybe',
            'role'    => 'alert',
            'message' => (string) $rateLimit,
        ]) ?>
    <?php endif; ?>

    <form method="post" action="<?= base_url('login') ?>" class="stack-form" data-loading-form>
        <?= csrf_field() ?>

        <m-text-field
            variant="outlined"
            name="email"
            type="email"
            label="Email"
            autocomplete="email"
            value="<?= esc($oldEmail ?? old('email') ?? '') ?>"
            required
        ></m-text-field>

        <m-text-field
            variant="outlined"
            name="password"
            type="password"
            label="Kata Sandi"
            autocomplete="current-password"
            required
        ></m-text-field>

        <?= ui_component('components/form_loading', [
            'ariaLabel'  => 'Sedang memproses login',
            'statusText' => 'Memeriksa kredensial akun...',
        ]) ?>

        <div class="form-actions">
            <m-button type="submit" variant="filled">Masuk ke TugasMOT</m-button>
        </div>
    </form>
</section>
<?= $this->endSection() ?>
