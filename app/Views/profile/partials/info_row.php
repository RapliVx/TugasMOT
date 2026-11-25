<div class="profile-info-row profile-info-row--<?= esc((string) ($modifier ?? 'default'), 'attr') ?>">
    <span class="profile-info-row__icon">
        <span class="material-symbols-outlined" aria-hidden="true"><?= esc((string) ($icon ?? 'info')) ?></span>
    </span>
    <div class="profile-info-row__text">
        <span class="profile-info-row__label"><?= esc((string) ($label ?? '')) ?></span>
        <span class="profile-info-row__value"><?= esc((string) ($value ?? '-')) ?></span>
    </div>
</div>
