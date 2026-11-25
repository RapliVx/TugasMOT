<?php
$navItems = ($role ?? '') === 'admin'
    ? [
        [
            'value'        => 'monitor',
            'href'         => base_url('admin/monitor'),
            'icon'         => 'fact_check',
            'selectedIcon' => 'fact_check',
            'label'        => 'Monitoring',
        ],
        [
            'value' => 'export',
            'href'  => base_url('admin/monitor/export') . ($exportQs ?? ''),
            'icon'  => 'download',
            'label' => 'Export',
        ],
        [
            'value'        => 'profile',
            'href'         => base_url('profile'),
            'icon'         => 'person',
            'selectedIcon' => 'person',
            'label'        => 'Profil',
        ],
    ]
    : [
        [
            'value'        => 'tasks',
            'href'         => base_url('tasks'),
            'icon'         => 'task_alt',
            'selectedIcon' => 'task_alt',
            'label'        => 'Tugas Saya',
        ],
        [
            'value'        => 'create',
            'href'         => base_url('tasks/create'),
            'icon'         => 'add_circle',
            'selectedIcon' => 'add_circle',
            'label'        => 'Setor Tugas',
        ],
        [
            'value'        => 'profile',
            'href'         => base_url('profile'),
            'icon'         => 'person',
            'selectedIcon' => 'person',
            'label'        => 'Profil',
        ],
    ];
?>
<nav class="app-bottom-nav" aria-label="Navigasi utama">
    <m-navigation-bar value="<?= esc($activeNav ?? '') ?>" item-layout="vertical" aria-label="Navigasi utama">
        <?php foreach ($navItems as $item): ?>
            <m-navigation-bar-item
                value="<?= esc($item['value']) ?>"
                href="<?= esc($item['href']) ?>"
                icon='<span class="material-symbols-outlined" aria-hidden="true"><?= esc($item['icon']) ?></span>'
                <?php if (! empty($item['selectedIcon'])): ?>
                    selected-icon='<span class="material-symbols-outlined" aria-hidden="true"><?= esc($item['selectedIcon']) ?></span>'
                <?php endif; ?>
            ><?= esc($item['label']) ?></m-navigation-bar-item>
        <?php endforeach; ?>
    </m-navigation-bar>
</nav>
