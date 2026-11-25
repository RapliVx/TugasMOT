<?= $this->extend('layouts/main') ?>

<?php
$statusFilter = $filters['status'] ?? null;
$userFilter   = $filters['user_id'] ?? null;
$dateFrom     = $filters['date_from'] ?? null;
$dateTo       = $filters['date_to'] ?? null;

$buildMonitorUrl = static function (?string $status) use ($userFilter, $dateFrom, $dateTo): string {
    $params = array_filter([
        'status'    => $status,
        'user_id'   => $userFilter,
        'date_from' => $dateFrom,
        'date_to'   => $dateTo,
    ], static fn ($v): bool => $v !== null && $v !== '');

    $qs = http_build_query($params);

    return base_url('admin/monitor') . ($qs !== '' ? '?' . $qs : '');
};

$selectedMemberName = null;
if ($userFilter !== null) {
    foreach ($members as $m) {
        if ((int) $m['id'] === (int) $userFilter) {
            $selectedMemberName = (string) $m['name'];
            break;
        }
    }
}

$hasAnyFilter     = $statusFilter !== null || $userFilter !== null || $dateFrom !== null || $dateTo !== null;
$resetAdvancedUrl = base_url('admin/monitor') . ($statusFilter !== null ? '?status=' . urlencode($statusFilter) : '');

$kpiCards = [
    ['label' => 'Antrean Pending', 'icon' => 'schedule', 'value' => (int) ($kpi['pending'] ?? 0), 'modifier' => 'highlight'],
    ['label' => 'Hari Ini', 'icon' => 'today', 'value' => (int) ($kpi['today'] ?? 0), 'modifier' => ''],
    ['label' => 'Disetujui', 'icon' => 'check_circle', 'value' => (int) ($kpi['approved'] ?? 0), 'modifier' => 'approved'],
    ['label' => 'Revisi', 'icon' => 'edit_note', 'value' => (int) ($kpi['revision'] ?? 0), 'modifier' => (int) ($kpi['revision'] ?? 0) > 0 ? 'revision' : ''],
];

$monitorChips = [
    ['value' => 'all', 'href' => $buildMonitorUrl(null), 'label' => 'Semua'],
    ['value' => 'pending', 'href' => $buildMonitorUrl('pending'), 'label' => 'Pending'],
    ['value' => 'approved', 'href' => $buildMonitorUrl('approved'), 'label' => 'Disetujui'],
    ['value' => 'revision', 'href' => $buildMonitorUrl('revision'), 'label' => 'Revisi'],
];
?>

<?= $this->section('content') ?>
<?= ui_component('components/page_intro', [
    'title'    => 'Monitoring Tugas',
    'subtitle' => 'Periksa laporan anggota, tinjau lampiran bukti, dan tetapkan status verifikasi.',
]) ?>

<?= ui_component('components/kpi_grid', [
    'ariaLabel' => 'Ringkasan monitoring',
    'cards'     => $kpiCards,
]) ?>

<section class="filter-row" aria-label="Filter dan ekspor data">
    <?= ui_component('components/filter_chips', [
        'activeValue' => $statusFilter ?? 'all',
        'ariaLabel'   => 'Filter status monitoring',
        'chips'       => $monitorChips,
    ]) ?>

    <div class="toolbar-actions">
        <m-button
            id="open-filter-dialog"
            type="button"
            variant="outlined"
            icon='<span class="material-symbols-outlined" aria-hidden="true">tune</span>'
        >Filter Lanjutan<?= $advancedCount > 0 ? ' (' . esc((string) $advancedCount) . ')' : '' ?></m-button>

        <a
            class="btn-link btn-link--tonal"
            href="<?= esc(base_url('admin/monitor/export') . ($exportQuery !== '' ? '?' . $exportQuery : '')) ?>"
        >
            <span class="material-symbols-outlined" aria-hidden="true">download</span>
            <span>Export CSV</span>
        </a>
    </div>

    <?php if ($advancedCount > 0): ?>
        <div class="active-filter-pills" aria-label="Filter aktif">
            <?php if ($selectedMemberName !== null): ?>
                <span class="active-filter-pill">Anggota: <?= esc($selectedMemberName) ?></span>
            <?php endif; ?>
            <?php if ($dateFrom !== null || $dateTo !== null): ?>
                <span class="active-filter-pill">
                    Tanggal: <?= esc($dateFrom ?? 'Awal') ?> s/d <?= esc($dateTo ?? 'Akhir') ?>
                </span>
            <?php endif; ?>
            <a class="btn-link btn-link--text" href="<?= esc($resetAdvancedUrl) ?>">Reset Lanjutan</a>
        </div>
    <?php endif; ?>
</section>

<div id="tasks-content" data-tasks-content aria-live="polite">
<?php if ($tasks === []): ?>
    <?php if ($hasAnyFilter): ?>
        <?= ui_component('components/empty_state', [
            'icon'          => 'inbox',
            'title'         => 'Tidak ada tugas yang cocok dengan filter',
            'body'          => 'Ubah status, anggota, atau rentang tanggal untuk melihat laporan tugas lainnya.',
            'actionHref'    => base_url('admin/monitor'),
            'actionLabel'   => 'Reset Semua Filter',
            'actionVariant' => 'outlined',
        ]) ?>
    <?php else: ?>
        <?= ui_component('components/empty_state', [
            'icon'  => 'inbox',
            'title' => 'Belum ada tugas yang disetor anggota',
            'body'  => 'Laporan tugas dari anggota akan muncul di sini setelah dikirim.',
        ]) ?>
    <?php endif; ?>
<?php else: ?>
    <section class="task-list" aria-label="Daftar tugas anggota">
        <?php foreach ($tasks as $task): ?>
            <?= ui_component('components/task_card', ['task' => $task, 'mode' => 'admin']) ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>

<?= ui_component('admin/partials/filter_dialog', [
    'statusFilter'     => $statusFilter,
    'userFilter'       => $userFilter,
    'dateFrom'         => $dateFrom,
    'dateTo'           => $dateTo,
    'members'          => $members,
    'resetAdvancedUrl' => $resetAdvancedUrl,
]) ?>

<?= ui_component('admin/partials/verify_dialog', [
    'currentQuery' => $currentQuery ?? '',
]) ?>

<?= ui_component('components/delete_dialog', [
    'returnQuery' => $currentQuery ?? '',
]) ?>
<?= $this->endSection() ?>
