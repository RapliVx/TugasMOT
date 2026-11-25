<?= $this->extend('layouts/main') ?>

<?php
$statusTiles = [
    [
        'href'     => base_url('tasks?status=pending'),
        'value'    => (int) ($summary['pending'] ?? 0),
        'label'    => 'Pending',
        'modifier' => 'pending',
    ],
    [
        'href'     => base_url('tasks?status=approved'),
        'value'    => (int) ($summary['approved'] ?? 0),
        'label'    => 'Disetujui',
        'modifier' => 'approved',
    ],
    [
        'href'     => base_url('tasks?status=revision'),
        'value'    => (int) ($summary['revision'] ?? 0),
        'label'    => 'Perlu Revisi',
        'modifier' => (int) ($summary['revision'] ?? 0) > 0 ? 'attention' : '',
    ],
];

$filterChips = [
    ['value' => 'all', 'href' => base_url('tasks'), 'label' => 'Semua (' . (int) ($summary['all'] ?? 0) . ')'],
    ['value' => 'pending', 'href' => base_url('tasks?status=pending'), 'label' => 'Pending (' . (int) ($summary['pending'] ?? 0) . ')'],
    ['value' => 'approved', 'href' => base_url('tasks?status=approved'), 'label' => 'Disetujui (' . (int) ($summary['approved'] ?? 0) . ')'],
    ['value' => 'revision', 'href' => base_url('tasks?status=revision'), 'label' => 'Revisi (' . (int) ($summary['revision'] ?? 0) . ')'],
];
?>

<?= $this->section('content') ?>
<?= ui_component('components/page_intro', [
    'title'    => 'Tugas Saya',
    'subtitle' => 'Ringkasan laporan yang Anda setor beserta status verifikasi pengurus.',
]) ?>

<?= ui_component('components/status_strip', [
    'ariaLabel' => 'Ringkasan status tugas',
    'tiles'     => $statusTiles,
]) ?>

<section class="filter-row" aria-label="Filter status">
    <?= ui_component('components/filter_chips', [
        'activeValue' => $activeStatus,
        'ariaLabel'   => 'Filter status tugas',
        'chips'       => $filterChips,
    ]) ?>
</section>

<div id="tasks-content" data-tasks-content aria-live="polite">
<?php if ($tasks === []): ?>
    <?php if (($summary['all'] ?? 0) === 0): ?>
        <?= ui_component('components/empty_state', [
            'icon'          => 'assignment',
            'title'         => 'Belum ada tugas yang disetor',
            'body'          => 'Mulai catat pekerjaan yang sudah selesai beserta lampiran buktinya agar dapat diperiksa pengurus.',
            'actionHref'    => base_url('tasks/create'),
            'actionLabel'   => 'Setor Tugas Pertama',
            'actionVariant' => 'filled',
        ]) ?>
    <?php else: ?>
        <?= ui_component('components/empty_state', [
            'icon'          => 'assignment',
            'title'         => 'Tidak ada tugas pada status ini',
            'body'          => 'Belum ada laporan tugas dengan status yang sedang dipilih.',
            'actionHref'    => base_url('tasks'),
            'actionLabel'   => 'Tampilkan Semua Tugas',
            'actionVariant' => 'outlined',
        ]) ?>
    <?php endif; ?>
<?php else: ?>
    <section class="task-list" aria-label="Daftar tugas saya">
        <?php foreach ($tasks as $task): ?>
            <?= ui_component('components/task_card', ['task' => $task, 'mode' => 'user']) ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>

<?= ui_component('tasks/partials/delete_dialog') ?>
<?= $this->endSection() ?>

<?= $this->section('fab') ?>
<div class="fab-anchor">
    <m-extended-fab
        id="fab-create-task"
        variant="primary"
        data-nav-href="<?= base_url('tasks/create') ?>"
        icon='<span class="material-symbols-outlined" aria-hidden="true">add</span>'
        aria-label="Catat tugas baru"
    >Catat Tugas</m-extended-fab>
</div>
<?= $this->endSection() ?>
