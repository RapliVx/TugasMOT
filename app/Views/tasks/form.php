<?= $this->extend('layouts/main') ?>

<?php
$isEdit      = ($mode ?? 'create') === 'edit' && is_array($task ?? null);
$formAction  = $isEdit ? base_url('tasks/update/' . $task['id']) : base_url('tasks/store');
$errors      = session()->getFlashdata('validationErrors');
$errors      = is_array($errors) ? $errors : [];

$titleValue = (string) (old('title') ?? ($task['title'] ?? ''));
$descValue  = (string) (old('description') ?? ($task['description'] ?? ''));

$defaultDate = $isEdit && ! empty($task['completed_at'])
    ? date('Y-m-d\TH:i', strtotime((string) $task['completed_at']))
    : date('Y-m-d\TH:i');
$completedValue = (string) (old('completed_at') ?? $defaultDate);
if ($completedValue !== '' && strlen($completedValue) === 19 && str_contains($completedValue, ' ')) {
    $completedValue = str_replace(' ', 'T', substr($completedValue, 0, 16));
}
?>

<?= $this->section('content') ?>
<section class="page-intro">
    <h1 class="page-title"><?= $isEdit ? 'Perbarui Laporan Tugas' : 'Setor Laporan Tugas' ?></h1>
    <p class="page-subtitle">
        <?= $isEdit
            ? 'Perbaiki rincian tugas Anda agar dapat diperiksa ulang oleh pengurus.'
            : 'Isi rincian pekerjaan yang telah diselesaikan beserta lampiran bukti jika ada.' ?>
    </p>
</section>

<?php if ($isEdit && ($task['status'] ?? '') === 'revision'): ?>
    <div class="alert-banner alert-banner--warning" role="status">
        <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
        <div>
            <strong>Status saat ini: Perlu Revisi.</strong>
            <?php if (! empty($task['admin_note'])): ?>
                <div>Catatan pengurus: <?= esc($task['admin_note']) ?></div>
            <?php endif; ?>
            <div>Setelah disimpan, status akan kembali menjadi Pending untuk diverifikasi ulang.</div>
        </div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert-banner alert-banner--error" role="alert">
        <span class="material-symbols-outlined" aria-hidden="true">error</span>
        <div>
            <strong>Periksa kembali isian formulir:</strong>
            <ul class="alert-banner__list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= esc($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="form-surface">
<form id="task-form" method="post" action="<?= esc($formAction) ?>" enctype="multipart/form-data" class="stack-form" data-loading-form novalidate>
    <?= csrf_field() ?>

    <m-text-field
        variant="outlined"
        name="title"
        label="Judul Tugas"
        maxlength="150"
        value="<?= esc($titleValue) ?>"
        <?= isset($errors['title']) ? 'error supporting-text="' . esc($errors['title'], 'attr') . '"' : 'supporting-text="Ringkas dan jelas, maksimal 150 karakter."' ?>
        required
    ></m-text-field>

    <m-text-field
        variant="outlined"
        name="description"
        type="multiline"
        label="Deskripsi Pekerjaan"
        value="<?= esc($descValue) ?>"
        <?= isset($errors['description']) ? 'error supporting-text="' . esc($errors['description'], 'attr') . '"' : 'supporting-text="Jelaskan hasil pekerjaan dan bagian yang telah diselesaikan."' ?>
        required
    ></m-text-field>

    <div class="field-group">
        <label class="field-label" for="completed_at">
            <span class="material-symbols-outlined" aria-hidden="true">event</span>
            <span>Waktu Selesai Dikerjakan</span>
        </label>
        <input
            id="completed_at"
            name="completed_at"
            type="datetime-local"
            class="native-input native-input--datetime"
            value="<?= esc($completedValue) ?>"
            required
        >
        <?php if (isset($errors['completed_at'])): ?>
            <p class="field-error"><?= esc($errors['completed_at']) ?></p>
        <?php endif; ?>
    </div>

    <div class="field-group">
        <label class="field-label" for="attachment">
            <span class="material-symbols-outlined" aria-hidden="true">attach_file</span>
            <span>Lampiran Bukti (Opsional)</span>
        </label>
        <?php if ($isEdit && ! empty($task['attachment_path'])): ?>
            <a
                class="attachment-link"
                href="<?= esc(base_url('files/task/' . $task['id'])) ?>"
                target="_blank"
                rel="noopener"
            >
                <span class="material-symbols-outlined" aria-hidden="true">attach_file</span>
                <span>Lampiran saat ini: <?= esc($task['attachment_name'] ?? 'Lihat berkas') ?></span>
            </a>
        <?php endif; ?>
        <input
            id="attachment"
            name="attachment"
            type="file"
            accept=".jpg,.jpeg,.png,.webp,.pdf"
            class="native-input native-input--file"
        >
        <p class="field-hint">Format yang diterima: JPG, PNG, WebP, atau PDF maksimal 5 MB.</p>
        <?php if (isset($errors['attachment'])): ?>
            <p class="field-error"><?= esc($errors['attachment']) ?></p>
        <?php endif; ?>
    </div>

    <div id="task-client-error" class="alert-banner alert-banner--error" role="alert" hidden>
        <span class="material-symbols-outlined" aria-hidden="true">error</span>
        <span id="task-client-error-text"></span>
    </div>

    <div>
        <m-progress class="form-loading-bar" indeterminate hidden aria-label="Sedang mengunggah laporan"></m-progress>
        <p class="form-loading-status" hidden>Menyimpan laporan tugas...</p>
    </div>

    <div class="form-actions">
        <a class="btn-link btn-link--text" href="<?= base_url('tasks') ?>">Batal</a>
        <m-button type="button" variant="filled" data-submit-form="task-form"><?= $isEdit ? 'Simpan Perubahan' : 'Kirim Laporan Tugas' ?></m-button>
    </div>
</form>
</div>
<?= $this->endSection() ?>
