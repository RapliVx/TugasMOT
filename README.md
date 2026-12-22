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
│   ├── admin-export/
│   ├── attendance/
│   ├── admin-attendance/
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

## Absensi Harian

- Anggota membuka `/attendance` untuk mencatat **Masuk** atau mengajukan **Izin** hari ini. Tanggal dan waktu mengikuti server `Asia/Jakarta`; satu catatan per anggota per tanggal.
- Masuk berstatus `pending` (Menunggu Konfirmasi) atau `approved` (Hadir Terkonfirmasi). Izin berstatus `pending`, `approved`, atau `rejected`.
- Pengurus membuka `/admin/attendance`: centang checklist hadir langsung menyetujui tanpa popup, dengan catatan konfirmasi otomatis dan audit. Pembatalan centang, tombol Edit, serta Setujui/Tolak izin membuka popup keputusan. Popup mengikuti verifikasi tugas: ringkasan, pilihan keputusan, catatan Material, validasi inline, indikator simpan, lalu notifikasi sukses dan refresh daftar. Catatan baru wajib untuk penolakan dan setiap koreksi manual, termasuk pembatalan konfirmasi.
- Pengurus bisa menambah catatan untuk anggota aktif pada hari ini/tanggal lampau serta mengedit catatan anggota nonaktif yang sudah ada. Pemilik catatan tidak dapat diganti. Versi usang atau benturan tanggal menghasilkan HTTP `409`, bukan menimpa data.
- Alasan izin dan catatan maksimal 2000 karakter. Anggota tidak dapat mengubah/menghapus absensi. Tidak ada absen pulang, GPS, lampiran, perhitungan terlambat/alpha, atau hapus absensi.
- Pembuatan/koreksi dan snapshot audit disimpan dalam transaksi yang sama di `attendances` dan `attendance_logs`; riwayat pribadi hanya dapat dilihat pemilik atau pengurus.
- Modul: `public/modules/{attendance,admin-attendance}/`; helper `public/assets/js/shared/attendance.js`; gaya `public/assets/css/attendance.css`. GET absensi selalu meminta data baru, tanpa cache/prefetch API.

| Metode | Endpoint | Akses |
| --- | --- | --- |
| GET / POST | `/api/attendance` | Anggota, baca/kirim milik sendiri |
| GET | `/api/attendance/:id/history` | Anggota pemilik |
| GET / POST | `/api/admin/attendance` | Pengurus, roster/tambah |
| POST | `/api/admin/attendance/:id` | Pengurus, koreksi lengkap + `version` |
| GET | `/api/admin/attendance/:id/history` | Pengurus |

Daftar pribadi menerima `month=YYYY-MM&page=1`. Roster menerima `attendance_date=YYYY-MM-DD`, `user_id`, `status=all|missing|pending|approved|rejected`, `type=all|present|leave`, dan `page`; 20 baris per halaman. `missing` berarti Belum Absen, bukan status alpha. POST anggota mengirim `attendance_date` yang ditampilkan pada form agar form dari hari sebelumnya ditolak setelah tengah malam WIB.

### Pembaruan database yang sudah berisi data

Cadangkan database secara privat lebih dahulu, lalu jalankan **migrasi saja**:

```bash
docker exec tugasmot-app php spark migrate
```

Jangan menjalankan ulang seeder, `migrate:refresh`, atau menghapus volume pada database aktif. Migrasi absensi hanya menambah dua tabel dan tidak menyentuh tugas/lampiran.

### Tes integrasi terisolasi

Gunakan container aplikasi sementara `tugasmot-attendance-test-app` dan MariaDB sementara `tugasmot-attendance-test-db` (bukan database aktif), dengan database `attendance_test`. Set `ATTENDANCE_TEST_DB=1` serta konfigurasi `database.tests.{hostname,database,username,password,DBDriver,DBPrefix}`; hostname wajib `tugasmot-attendance-test-db`, driver `MySQLi`, prefix kosong. Kredensial hanya untuk database sementara. Bootstrap menolak nama/host lain sebelum migrasi atau fixture dijalankan.

```bash
# Siapkan skema dan tiga akun fixture hanya pada database sementara
docker exec tugasmot-attendance-test-app php tests/integration/prepare.php

# Seluruh suite, tanpa menulis laporan ke mount read-only
docker exec tugasmot-attendance-test-app vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result
```

`AttendanceFixture` memulihkan skema uji bila contoh tes database framework meresetnya. Tanpa flag opt-in, tes integrasi dilewati. Untuk uji browser pada app sementara, pastikan konfigurasi efektif Apache menggunakan database sementara: variabel Docker bertitik dapat tidak masuk ke `$_ENV` sehingga `.env` lokal mengambil prioritas. Jangan menggunakan seeder atau kredensial fixture pada instance aktif.

## Ekspor dan Impor CSV

Pengurus membuka **Ekspor** (`/admin/export`) untuk memilih laporan tugas atau absensi, anggota, status, dan rentang tanggal. Laporan absensi juga menerima filter Masuk/Izin. Pratinjau menampilkan maksimal 10 baris beserta jumlah seluruh hasil; unduhan berisi **seluruh baris yang cocok**, bukan hanya halaman aktif. Mengubah filter membatalkan pratinjau dan menonaktifkan unduhan sampai diperiksa ulang.

- Tugas: tanggal berdasarkan waktu selesai, rentang boleh kosong untuk seluruh riwayat. CSV mencakup deskripsi, catatan/verifikasi, metadata lampiran serta tautan privat, dan waktu pencatatan/perubahan.
- Absensi: tanggal/waktu WIB, default hari server, maksimal 366 hari tanpa tanggal masa depan. Anggota aktif yang belum memiliki catatan ditampilkan sebagai **Belum Absen**, bukan alpha. Riwayat anggota nonaktif tetap disertakan bila memiliki catatan pada tanggal tersebut.
- CSV unduhan memakai UTF-8 BOM, pengutipan standar CSV, dan proteksi formula injection. Laporan tidak menyertakan kata sandi, token, session, ataupun path penyimpanan privat.
- Impor absensi memakai **template khusus**, bukan CSV laporan. Kolom tepat: `username,attendance_date,type,status,check_in_at,reason,admin_note`. Berkas UTF-8, maksimal 1 MiB dan 500 baris. Tanggal `YYYY-MM-DD`; waktu masuk `YYYY-MM-DD HH:mm:ss` dalam WIB. Gunakan kode `present|leave` dan `pending|approved|rejected` dengan aturan domain yang sama seperti entri manual.
- Alur impor: unggah, periksa kesalahan per baris, lalu konfirmasi eksplisit. Pratinjau berlaku 15 menit dan terikat ke file serta sesi pengurus. Server memvalidasi ulang saat konfirmasi; duplikasi, anggota tidak aktif, atau baris tidak valid membatalkan seluruh impor. Catatan lama **tidak ditimpa**. Semua baris dan audit disimpan dalam satu transaksi.

| Metode | Endpoint pengurus | Fungsi |
| --- | --- | --- |
| GET | `/api/admin/monitor/export-preview` | Pratinjau tugas |
| GET | `/api/admin/attendance/export-preview` | Pratinjau absensi |
| GET | `/admin/monitor/export` | Unduh CSV tugas |
| GET | `/admin/attendance/export` | Unduh CSV absensi |
| GET | `/admin/attendance/import-template` | Template impor |
| POST | `/api/admin/attendance/import-preview` | Validasi `csv_file`, tanpa menyimpan |
| POST | `/api/admin/attendance/import` | Simpan `csv_file` + `preview_token` + `confirmed=1` |

## Verifikasi

```bash
# Cek sintaks PHP
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Daftar rute aktif
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"

# Unit test kesehatan dan struktur frontend (tanpa laporan coverage)
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage tests/unit"
```
