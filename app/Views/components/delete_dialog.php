<m-dialog id="delete-dialog" headline="Hapus laporan tugas?" divider>
    <form id="delete-form" method="post" action="" class="dialog-stack" data-loading-form>
        <?= csrf_field() ?>
        <?php if (isset($returnQuery)): ?>
            <input type="hidden" name="return_query" value="<?= esc((string) $returnQuery) ?>">
        <?php endif; ?>
        <?= ui_component('components/alert_banner', [
            'variant' => 'error',
            'icon'    => 'warning',
            'role'    => 'status',
            'html'    => '<span>Laporan <strong id="delete-task-title"></strong> beserta berkas lampirannya akan dihapus permanen dan tidak dapat dipulihkan.</span>',
        ]) ?>
        <?= ui_component('components/form_loading', [
            'ariaLabel'  => 'Sedang menghapus tugas',
            'statusText' => 'Menghapus laporan tugas...',
            'wrapped'    => false,
        ]) ?>
    </form>
    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="delete-form">Hapus Permanen</m-button>
</m-dialog>
