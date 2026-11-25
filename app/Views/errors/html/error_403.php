<?= $this->extend('layouts/main') ?>

<?php
$session = session();
$isAuth  = $session->get('is_logged_in') === true;
$backUrl = $isAuth
    ? ($session->get('role') === 'admin' ? base_url('admin/monitor') : base_url('tasks'))
    : base_url('login');
?>

<?= $this->section('content') ?>
<?= ui_component('components/empty_state', [
    'icon'          => 'lock',
    'headingTag'    => 'h1',
    'role'          => 'alert',
    'title'         => 'Akses Ditolak (403)',
    'body'          => 'Anda tidak memiliki izin untuk membuka halaman atau berkas ini.',
    'actionHref'    => $backUrl,
    'actionLabel'   => 'Kembali ke Halaman Utama',
    'actionVariant' => 'filled',
]) ?>
<?= $this->endSection() ?>
