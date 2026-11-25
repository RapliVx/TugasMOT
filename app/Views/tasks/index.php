<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<section class="page-intro">
    <h1 class="page-title">Tugas Saya</h1>
    <p class="page-subtitle">Ringkasan laporan yang Anda setor beserta status verifikasi pengurus.</p>
</section>

<section class="status-strip" aria-label="Ringkasan status tugas">
    <a class="status-tile status-tile--pending" href="<?= base_url('tasks?status=pending') ?>">
        <span class="status-tile__value"><?= esc((string) ($summary['pending'] ?? 0)) ?></span>
        <span class="status-tile__label">Pending</span>
    </a>
    <a class="status-tile status-tile--approved" href="<?= base_url('tasks?status=approved') ?>">
        <span class="status-tile__value"><?= esc((string) ($summary['approved'] ?? 0)) ?></span>
        <span class="status-tile__label">Disetujui</span>
    </a>
    <a class="status-tile <?= (int) ($summary['revision'] ?? 0) > 0 ? 'status-tile--attention' : '' ?>" href="<?= base_url('tasks?status=revision') ?>">
        <span class="status-tile__value"><?= esc((string) ($summary['revision'] ?? 0)) ?></span>
        <span class="status-tile__label">Perlu Revisi</span>
    </a>
</section>

<section class="filter-row" aria-label="Filter status">
    <div class="chips-scroll-wrap">
        <m-chips
            scrollable
            selection="single"
            selection-required
            value="<?= esc($activeStatus) ?>"
            data-filter-chips
            aria-label="Filter status tugas"
        >
            <m-chip variant="filter" value="all" data-href="<?= base_url('tasks') ?>">Semua (<?= esc((string) ($summary['all'] ?? 0)) ?>)</m-chip>
            <m-chip variant="filter" value="pending" data-href="<?= base_url('tasks?status=pending') ?>">Pending (<?= esc((string) ($summary['pending'] ?? 0)) ?>)</m-chip>
            <m-chip variant="filter" value="approved" data-href="<?= base_url('tasks?status=approved') ?>">Disetujui (<?= esc((string) ($summary['approved'] ?? 0)) ?>)</m-chip>
            <m-chip variant="filter" value="revision" data-href="<?= base_url('tasks?status=revision') ?>">Revisi (<?= esc((string) ($summary['revision'] ?? 0)) ?>)</m-chip>
        </m-chips>
    </div>
</section>

<div id="tasks-content" data-tasks-content aria-live="polite">
<?php if ($tasks === []): ?>
    <section class="empty-state">
        <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
        <?php if (($summary['all'] ?? 0) === 0): ?>
            <h2 class="empty-state__title">Belum ada tugas yang disetor</h2>
            <p class="empty-state__body">Mulai catat pekerjaan yang sudah selesai beserta lampiran buktinya agar dapat diperiksa pengurus.</p>
            <a class="btn-link btn-link--filled" href="<?= base_url('tasks/create') ?>">Setor Tugas Pertama</a>
        <?php else: ?>
            <h2 class="empty-state__title">Tidak ada tugas pada status ini</h2>
            <p class="empty-state__body">Belum ada laporan tugas dengan status yang sedang dipilih.</p>
            <a class="btn-link btn-link--outlined" href="<?= base_url('tasks') ?>">Tampilkan Semua Tugas</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="task-list" aria-label="Daftar tugas saya">
        <?php foreach ($tasks as $task): ?>
            <?php
            $meta       = task_status_meta((string) $task['status']);
            $canEdit    = in_array($task['status'], ['pending', 'revision'], true);
            $canDelete  = $task['status'] === 'pending';
            $hasFile    = ! empty($task['attachment_path']);
            ?>
            <m-card
                variant="filled"
                full-width
                actions-align="end"
                class="task-card"
                headline="<?= esc($task['title']) ?>"
                subhead="Selesai: <?= esc(format_id_datetime($task['completed_at'])) ?>"
            >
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
                                href="<?= esc(base_url('files/task/' . $task['id'])) ?>"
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
                                <span>Catatan Pengurus<?= ! empty($task['verifier_name']) ? ' (' . esc($task['verifier_name']) . ')' : '' ?></span>
                            </span>
                            <span><?= nl2br(esc($task['admin_note'])) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($canEdit || $canDelete): ?>
                    <div slot="actions" class="card-action-group">
                        <?php if ($canEdit): ?>
                            <a class="btn-link btn-link--tonal" href="<?= esc(base_url('tasks/edit/' . $task['id'])) ?>">
                                <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                                <span><?= $task['status'] === 'revision' ? 'Perbaiki Tugas' : 'Ubah' ?></span>
                            </a>
                        <?php endif; ?>

                        <?php if ($canDelete): ?>
                            <m-button
                                type="button"
                                variant="tonal"
                                class="card-action-group__danger"
                                data-open-delete
                                data-action="<?= esc(base_url('tasks/delete/' . $task['id']), 'attr') ?>"
                                data-title="<?= esc($task['title'], 'attr') ?>"
                            >Hapus</m-button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </m-card>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>

<m-dialog id="delete-dialog" headline="Hapus laporan tugas?" divider>
    <form id="delete-form" method="post" action="" class="dialog-stack" data-loading-form>
        <?= csrf_field() ?>
        <div class="alert-banner alert-banner--error" role="status">
            <span class="material-symbols-outlined" aria-hidden="true">warning</span>
            <span>Laporan <strong id="delete-task-title"></strong> beserta berkas lampirannya akan dihapus permanen dan tidak dapat dipulihkan.</span>
        </div>
        <m-progress class="form-loading-bar" indeterminate hidden aria-label="Sedang menghapus tugas"></m-progress>
        <p class="form-loading-status" hidden>Menghapus laporan tugas...</p>
    </form>
    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="delete-form">Hapus Permanen</m-button>
</m-dialog>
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
