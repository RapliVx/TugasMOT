<?= $this->extend('layouts/main') ?>

<?php
$name      = (string) ($user['name'] ?? session()->get('user_name') ?? '');
$email     = (string) ($user['email'] ?? session()->get('user_email') ?? '');
$role      = (string) ($user['role'] ?? session()->get('role') ?? 'user');
$badgeText = $role === 'admin' ? 'Pengurus' : 'Anggota';
$badgeIcon = $role === 'admin' ? 'admin_panel_settings' : 'badge';

$infoRows = [
    [
        'modifier' => 'email',
        'icon'     => 'mail',
        'label'    => 'Email',
        'value'    => $email,
    ],
    [
        'modifier' => 'login',
        'icon'     => 'login',
        'label'    => 'Terakhir masuk',
        'value'    => format_id_datetime($user['last_login_at'] ?? null),
    ],
    [
        'modifier' => 'joined',
        'icon'     => 'calendar_month',
        'label'    => 'Bergabung',
        'value'    => format_id_datetime($user['created_at'] ?? null),
    ],
];

$activityTiles = $role === 'admin'
    ? [
        [
            'href'     => base_url('admin/monitor'),
            'icon'     => 'assignment',
            'value'    => (int) ($stats['total_tasks'] ?? 0),
            'label'    => 'Total tugas',
            'modifier' => 'info',
        ],
        [
            'href'     => base_url('admin/monitor?status=pending'),
            'icon'     => 'schedule',
            'value'    => (int) ($stats['pending_queue'] ?? 0),
            'label'    => 'Antrean pending',
            'modifier' => (int) ($stats['pending_queue'] ?? 0) > 0 ? 'attention' : 'pending',
        ],
        [
            'href'     => base_url('admin/monitor'),
            'icon'     => 'fact_check',
            'value'    => (int) ($stats['verified_by_me'] ?? 0),
            'label'    => 'Diverifikasi Anda',
            'modifier' => 'approved',
        ],
    ]
    : [
        [
            'href'     => base_url('tasks?status=pending'),
            'icon'     => 'schedule',
            'value'    => (int) ($stats['pending'] ?? 0),
            'label'    => 'Pending',
            'modifier' => 'pending',
        ],
        [
            'href'     => base_url('tasks?status=approved'),
            'icon'     => 'check_circle',
            'value'    => (int) ($stats['approved'] ?? 0),
            'label'    => 'Disetujui',
            'modifier' => 'approved',
        ],
        [
            'href'     => base_url('tasks?status=revision'),
            'icon'     => 'edit_note',
            'value'    => (int) ($stats['revision'] ?? 0),
            'label'    => 'Perlu revisi',
            'modifier' => (int) ($stats['revision'] ?? 0) > 0 ? 'attention' : '',
        ],
    ];
?>

<?= $this->section('content') ?>
<?= ui_component('components/page_intro', [
    'title'    => 'Profil Akun',
    'subtitle' => 'Identitas akun, ringkasan aktivitas, dan sesi login.',
]) ?>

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

    <?php foreach ($infoRows as $row): ?>
        <?= ui_component('profile/partials/info_row', $row) ?>
    <?php endforeach; ?>
</section>

<section class="profile-section" aria-labelledby="profile-activity-title">
    <div class="profile-section-header">
        <span class="material-symbols-outlined" aria-hidden="true">analytics</span>
        <h2 id="profile-activity-title" class="profile-section-title">Aktivitas <?= $role === 'admin' ? 'verifikasi' : 'tugas' ?></h2>
    </div>

    <?= ui_component('components/status_strip', [
        'ariaLabel' => 'Ringkasan aktivitas akun',
        'tiles'     => $activityTiles,
    ]) ?>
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
