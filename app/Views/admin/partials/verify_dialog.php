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
            <input type="hidden" name="return_query" value="<?= esc((string) ($currentQuery ?? '')) ?>">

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

            <?= ui_component('components/alert_banner', [
                'id'      => 'verify-client-error',
                'textId'  => 'verify-client-error-text',
                'variant' => 'error',
                'icon'    => 'error',
                'role'    => 'alert',
                'hidden'  => true,
                'message' => '',
            ]) ?>

            <?= ui_component('components/form_loading', [
                'ariaLabel'  => 'Menyimpan verifikasi',
                'statusText' => 'Menyimpan hasil verifikasi...',
            ]) ?>
        </form>
    </div>

    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="verify-form">Simpan Verifikasi</m-button>
</m-dialog>
