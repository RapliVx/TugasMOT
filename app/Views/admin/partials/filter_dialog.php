<m-dialog id="filter-dialog" headline="Filter Lanjutan" divider>
    <form id="filter-form" method="get" action="<?= base_url('admin/monitor') ?>" class="dialog-stack">
        <?php if (($statusFilter ?? null) !== null): ?>
            <input type="hidden" name="status" value="<?= esc((string) $statusFilter) ?>">
        <?php endif; ?>

        <input type="hidden" name="user_id" data-sync-for="user_id" value="<?= esc((string) ($userFilter ?? '')) ?>">

        <m-select
            variant="outlined"
            label="Anggota"
            data-member-select
            value="<?= esc((string) ($userFilter ?? ''), 'attr') ?>"
        >
            <m-select-option value="">Semua Anggota</m-select-option>
            <?php foreach ($members as $member): ?>
                <m-select-option value="<?= esc((string) $member['id'], 'attr') ?>"><?= esc((string) $member['name']) ?></m-select-option>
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

    <a slot="actions" class="btn-link btn-link--text" href="<?= esc((string) $resetAdvancedUrl) ?>">Reset</a>
    <m-button slot="actions" type="button" variant="text" data-close-dialog>Batal</m-button>
    <m-button slot="actions" type="button" variant="filled" data-submit-form="filter-form">Terapkan</m-button>
</m-dialog>
