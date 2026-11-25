<?= $this->extend('layouts/main') ?>

<?php
$isEdit     = ($mode ?? 'create') === 'edit' && is_array($task ?? null);
$formAction = $isEdit ? base_url('tasks/update/' . $task['id']) : base_url('tasks/store');
$errors     = session()->getFlashdata('validationErrors');
$errors     = is_array($errors) ? $errors : [];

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
<?= ui_component('components/page_intro', [
    'title'    => $isEdit ? 'Perbarui Laporan Tugas' : 'Setor Laporan Tugas',
    'subtitle' => $isEdit
        ? 'Perbaiki rincian tugas Anda agar dapat diperiksa ulang oleh pengurus.'
        : 'Isi rincian pekerjaan yang telah diselesaikan beserta lampiran bukti jika ada.',
]) ?>

<?php if ($isEdit && ($task['status'] ?? '') === 'revision'): ?>
    <?php
    $revisionHtml = '<strong>Status saat ini: Perlu Revisi.</strong>';
    if (! empty($task['admin_note'])) {
        $revisionHtml .= '<div>Catatan pengurus: ' . esc((string) $task['admin_note']) . '</div>';
    }
    $revisionHtml .= '<div>Setelah disimpan, status akan kembali menjadi Pending untuk diverifikasi ulang.</div>';
    ?>
    <?= ui_component('components/alert_banner', [
        'variant' => 'warning',
        'icon'    => 'edit_note',
        'role'    => 'status',
        'html'    => $revisionHtml,
    ]) ?>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <?php
    $errorItems = '';
    foreach ($errors as $msg) {
        $errorItems .= '<li>' . esc((string) $msg) . '</li>';
    }
    $errorsHtml = '<strong>Periksa kembali isian formulir:</strong><ul class="alert-banner__list">' . $errorItems . '</ul>';
    ?>
    <?= ui_component('components/alert_banner', [
        'variant' => 'error',
        'icon'    => 'error',
        'role'    => 'alert',
        'html'    => $errorsHtml,
    ]) ?>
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
            <?= ui_component('components/attachment_link', [
                'url'   => base_url('files/task/' . $task['id']),
                'label' => 'Lampiran saat ini: ' . (string) ($task['attachment_name'] ?? 'Lihat berkas'),
                'icon'  => 'attach_file',
            ]) ?>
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

    <?= ui_component('components/alert_banner', [
        'id'      => 'task-client-error',
        'textId'  => 'task-client-error-text',
        'variant' => 'error',
        'icon'    => 'error',
        'role'    => 'alert',
        'hidden'  => true,
        'message' => '',
    ]) ?>

    <?= ui_component('components/form_loading', [
        'ariaLabel'  => 'Sedang mengunggah laporan',
        'statusText' => 'Menyimpan laporan tugas...',
    ]) ?>

    <div class="form-actions">
        <a class="btn-link btn-link--text" href="<?= base_url('tasks') ?>">Batal</a>
        <m-button type="button" variant="filled" data-submit-form="task-form"><?= $isEdit ? 'Simpan Perubahan' : 'Kirim Laporan Tugas' ?></m-button>
    </div>
</form>
</div>
<?= $this->endSection() ?>
