<?= $this->extend('layouts/main') ?>

<?php
$session = session();
$isAuth  = $session->get('is_logged_in') === true;
$backUrl = $isAuth
    ? ($session->get('role') === 'admin' ? base_url('admin/monitor') : base_url('tasks'))
    : base_url('login');
?>

<?= $this->section('content') ?>
<section class="empty-state" role="alert">
    <span class="material-symbols-outlined" aria-hidden="true">lock</span>
    <h1 class="empty-state__title">Akses Ditolak (403)</h1>
    <p class="empty-state__body">Anda tidak memiliki izin untuk membuka halaman atau berkas ini.</p>
    <a class="btn-link btn-link--filled" href="<?= esc($backUrl) ?>">Kembali ke Halaman Utama</a>
</section>
<?= $this->endSection() ?>
