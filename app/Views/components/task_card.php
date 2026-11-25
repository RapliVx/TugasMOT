<?php
$mode           = ($mode ?? 'user') === 'admin' ? 'admin' : 'user';
$meta           = task_status_meta((string) ($task['status'] ?? 'pending'));
$hasFile        = ! empty($task['attachment_path']);
$fileUrl        = $hasFile ? base_url('files/task/' . $task['id']) : '';
$completedLabel = format_id_datetime($task['completed_at'] ?? null);

$subhead = $mode === 'admin'
    ? (string) ($task['member_name'] ?? '') . ' | ' . $completedLabel
    : 'Selesai: ' . $completedLabel;

$canEdit   = $mode === 'user' && in_array($task['status'], ['pending', 'revision'], true);
$canDelete = $mode === 'user' && $task['status'] === 'pending';
?>
<m-card
    variant="filled"
    full-width
    actions-align="end"
    class="task-card"
    headline="<?= esc((string) ($task['title'] ?? ''), 'attr') ?>"
    subhead="<?= esc($subhead, 'attr') ?>"
>
    <?php if ($mode === 'admin'): ?>
        <span slot="avatar" class="avatar-initials" aria-hidden="true"><?= esc(user_initials((string) ($task['member_name'] ?? ''))) ?></span>
    <?php endif; ?>

    <span slot="header-action" class="status-pill status-pill--<?= esc($meta['modifier'], 'attr') ?>">
        <span class="material-symbols-outlined" aria-hidden="true"><?= esc($meta['icon']) ?></span>
        <span><?= esc($meta['label']) ?></span>
    </span>

    <div class="task-card__body">
        <p class="task-card__desc"><?= nl2br(esc((string) ($task['description'] ?? ''))) ?></p>

        <?php if ($hasFile): ?>
            <div>
                <?= ui_component('components/attachment_link', [
                    'url'   => $fileUrl,
                    'label' => (string) ($task['attachment_name'] ?? 'Lihat lampiran'),
                    'mime'  => (string) ($task['attachment_mime'] ?? ''),
                ]) ?>
            </div>
        <?php endif; ?>

        <?php if (! empty($task['admin_note'])): ?>
            <?= ui_component('components/admin_note_box', [
                'note'         => (string) $task['admin_note'],
                'title'        => $mode === 'admin' ? 'Catatan Verifikasi' : 'Catatan Pengurus',
                'verifierName' => $mode === 'user' ? (string) ($task['verifier_name'] ?? '') : '',
            ]) ?>
        <?php endif; ?>
    </div>

    <?php if ($mode === 'admin'): ?>
        <div slot="actions" class="card-action-group">
            <m-button
                type="button"
                variant="tonal"
                data-open-verify
                data-action="<?= esc(base_url('admin/monitor/verify/' . $task['id']), 'attr') ?>"
                data-title="<?= esc((string) $task['title'], 'attr') ?>"
                data-member="<?= esc((string) $task['member_name'], 'attr') ?>"
                data-completed="<?= esc($completedLabel, 'attr') ?>"
                data-desc="<?= esc((string) $task['description'], 'attr') ?>"
                data-status="<?= esc((string) $task['status'], 'attr') ?>"
                data-note="<?= esc((string) ($task['admin_note'] ?? ''), 'attr') ?>"
                data-file-url="<?= esc($fileUrl, 'attr') ?>"
                data-file-name="<?= esc((string) ($task['attachment_name'] ?? ''), 'attr') ?>"
                data-file-mime="<?= esc((string) ($task['attachment_mime'] ?? ''), 'attr') ?>"
            >Verifikasi</m-button>
            <m-button
                type="button"
                variant="tonal"
                class="card-action-group__danger"
                data-open-delete
                data-action="<?= esc(base_url('admin/monitor/delete/' . $task['id']), 'attr') ?>"
                data-title="<?= esc((string) $task['title'], 'attr') ?>"
            >Hapus</m-button>
        </div>
    <?php elseif ($canEdit || $canDelete): ?>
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
                    data-title="<?= esc((string) $task['title'], 'attr') ?>"
                >Hapus</m-button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</m-card>
