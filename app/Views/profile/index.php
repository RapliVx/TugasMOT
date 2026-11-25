<?= $this->extend('layouts/main') ?>

<?php
$name      = (string) ($user['name'] ?? session()->get('user_name') ?? '');
$email     = (string) ($user['email'] ?? session()->get('user_email') ?? '');
$role      = (string) ($user['role'] ?? session()->get('role') ?? 'user');
$badgeText = $role === 'admin' ? 'Pengurus' : 'Anggota';
$badgeIcon = $role === 'admin' ? 'admin_panel_settings' : 'badge';
?>

<?= $this->section('content') ?>
<section class="page-intro">
    <h1 class="page-title">Profil Akun</h1>
    <p class="page-subtitle">Identitas akun, ringkasan aktivitas, dan sesi login.</p>
</section>

<section class="profile-stack" aria-label="Identitas akun">
    <div class="profile-hero">
        <span class="profile-hero__avatar" aria-hidden="true"><?= esc(user_initials($name)) ?></span>
        <div class="profile-hero__info">
            <h2 class="profile-hero__name"><?= esc($name) ?></h2>
            <span class="profile-role-badge profile-role-badge--<?= esc($role) ?>">
                <span class="material-symbols-outlined" aria-hidden="true"><?= esc($badgeIcon) ?></span>
                <?= esc($badgeText) ?>
            </span>
        </div>
    </div>

    <div class="profile-info-row profile-info-row--email">
        <span class="profile-info-row__icon"><span class="material-symbols-outlined" aria-hidden="true">mail</span></span>
        <div class="profile-info-row__text">
            <span class="profile-info-row__label">Email</span>
            <span class="profile-info-row__value"><?= esc($email) ?></span>
        </div>
    </div>
    <div class="profile-info-row profile-info-row--login">
        <span class="profile-info-row__icon"><span class="material-symbols-outlined" aria-hidden="true">login</span></span>
        <div class="profile-info-row__text">
            <span class="profile-info-row__label">Terakhir masuk</span>
            <span class="profile-info-row__value"><?= esc(format_id_datetime($user['last_login_at'] ?? null)) ?></span>
        </div>
    </div>
    <div class="profile-info-row profile-info-row--joined">
        <span class="profile-info-row__icon"><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span></span>
        <div class="profile-info-row__text">
            <span class="profile-info-row__label">Bergabung</span>
            <span class="profile-info-row__value"><?= esc(format_id_datetime($user['created_at'] ?? null)) ?></span>
        </div>
    </div>
</section>

<section class="profile-section" aria-labelledby="profile-activity-title">
    <div class="profile-section-header">
        <span class="material-symbols-outlined" aria-hidden="true">analytics</span>
        <h2 id="profile-activity-title" class="profile-section-title">Aktivitas <?= $role === 'admin' ? 'verifikasi' : 'tugas' ?></h2>
    </div>

    <?php if ($role === 'admin'): ?>
        <div class="status-strip">
            <a class="status-tile status-tile--info" href="<?= base_url('admin/monitor') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">assignment</span>
                <span class="status-tile__value"><?= esc((string) ($stats['total_tasks'] ?? 0)) ?></span>
                <span class="status-tile__label">Total tugas</span>
            </a>
            <a class="status-tile <?= (int) ($stats['pending_queue'] ?? 0) > 0 ? 'status-tile--attention' : 'status-tile--pending' ?>" href="<?= base_url('admin/monitor?status=pending') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">schedule</span>
                <span class="status-tile__value"><?= esc((string) ($stats['pending_queue'] ?? 0)) ?></span>
                <span class="status-tile__label">Antrean pending</span>
            </a>
            <a class="status-tile status-tile--approved" href="<?= base_url('admin/monitor') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">fact_check</span>
                <span class="status-tile__value"><?= esc((string) ($stats['verified_by_me'] ?? 0)) ?></span>
                <span class="status-tile__label">Diverifikasi Anda</span>
            </a>
        </div>
    <?php else: ?>
        <div class="status-strip">
            <a class="status-tile status-tile--pending" href="<?= base_url('tasks?status=pending') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">schedule</span>
                <span class="status-tile__value"><?= esc((string) ($stats['pending'] ?? 0)) ?></span>
                <span class="status-tile__label">Pending</span>
            </a>
            <a class="status-tile status-tile--approved" href="<?= base_url('tasks?status=approved') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">check_circle</span>
                <span class="status-tile__value"><?= esc((string) ($stats['approved'] ?? 0)) ?></span>
                <span class="status-tile__label">Disetujui</span>
            </a>
            <a class="status-tile <?= (int) ($stats['revision'] ?? 0) > 0 ? 'status-tile--attention' : '' ?>" href="<?= base_url('tasks?status=revision') ?>">
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true">edit_note</span>
                <span class="status-tile__value"><?= esc((string) ($stats['revision'] ?? 0)) ?></span>
                <span class="status-tile__label">Perlu revisi</span>
            </a>
        </div>
    <?php endif; ?>
</section>

<section class="profile-section" aria-labelledby="profile-session-title">
    <div class="profile-section-header">
        <span class="material-symbols-outlined" aria-hidden="true">manage_accounts</span>
        <h2 id="profile-session-title" class="profile-section-title">Sesi</h2>
    </div>

    <div class="profile-session-row">
        <div class="profile-session-row__text">
            <span class="profile-session-row__title">Keluar dari akun</span>
            <span class="profile-session-row__desc">Akhiri sesi di perangkat ini.</span>
        </div>
        <form method="post" action="<?= base_url('logout') ?>" class="inline-post-form">
            <?= csrf_field() ?>
            <m-button
                type="submit"
                variant="tonal"
                icon='<span class="material-symbols-outlined" aria-hidden="true">logout</span>'
            >Keluar</m-button>
        </form>
    </div>
</section>
<?= $this->endSection() ?>
