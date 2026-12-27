# TugasMOT

Aplikasi web catatan harian PKL berbahasa Indonesia. Siswa mencatat absensi dan kegiatan harian, guru pembimbing memantau siswa bimbingan serta memberi catatan, dan pembimbing PKL memverifikasi kegiatan sekaligus mengesahkan absensi dengan tanda tangan gambar. Backend memakai PHP 8.3 (CodeIgniter 4) dan MariaDB 11; frontend memakai HTML modular, CSS modular, native ES modules, dan Material 3 Web Components tanpa bundler.

## Daftar Isi

- [Peran dan Hak Akses](#peran-dan-hak-akses)
- [Menjalankan Secara Lokal](#menjalankan-secara-lokal)
- [Akun Demo](#akun-demo)
- [Alur Utama dan Aturan Bisnis](#alur-utama-dan-aturan-bisnis)
- [Teknologi dan Struktur Proyek](#teknologi-dan-struktur-proyek)
- [Konfigurasi dan Keamanan](#konfigurasi-dan-keamanan)
- [Ringkasan Rute dan API](#ringkasan-rute-dan-api)
- [Pengujian](#pengujian)
- [Deployment, Backup, dan Troubleshooting](#deployment-backup-dan-troubleshooting)
- [Kontribusi dan Lisensi](#kontribusi-dan-lisensi)

## Peran dan Hak Akses

Aplikasi ini memakai tiga peran kanonik di kolom `users.role`: `student`, `teacher`, dan `supervisor`.

| Area | Siswa (`student`) | Guru pembimbing (`teacher`) | Pembimbing PKL (`supervisor`) |
| --- | --- | --- | --- |
| Catatan harian `/journal` | Membaca absensi, kegiatan, TTD, dan catatan sendiri | Memantau siswa bimbingan dan menulis catatan | Memantau siswa penugasan, menulis catatan, dan memverifikasi kegiatan |
| Jurnal kegiatan | Mencatat kegiatan beserta lampiran, memperbaiki revisi, menghapus tugas `pending` | Membaca dan memantau siswa bimbingan | Menyetujui, meminta revisi, atau menghapus kegiatan siswa penugasan |
| Absensi | Mengisi hadir/izin hari ini milik sendiri | Membaca tanpa hak pengesahan | Mengelola absensi, mengesahkan, dan menandatangani catatan siswa penugasan |
| Cetak | Mencetak catatan harian sendiri | Mencetak siswa bimbingan | Mencetak siswa penugasan |
| Dashboard, rekap, audit, CSV | Data pribadi pada halaman siswa | Data siswa bimbingan (tanpa impor CSV) | Data siswa penugasan termasuk impor CSV absensi |

`is_coordinator` adalah izin tambahan pada akun guru atau pembimbing PKL, bukan peran keempat. Hanya koordinator yang mengelola akun, penugasan `teacher_id`/`supervisor_id`, hari libur, branding, dan pengumuman. Izin koordinator tidak melewati batas penugasan siswa, termasuk saat melihat data atau menandatangani absensi. Aplikasi tidak menyediakan registrasi mandiri.

Setiap perubahan kata sandi, peran, penugasan, izin koordinator, atau penonaktifan akun menaikkan `users.auth_version` agar sesi lama langsung berakhir.

## Menjalankan Secara Lokal

Prasyarat: Docker dengan Compose v2 dan port `8080` kosong. MariaDB hanya dipublish ke `127.0.0.1:3306`.

1. Bangun image dan jalankan layanan:

   ```bash
   docker compose up -d --build
   ```

   Entrypoint otomatis menyalin `.env.example` ke `.env` jika belum ada, membuat direktori `writable/`, memasang dependensi Composer jika `vendor/autoload.php` belum ada, serta menyalin aset Material dan Chart.js bila belum tersedia. Entrypoint tidak menjalankan migrasi maupun seeder.

2. Terapkan migrasi database (`000001` sampai `000013`):

   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
   ```

3. Khusus database lokal baru yang hanya berisi data demo, isi akun contoh:

   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed DatabaseSeeder"
   ```

   Untuk menambah data contoh 30 hari terakhir (tugas harian, absensi hari kerja, pengumuman, dan hari libur), jalankan seeder aditif berikut:

   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed Demo30DaysSeeder"
   ```

   Jangan menjalankan seeder pada database yang berisi data nyata.

4. Buka `http://localhost:8080`. Untuk menghentikan layanan tanpa menghapus data, jalankan `docker compose down`. Jangan menjalankan `docker compose down -v` pada database aktif karena perintah itu menghapus volume `db_data`.

Setelah mengubah `composer.lock`, `bun.lock`, atau `package.json`, sinkronkan dependensi dan aset vendor di container:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && composer install"
docker exec tugasmot-app bash -c "cd /var/www/html && bun install --frozen-lockfile && bun run sync:material && bun run sync:chartjs"
```

Perubahan HTML, CSS, dan JavaScript aplikasi langsung aktif saat browser dimuat ulang.

## Akun Demo

Akun berikut dibuat oleh `DatabaseSeeder` untuk pengembangan lokal. Ganti seluruh kata sandi demo pada host bersama atau produksi.

| Peran | Nama | Email | Username | Kata sandi |
| --- | --- | --- | --- | --- |
| Pembimbing PKL + koordinator | Pengurus Utama | `admin@tugasmot.local` | `admin` | `admin123` |
| Guru pembimbing | Guru Pembimbing Demo | `guru@tugasmot.local` | `guru` | `guru123` |
| Siswa | Rusdi | `rusdi@tugasmot.local` | `rusdi` | `user123` |
| Siswa | Fuad | `fuad@tugasmot.local` | `fuad` | `user123` |
| Siswa | Bima | `bima@tugasmot.local` | `bima` | `user123` |
| Siswa | Rifqy | `rifqy@tugasmot.local` | `rifqy` | `user123` |
| Siswa | Noval | `noval@tugasmot.local` | `noval` | `user123` |

Login hanya menerima email atau username (tidak lagi memakai nama lengkap). Percobaan login dibatasi 5 kali per menit untuk setiap kombinasi IP dan identitas, serta 20 kali per menit per IP.

## Alur Utama dan Aturan Bisnis

### Catatan harian (`/journal`) dan tanda tangan absensi

Halaman `/journal` (alias `/daily-journal` dialihkan ke `/journal`) menyatukan absensi, TTD aktif, kegiatan, dan catatan bimbingan (`pkl_comments`) per siswa dan tanggal. Tanggal masa depan ditolak server (`422`). Pembimbing PKL bisa langsung memverifikasi kegiatan dari halaman ini tanpa berpindah ke `/admin/monitor`, sedangkan siswa melihat pintasan untuk mengisi absensi hari ini jika belum tercatat.

Untuk mengesahkan absensi, pembimbing PKL yang ditugaskan menggambar tanda tangan baru pada canvas lalu mencentang pernyataan konfirmasi. Gambar PNG, identitas penanda tangan, waktu WIB, dan snapshot versi absensi disimpan atomik bersama audit. Tanda tangan hanya aktif untuk versi absensi yang cocok; setiap koreksi menonaktifkan TTD lama tanpa menghapus riwayatnya. Halaman roster juga mendukung paraf banyak catatan sekaligus (maksimal 50 catatan via `sign-batch`) dengan satu coretan per sesi dialog; item yang berubah atau gagal dilaporkan di `failed[]` tanpa membatalkan sisanya.

Gambar TTD dilayani melalui `/files/attendance-signature/:id` dengan pemeriksaan `PklAccess` dan header `private, no-store`. Tanda tangan gambar ini bukan tanda tangan elektronik tersertifikasi. Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan. Halaman cetak `/journal/print` menampilkan absensi, kegiatan, catatan bimbingan, dan TTD aktif.

### Jurnal kegiatan (`/tasks`, `/admin/monitor`)

Siswa mengirim kegiatan berstatus `pending` dengan judul 3 sampai 150 karakter, deskripsi 5 sampai 5000 karakter, dan `completed_at` yang tidak boleh melewati waktu sekarang (toleransi 5 menit). Lampiran opsional maksimal 1 berkas (5 MiB, JPG/JPEG/PNG/WebP/PDF) disimpan dengan nama acak di `writable/uploads/tasks/` dan hanya dapat diunduh lewat `/files/task/:id`.

Tugas `revision` yang diperbarui siswa kembali menjadi `pending` (penanda verifikasi di-reset, catatan lama tetap tampil sebagai konteks). Tugas `approved` bersifat final bagi siswa; pembaruan bersyarat `WHERE status IN ('pending', 'revision')` mencegah race condition dan mengembalikan `409`. Saat siswa atau pembimbing PKL menghapus tugas, server mencatat aksi `deleted` beserta `task_owner_id` dan `task_title` di `task_logs` sebelum menghapus baris `tasks` (`task_id` menjadi `NULL` via `ON DELETE SET NULL`), sehingga jejak audit tetap tersimpan.

### Absensi dan rekap bulanan (`/attendance`, `/admin/attendance`, `/admin/recap`)

Absensi memakai zona waktu `Asia/Jakarta` dengan indeks unik `(user_id, attendance_date)` dan menolak tanggal atau waktu masa depan. Siswa hanya mengirim catatan hari ini berstatus `pending`; waktu masuk untuk kehadiran diisi server. Jenis `present` mendukung `pending` dan `approved`, sedangkan `leave` mendukung `pending`, `approved`, dan `rejected` dengan alasan wajib.

Perubahan oleh pembimbing PKL memakai kolom `version` untuk mencegah konflik simpanan (`409`). Setiap koreksi atau penolakan wajib menyertakan catatan baru maksimal 2000 karakter. Aplikasi tidak menghitung terlambat atau alpha otomatis, tidak mencatat absen pulang/GPS, dan tidak menyediakan hapus absensi.

Halaman `/admin/recap` menampilkan matriks siswa x tanggal per bulan (`month=YYYY-MM`, `user_id` opsional) lengkap dengan cetak `/admin/attendance/recap/print`. Dropdown anggota memakai `all_members` agar pilihan siswa lain tidak hilang saat memfilter satu siswa. Koordinator dapat mengelola hari libur dan opsi `attendance_skip_off_days` di `/admin/settings` agar Sabtu, Minggu, dan hari libur tidak dihitung sebagai "Belum Absen" pada roster maupun ekspor.

### Ekspor dan impor CSV (`/admin/export`)

Halaman `/admin/export` menyediakan pratinjau maksimal 10 baris dari endpoint yang sama dengan unduhan penuh. Mengubah filter membatalkan tautan unduhan sampai pratinjau diperbarui. CSV memakai UTF-8 BOM, pengutipan standar, dan netralisasi formula spreadsheet. Tanpa filter tanggal eksplisit, ekspor absensi mencakup seluruh rentang data siswa yang dapat diakses pembimbing.

Ekspor dan template impor absensi (`/admin/attendance/import-template`) memakai 18 kolom yang sama:

```csv
Tanggal,ID Anggota,Username,Nama Anggota,Email Anggota,Anggota Aktif,Jenis,Status,Waktu Masuk (WIB),Alasan,Catatan Pengurus,ID Absensi,Dicatat Oleh,Waktu Pencatatan (WIB),Diperiksa Oleh,Waktu Pemeriksaan (WIB),Versi,Diperbarui (WIB)
```

Parser juga tetap menerima format lama 7 kolom (`username,attendance_date,type,status,check_in_at,reason,admin_note`). Aturan impor utama:

- Berkas `.csv` UTF-8, maksimal 1 MiB, pemisah koma atau titik koma, tanpa batas jumlah baris.
- Baris kosong dan placeholder `Belum Absen` dilewati; nilai diverifikasi memakai `AttendanceRules::normalize`.
- `POST /api/admin/attendance/import-preview` tidak menulis database dan menandai baris yang sudah ada.
- `POST /api/admin/attendance/import` mewajibkan berkas identik, `preview_token` sesi (berlaku 15 menit, terikat SHA-256 berkas), dan `confirmed=1`.
- Seluruh batch berjalan dalam satu transaksi: baris baru dicatat (`created`), baris yang sudah ada diperbarui (versi naik, TTD lama tidak aktif, audit `updated`). Konflik atau error membatalkan seluruh batch.

### Notifikasi, pengumuman, audit, dan PWA

Notifikasi topbar menyesuaikan peran: siswa menerima hasil verifikasi kegiatan, keputusan absensi, dan catatan bimbingan baru; guru pembimbing menerima tautan pantauan ke `/journal`; pembimbing PKL menerima antrean verifikasi dan persetujuan. Saat login, server menyimpan `last_login_at` sebelumnya ke sesi agar notifikasi yang masuk sebelum login tetap berstatus belum dibaca.

Pengumuman aktif tampil di `/announcements` bagi siswa maupun pembimbing, sedangkan koordinator mengelolanya di `/admin/settings`. Riwayat audit gabungan `/audit` dan `/admin/audit` menggabungkan `task_logs` dan `attendance_logs` melalui SQL `UNION ALL` yang dibatasi `PklAccess`. Service worker (`public/sw.js`) hanya mencache app-shell statis; API, lampiran privat, ekspor, dan halaman terautentikasi tidak pernah dicache.

## Teknologi dan Struktur Proyek

- PHP 8.3 dan CodeIgniter 4 (`^4.7`) dengan auto-routing dimatikan.
- MariaDB 11 (database default `tugasmot`), Apache (`DocumentRoot /var/www/html/public`).
- Frontend HTML modular, CSS modular, native ES modules, Material 3 Web Components (`material` `^3.15.1`), dan Chart.js (`^4.4`).
- Bun dipakai untuk memasang paket JS dan menyalin aset vendor ke `public/assets/vendor/` (gitignored).

```text
app/
├── Config/                 Rute, filter, aplikasi, cookie, keamanan, sesi
├── Controllers/
│   ├── Api/                Endpoint JSON per domain (Auth, Task, Attendance, Journal, Audit, Recap, dll.)
│   ├── Admin*Controller.php Ekspor CSV, template impor, dan cetak rekap
│   ├── DailyJournalPrintController.php
│   ├── FileController.php  Pengiriman lampiran tugas privat
│   └── AppController.php   Shell HTML (dicache di production) dan stamp dev
├── Database/
│   ├── Migrations/         Skema berurutan 000001 sampai 000013
│   └── Seeds/              DatabaseSeeder dan Demo30DaysSeeder
├── Filters/                Auth, guest, role, CSRF, dan security headers
├── Libraries/              PklAccess, AttendanceRules/Export/Import/Recap/Signature, TaskExport, CsvReport, UserRules
└── Models/                 User, Task, TaskLog, Attendance, Holiday, Announcement, Setting
public/
├── app.html                Shell aplikasi (mobile 480px, desktop >= 720px)
├── manifest.webmanifest, sw.js
├── modules/                Pasangan page.html dan page.js per halaman
├── templates/components/   Komponen HTML bersama
└── assets/                 CSS modular, JS core/shared, theme-init.js, ikon, aset vendor
tests/
├── unit/                   Aturan domain, keamanan config, struktur frontend
├── integration/            Pengujian MariaDB terisolasi dan fixture PKL/absensi
└── browser/                Skenario Playwright (port uji 8081)
writable/uploads/tasks/     Penyimpanan privat lampiran tugas
```

## Konfigurasi dan Keamanan

`docker-entrypoint.sh` menyalin `.env.example` ke `.env` hanya saat berkas belum ada. Nilai default `.env.example` dan `docker-compose.yml` ditujukan untuk lokal.

| Variabel | Default | Keterangan |
| --- | --- | --- |
| `CI_ENVIRONMENT` | `development` | Set `production` di server nyata (mematikan `/api/dev/stamp` dan mengaktifkan cache template) |
| `app.baseURL` | `http://localhost:8080/` | URL publik aplikasi dengan trailing slash |
| `app.allowedHostnames` | `192.168.100.52,192.168.100.60` | Hostname tambahan dipisah koma |
| `app.forceGlobalSecureRequests` | `false` | Set `true` di belakang HTTPS |
| `cookie.secure` | `false` | Dibaca oleh `Config\Cookie`; set `true` saat memakai HTTPS |
| `database.default.*` | `db`, `tugasmot`, `MySQLi` | Koneksi database aplikasi (`utf8mb4_unicode_ci`) |
| `MARIADB_*` | default demo di `docker-compose.yml` | Bisa ditimpa lewat environment saat menjalankan Compose |
| `encryption.key` | kosong | Isi dengan kunci acak kuat pada lingkungan nyata |

Mekanisme keamanan aktif:

- Sesi disimpan di tabel `ci_sessions` (`tugasmot_session`, `HttpOnly`, `SameSite=Lax`).
- CSRF global memakai driver session (`csrf_tugasmot`, header `X-CSRF-TOKEN`) dengan `Security::$redirect = false` agar kegagalan CSRF pada SPA API selalu mengembalikan `403`, bukan redirect HTML.
- `SecurityHeadersFilter` mengirim `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP `script-src 'self'`, serta `Strict-Transport-Security` saat koneksi HTTPS.
- Seluruh HTML dinamis di frontend diikat melalui `textContent`, `setMultilineText()`, atau `setAttribute()` tanpa merangkai string HTML dari input pengguna.

## Ringkasan Rute dan API

Seluruh endpoint JSON mengembalikan objek `ok` dan `csrf` (`name`, `hash`, `header`). Mutasi menerima form POST atau JSON dan wajib menyertakan header `X-CSRF-TOKEN`.

### Halaman utama

| Path | Akses | Fungsi |
| --- | --- | --- |
| `/`, `/login`, `/profile`, `/announcements`, `/audit` | Publik / login | Gerbang, profil, pengumuman, audit sesuai `PklAccess` |
| `/journal` (`/daily-journal` dialihkan 302) | Login sesuai penugasan | Catatan harian gabungan dan pengesahan TTD |
| `/tasks`, `/tasks/create`, `/tasks/edit/:id`, `/attendance` | Siswa | Jurnal kegiatan dan absensi pribadi |
| `/admin/dashboard`, `/admin/monitor`, `/admin/attendance`, `/admin/recap`, `/admin/export`, `/admin/audit` | Guru pembimbing / pembimbing PKL | Pemantauan, verifikasi, absensi, rekap, ekspor/impor, audit |
| `/admin/users`, `/admin/settings` | Koordinator | Manajemen akun, penugasan, hari libur, branding, pengumuman |

### Endpoint API dan berkas privat

| Grup | Endpoint | Akses |
| --- | --- | --- |
| Sesi & publik | `GET /api/session`, `GET /api/branding`, `POST /api/auth/login`, `POST /api/auth/logout` | Publik / tamu / login |
| Profil & notifikasi | `GET /api/profile`, `POST /api/profile/password`, `GET /api/notifications`, `POST /api/notifications/read`, `GET /api/announcements`, `GET /api/audit` | Login |
| Jurnal harian | `GET /api/daily-journal`, `POST /api/daily-journal/comments` | Sesuai `PklAccess` (komentar khusus staf) |
| Tugas & absensi siswa | `GET/POST /api/tasks`, `GET/POST /api/tasks/:id`, `POST /api/tasks/:id/delete`, `GET /api/tasks/:id/history`, `GET/POST /api/attendance`, `GET /api/attendance/:id/history` | Siswa |
| Monitoring & absensi staf | `GET /api/admin/dashboard`, `GET /api/admin/monitor`, `GET /api/admin/monitor/:id/history`, `GET /api/admin/attendance`, `GET /api/admin/attendance/:id/history`, `GET /api/admin/attendance/recap`, `GET /api/admin/audit` | Guru pembimbing / pembimbing PKL |
| Mutasi verifikasi & TTD | `POST /api/admin/monitor/verify/:id`, `POST /api/admin/monitor/delete/:id`, `POST /api/admin/attendance`, `POST /api/admin/attendance/:id`, `POST /api/admin/attendance/:id/sign`, `POST /api/admin/attendance/sign-batch` | Pembimbing PKL (siswa penugasan) |
| Ekspor & impor CSV | `GET /api/admin/{monitor,attendance}/export-preview`, `POST /api/admin/attendance/import-preview`, `POST /api/admin/attendance/import` | Preview staf; impor khusus pembimbing PKL |
| Koordinator | `GET/POST /api/admin/users*`, `GET/POST /api/admin/holidays*`, `POST /api/admin/settings/{skip-off-days,branding}`, `POST /api/admin/announcements*` | Koordinator |
| Berkas privat & cetak | `GET /files/task/:id`, `GET /files/attendance-signature/:id`, `GET /journal/print`, `GET /admin/{monitor,attendance}/export`, `GET /admin/attendance/import-template`, `GET /admin/attendance/recap/print` | Dilindungi filter auth dan `PklAccess` |

## Pengujian

### Sintaks, rute, dan unit test (aman di container aktif)

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

Jangan menjalankan `composer test` pada container aktif karena mencakup tes database framework.

### Integrasi MariaDB dan uji browser (khusus lingkungan uji sekali pakai)

Tes di `tests/integration/` menghapus dan memodifikasi data serta skema uji. Jalankan hanya pada container terpisah dengan `ATTENDANCE_TEST_DB=1`, host `tugasmot-attendance-test-db`, dan database `attendance_test` (driver `MySQLi`, prefix kosong):

```bash
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 php tests/integration/prepare.php"
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/integration"
```

Skenario Playwright di `tests/browser/` menargetkan `http://localhost:8081`: `attendance.cjs`, `attendance-editor.cjs`, `attendance-ui.cjs`, `pkl-workflow.cjs`, dan `attendance-transfer.cjs`. Jalankan suite integrasi sebelum uji browser agar fixture kembali bersih.

## Deployment, Backup, dan Troubleshooting

### Pembaruan database aktif

Cadangkan MariaDB dan direktori `writable/uploads/` secara privat sebelum memperbarui aplikasi. Terapkan perubahan skema hanya melalui migrasi:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
```

Jangan menjalankan seeder, `migrate:refresh`, atau `docker compose down -v` pada database aktif. Untuk produksi, jalankan di belakang reverse proxy HTTPS, set `CI_ENVIRONMENT=production`, `app.forceGlobalSecureRequests=true`, `cookie.secure=true`, isi `encryption.key`, ganti seluruh kredensial demo, dan batasi akses langsung ke port `8080` serta `writable/`.

### Troubleshooting singkat

- **Aplikasi tidak terbuka**: periksa `docker compose ps`, `docker compose logs app db`, dan pastikan `.env` mengarah ke layanan database yang benar.
- **Error `Disposable attendance database required.`**: `ATTENDANCE_TEST_DB=1` belum aktif atau grup `tests` tidak menunjuk pasangan `tugasmot-attendance-test-db` dan `attendance_test`.
- **Login ditolak `429`**: batas 5 kali/menit per IP+identitas atau 20 kali/menit per IP tercapai. Tunggu satu menit.
- **Mutasi ditolak `403` CSRF**: muat ulang sesi agar klien mendapat hash terbaru dari field `csrf`, lalu kirim lewat header `X-CSRF-TOKEN`.
- **HTTP `409` saat simpan absensi atau impor**: `version` catatan sudah berubah, tanggal duplikat, atau file/token pratinjau impor berubah. Muat ulang data atau periksa ulang CSV.
- **Komponen Material atau grafik kosong**: jalankan `bun install --frozen-lockfile && bun run sync:material && bun run sync:chartjs` di dalam container.
- **Unggahan ditolak**: lampiran tugas maksimal 5 MiB (JPG/PNG/WebP/PDF) dan CSV impor maksimal 1 MiB (`.csv` UTF-8).

## Kontribusi dan Lisensi

Baca [AGENTS.md](AGENTS.md) untuk konvensi arsitektur, otorisasi, dan frontend sebelum mengirim perubahan. Gunakan format Conventional Commits dan jalankan pemeriksaan yang relevan (PHP lint, unit test, serta integrasi/browser di database uji bila menyentuh API, migrasi, atau UI). Jangan menyertakan `.env`, dump database, lampiran privat, atau data nyata di commit.

Proyek ini menggunakan lisensi MIT. Lihat [LICENSE](LICENSE).
