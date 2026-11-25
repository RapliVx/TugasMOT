<header class="app-topbar">
    <m-top-app-bar type="small" no-scroll aria-label="Bilah aplikasi">
        <a class="app-topbar__wordmark" href="<?= esc($homePath) ?>">
            <span>TugasMOT</span>
            <?php if ($isAuth && isset($pageTitle) && $pageTitle !== ''): ?>
                <span class="app-topbar__page"><?= esc($pageTitle) ?></span>
            <?php endif; ?>
        </a>

        <div slot="trailing" class="topbar-actions">
            <m-icon-button
                id="theme-toggle"
                data-theme-toggle
                aria-label="Beralih ke mode gelap"
                aria-pressed="false"
                icon='<span class="material-symbols-outlined" aria-hidden="true">dark_mode</span>'
            ></m-icon-button>

            <?php if ($isAuth): ?>
                <form method="post" action="<?= base_url('logout') ?>" class="inline-post-form">
                    <?= csrf_field() ?>
                    <m-icon-button
                        type="submit"
                        aria-label="Keluar dari akun"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">logout</span>'
                    ></m-icon-button>
                </form>
            <?php endif; ?>
        </div>
    </m-top-app-bar>
</header>
