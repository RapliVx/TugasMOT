# TugasMOT

Aplikasi web pelaporan dan verifikasi tugas berbasis mobile-first (`480px` app shell) yang responsif penuh pada desktop (`>= 840px`), dibangun dengan arsitektur **Frontend HTML Modular + Backend PHP JSON API**.

## Fitur Utama

- **Autentikasi Multi-Identifier**: Login menggunakan email, username, atau nama akun, lengkap dengan proteksi CSRF dan rate limiting.
- **Peran Anggota (`user`)**:
  - Ringkasan status tugas (`Pending`, `Disetujui`, `Perlu Revisi`) yang dapat diklik sebagai pintasan filter.
  - Setor laporan tugas baru beserta lampiran bukti opsional (`JPG`, `PNG`, `WebP`, atau `PDF` maksimal `5 MB`).
  - Perbarui atau hapus laporan berstatus `pending`, serta perbaiki laporan berstatus `revision` (termasuk opsi mengganti atau menghapus lampiran).
- **Peran Pengurus (`admin`)**:
  - Dashboard KPI (`Antrean Pending`, `Hari Ini`, `Disetujui`, `Revisi`) yang berfungsi sebagai pintasan filter.
  - Filter status, anggota, dan rentang tanggal, serta pratinjau lampiran bukti di modal verifikasi.
  - Verifikasi tugas (`Disetujui` / `Perlu Revisi` dengan catatan wajib), penghapusan tugas, dan **Ekspor CSV** dengan proteksi formula injection.

## Tech Stack

- **Backend**: PHP 8.3, CodeIgniter 4 (`^4.7`), MariaDB 11.
- **Frontend**: Modular HTML5 `<template>`, Material 3 Web Components (`material` `^3.15.1`, tema `ocean` mode terang & gelap), native CSS & ES modules tanpa build step wajib.
- **Container**: Docker (`tugasmot-app` & `tugasmot-db`).

## Menjalankan Proyek (Docker)

1. Salin `.env.example` menjadi `.env` (otomatis dilakukan oleh `docker-entrypoint.sh`).
2. Jalankan container `db` dan `app` sesuai `docker-compose.yml`.
3. Jalankan migrasi dan seeder database di dalam container aplikasi:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate && php spark db:seed DatabaseSeeder"
```

4. Buka aplikasi di `http://localhost:8080`.

## Akun Uji Coba (`DatabaseSeeder`)

- **Pengurus (`admin`)**: username `admin` / email `admin@tugasmot.local` / sandi `admin123`
- **Anggota 1 (`user`)**: username `anggota1` / email `anggota1@tugasmot.local` / sandi `user123`
- **Anggota 2 (`user`)**: username `anggota2` / email `anggota2@tugasmot.local` / sandi `user123`

## Struktur Frontend

```text
public/
├── app.html                  # Shell aplikasi
├── modules/                  # HTML dan JavaScript per halaman
│   ├── login/
│   ├── tasks/
│   ├── task-form/
│   ├── admin-monitor/
│   ├── profile/
│   └── error/
│       ├── page.html
│       └── page.js
├── templates/components/     # Template komponen bersama
└── assets/
    ├── css/                  # CSS bersama dan gaya halaman
    ├── js/
    │   ├── app.js            # Entry point dan router
    │   ├── core/             # API, state, template loader, dan preload
    │   └── shared/           # Shell, dialog, tema, dan renderer bersama
    ├── theme-init.js
    └── vendor/material/
```

Setiap folder di `public/modules/` berisi pasangan `page.html` dan `page.js`.
Backend tetap PHP di `app/`, dengan rute dan kontrak API yang tidak berubah.
Shell PHP menyisipkan template dari `templates/` dan `modules/`; loader JavaScript
memakai template tersebut terlebih dahulu, lalu fetch dari lokasi aslinya bila belum tersedia.
Gunakan `renderTemplate('modules/tasks/page.html')` untuk halaman dan
`renderTemplate('components/task-card.html')` untuk komponen bersama.
Perubahan file modul juga dipantau oleh dev hot-reload. Penataan ini tidak menambahkan
lazy loading JavaScript atau registrasi rute otomatis; halaman tetap diimpor di `assets/js/app.js`.

## Verifikasi

```bash
# Cek sintaks PHP
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Daftar rute aktif
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"

# Unit test kesehatan dan struktur frontend (tanpa laporan coverage)
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage tests/unit"
```
