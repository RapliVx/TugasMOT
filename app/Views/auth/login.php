<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<section class="auth-card" aria-labelledby="login-heading">
    <div class="auth-brand">
        <h1 id="login-heading" class="auth-brand__wordmark">TugasMOT</h1>
        <p class="auth-brand__role-note">Catat laporan tugas yang selesai dikerjakan dan pantau status verifikasinya.</p>
    </div>

    <?php if (! empty($loggedOutNotice)): ?>
        <div class="alert-banner alert-banner--info" role="status">
            <span class="material-symbols-outlined" aria-hidden="true">info</span>
            <span>Anda telah keluar dari sesi.</span>
        </div>
    <?php endif; ?>

    <?php if (! empty($rateLimit)): ?>
        <div class="alert-banner alert-banner--error" role="alert">
            <span class="material-symbols-outlined" aria-hidden="true">gpp_maybe</span>
            <span><?= esc($rateLimit) ?></span>
        </div>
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

        <div>
            <m-progress class="form-loading-bar" indeterminate hidden aria-label="Sedang memproses login"></m-progress>
            <p class="form-loading-status" hidden>Memeriksa kredensial akun...</p>
        </div>

        <div class="form-actions">
            <m-button type="submit" variant="filled">Masuk ke TugasMOT</m-button>
        </div>
    </form>
</section>
<?= $this->endSection() ?>
