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

$hasAnyFilter = $statusFilter !== null || $userFilter !== null || $dateFrom !== null || $dateTo !== null;
$resetAdvancedUrl = base_url('admin/monitor') . ($statusFilter !== null ? '?status=' . urlencode($statusFilter) : '');
?>

<?= $this->section('content') ?>
<section class="page-intro">
    <h1 class="page-title">Monitoring Tugas</h1>
    <p class="page-subtitle">Periksa laporan anggota, tinjau lampiran bukti, dan tetapkan status verifikasi.</p>
</section>

<section class="kpi-grid" aria-label="Ringkasan monitoring">
    <div class="kpi-card kpi-card--highlight">
        <div class="kpi-card__top">
            <span class="kpi-card__label">Antrean Pending</span>
            <span class="material-symbols-outlined" aria-hidden="true">schedule</span>
        </div>
        <span class="kpi-card__value"><?= esc((string) ($kpi['pending'] ?? 0)) ?></span>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">Hari Ini</span>
            <span class="material-symbols-outlined" aria-hidden="true">today</span>
        </div>
        <span class="kpi-card__value"><?= esc((string) ($kpi['today'] ?? 0)) ?></span>
    </div>
    <div class="kpi-card kpi-card--approved">
        <div class="kpi-card__top">
            <span class="kpi-card__label">Disetujui</span>
            <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
        </div>
        <span class="kpi-card__value"><?= esc((string) ($kpi['approved'] ?? 0)) ?></span>
    </div>
    <div class="kpi-card <?= (int) ($kpi['revision'] ?? 0) > 0 ? 'kpi-card--revision' : '' ?>">
        <div class="kpi-card__top">
            <span class="kpi-card__label">Revisi</span>
            <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
        </div>
        <span class="kpi-card__value"><?= esc((string) ($kpi['revision'] ?? 0)) ?></span>
    </div>
</section>

<section class="filter-row" aria-label="Filter dan ekspor data">
    <div class="chips-scroll-wrap">
        <m-chips
            scrollable
            selection="single"
            selection-required
            value="<?= esc($statusFilter ?? 'all') ?>"
            data-filter-chips
            aria-label="Filter status monitoring"
        >
            <m-chip variant="filter" value="all" data-href="<?= esc($buildMonitorUrl(null), 'attr') ?>">Semua</m-chip>
            <m-chip variant="filter" value="pending" data-href="<?= esc($buildMonitorUrl('pending'), 'attr') ?>">Pending</m-chip>
            <m-chip variant="filter" value="approved" data-href="<?= esc($buildMonitorUrl('approved'), 'attr') ?>">Disetujui</m-chip>
            <m-chip variant="filter" value="revision" data-href="<?= esc($buildMonitorUrl('revision'), 'attr') ?>">Revisi</m-chip>
        </m-chips>
    </div>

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
    <section class="empty-state">
        <span class="material-symbols-outlined" aria-hidden="true">inbox</span>
        <?php if ($hasAnyFilter): ?>
            <h2 class="empty-state__title">Tidak ada tugas yang cocok dengan filter</h2>
            <p class="empty-state__body">Ubah status, anggota, atau rentang tanggal untuk melihat laporan tugas lainnya.</p>
            <a class="btn-link btn-link--outlined" href="<?= base_url('admin/monitor') ?>">Reset Semua Filter</a>
        <?php else: ?>
            <h2 class="empty-state__title">Belum ada tugas yang disetor anggota</h2>
            <p class="empty-state__body">Laporan tugas dari anggota akan muncul di sini setelah dikirim.</p>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="task-list" aria-label="Daftar tugas anggota">
        <?php foreach ($tasks as $task): ?>
            <?php
            $meta    = task_status_meta((string) $task['status']);
            $hasFile = ! empty($task['attachment_path']);
            $fileUrl = $hasFile ? base_url('files/task/' . $task['id']) : '';
            $completedLabel = format_id_datetime($task['completed_at']);
            ?>
            <m-card
                variant="filled"
                full-width
                actions-align="end"
                class="task-card"
                headline="<?= esc($task['title']) ?>"
                subhead="<?= esc($task['member_name']) ?> | <?= esc($completedLabel) ?>"
            >
                <span slot="avatar" class="avatar-initials" aria-hidden="true"><?= esc(user_initials((string) $task['member_name'])) ?></span>

                <span slot="header-action" class="status-pill status-pill--<?= esc($meta['modifier']) ?>">
                    <span class="material-symbols-outlined" aria-hidden="true"><?= esc($meta['icon']) ?></span>
                    <span><?= esc($meta['label']) ?></span>
                </span>

                <div class="task-card__body">
                    <p class="task-card__desc"><?= nl2br(esc($task['description'])) ?></p>

                    <?php if ($hasFile): ?>
                        <div>
                            <a
                                class="attachment-link"
                                href="<?= esc($fileUrl) ?>"
                                target="_blank"
                                rel="noopener"
                            >
                                <span class="material-symbols-outlined" aria-hidden="true"><?= str_starts_with((string) $task['attachment_mime'], 'image/') ? 'image' : 'picture_as_pdf' ?></span>
                                <span><?= esc($task['attachment_name'] ?? 'Lihat lampiran') ?></span>
                            </a>
                        </div>
                    <?php endif; ?>

                    <?php if (! empty($task['admin_note'])): ?>
                        <div class="admin-note-box">
                            <span class="admin-note-box__title">
                                <span class="material-symbols-outlined" aria-hidden="true">comment</span>
                                <span>Catatan Verifikasi</span>
                            </span>
                            <span><?= nl2br(esc($task['admin_note'])) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div slot="actions" class="card-action-group">
                    <m-button
                        type="button"
                        variant="tonal"
                        data-open-verify
                        data-action="<?= esc(base_url('admin/monitor/verify/' . $task['id']), 'attr') ?>"
                        data-title="<?= esc($task['title'], 'attr') ?>"
                        data-member="<?= esc($task['member_name'], 'attr') ?>"
                        data-completed="<?= esc($completedLabel, 'attr') ?>"
                        data-desc="<?= esc($task['description'], 'attr') ?>"
                        data-status="<?= esc($task['status'], 'attr') ?>"
                        data-note="<?= esc((string) ($task['admin_note'] ?? ''), 'attr') ?>"
                        data-file-url="<?= esc($fileUrl, 'attr') ?>"
                        data-file-name="<?= esc((string) ($task['attachment_name'] ?? ''), 'attr') ?>"
                        data-file-mime="<?= esc((string) ($task['attachment_mime'] ?? ''), 'attr') ?>"
                    >Periksa &amp; Verifikasi</m-button>
                </div>
            </m-card>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>

<m-dialog id="filter-dialog" headline="Filter Lanjutan" divider>
    <form id="filter-form" method="get" action="<?= base_url('admin/monitor') ?>" class="dialog-stack">
        <?php if ($statusFilter !== null): ?>
            <input type="hidden" name="status" value="<?= esc($statusFilter) ?>">
        <?php endif; ?>

        <input type="hidden" name="user_id" data-sync-for="user_id" value="<?= esc((string) ($userFilter ?? '')) ?>">

        <m-select
            variant="outlined"
            label="Anggota"
            data-member-select
            value="<?= esc((string) ($userFilter ?? '')) ?>"
        >
            <m-select-option value="">Semua Anggota</m-select-option>
            <?php foreach ($members as $member): ?>
                <m-select-option value="<?= esc((string) $member['id']) ?>"><?= esc($member['name']) ?></m-select-option>
            <?php endforeach; ?>
        </m-select>

        <div class="date-range-grid">
            <div class="field-group">
                <label class="field-label" for="filter_date_from">Dari Tanggal</label>
                <input id="filter_date_from" name="date_from" type="date" class="native-input" value="<?= esc((string) ($dateFrom ?? '')) ?>">
            </div>

            <div class="field-group">
                <label class="field-label" for="filter_date_to">Sampai Tanggal</label>
                <input id="filter_date_to" name="date_to" type="date" class="native-input" value="<?= esc((string) ($dateTo ?? '')) ?>">
            </div>
        </div>
    </form>

    <a slot="actions" class="btn-link btn-link--text" href="<?= esc($resetAdvancedUrl) ?>">Reset</a>
    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="filter-form">Terapkan</m-button>
</m-dialog>

<m-dialog id="verify-dialog" headline="Verifikasi Tugas" divider>
    <div class="dialog-stack">
        <div class="dialog-meta-box">
            <span class="dialog-section-label">Ringkasan Laporan</span>
            <h2 id="verify-task-title" class="dialog-meta-title"></h2>
            <p class="dialog-meta-sub">
                Oleh <strong id="verify-task-member"></strong> | Selesai: <span id="verify-task-date"></span>
            </p>
            <p id="verify-task-desc" class="dialog-meta-desc"></p>
        </div>

        <div id="verify-attachment-wrap" class="attachment-preview" hidden>
            <span class="dialog-section-label">Lampiran Bukti</span>
            <div id="verify-image-frame" class="attachment-preview__frame" hidden>
                <img id="verify-image-preview" class="attachment-preview__img" width="480" height="300" alt="Pratinjau lampiran">
                <p id="verify-image-error" class="field-error" hidden>Pratinjau gambar tidak dapat dimuat. Buka tautan di bawah ini.</p>
            </div>
            <a id="verify-file-link" class="attachment-link" href="#" target="_blank" rel="noopener">
                <span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>
                <span id="verify-file-label">Buka lampiran</span>
            </a>
        </div>

        <form id="verify-form" method="post" action="" class="stack-form" data-loading-form novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="return_query" value="<?= esc($currentQuery ?? '') ?>">

            <div class="field-group">
                <span class="field-label">Keputusan Verifikasi</span>
                <m-radios name="status" direction="horizontal" value="approved" aria-label="Keputusan verifikasi" required>
                    <m-radio value="approved">Disetujui</m-radio>
                    <m-radio value="revision">Perlu Revisi</m-radio>
                </m-radios>
            </div>

            <m-text-field
                variant="outlined"
                name="admin_note"
                type="multiline"
                label="Catatan Pengurus"
                supporting-text="Opsional untuk tugas disetujui."
            ></m-text-field>

            <div id="verify-client-error" class="alert-banner alert-banner--error" role="alert" hidden>
                <span class="material-symbols-outlined" aria-hidden="true">error</span>
                <span id="verify-client-error-text"></span>
            </div>

            <div>
                <m-progress class="form-loading-bar" indeterminate hidden aria-label="Menyimpan verifikasi"></m-progress>
                <p class="form-loading-status" hidden>Menyimpan hasil verifikasi...</p>
            </div>
        </form>
    </div>

    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="verify-form">Simpan Verifikasi</m-button>
</m-dialog>
<?= $this->endSection() ?>
