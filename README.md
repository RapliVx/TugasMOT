# TugasMOT

Aplikasi catatan harian PKL berbasis web dalam bahasa Indonesia. TugasMOT menyediakan tiga ruang kerja terpisah untuk siswa, guru pembimbing, dan pembimbing PKL, dibangun di atas PHP 8.3 (CodeIgniter 4), MariaDB 11, HTML/CSS/ES modules, dan Material 3 Web Components tanpa bundler.

## Mulai Cepat

Prasyarat: Docker dengan Compose v2 dan port `8080` tersedia. MariaDB hanya dipublish ke `127.0.0.1:3306`.

```bash
# 1. Bangun image dan jalankan container
docker compose up -d --build

# 2. Terapkan migrasi database (000001 sampai 000013)
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"

# 3. Opsional, khusus database lokal kosong: isi akun dan data demo
docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed DatabaseSeeder"
docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed Demo30DaysSeeder"
```

Buka `http://localhost:8080` di browser. `DatabaseSeeder` membuat akun demo serta enam contoh kegiatan. `Demo30DaysSeeder` bersifat aditif dan menambahkan riwayat 30 hari terakhir (tugas harian, absensi hari kerja, pengumuman, dan hari libur).

> [!CAUTION]
> Jangan menjalankan seeder, `migrate:refresh`, atau `docker compose down -v` pada database aktif yang berisi data nyata. Entrypoint container sengaja tidak menjalankan migrasi maupun seeder otomatis.

<details>
<summary>Sinkronisasi dependensi dan menghentikan layanan</summary>

Entrypoint hanya memasang dependensi atau menyalin aset vendor saat berkasnya belum ada. Setelah mengubah `composer.lock`, `bun.lock`, atau `package.json`, jalankan sinkronisasi secara eksplisit:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && composer install"
docker exec tugasmot-app bash -c "cd /var/www/html && bun install --frozen-lockfile && bun run sync:material && bun run sync:chartjs"
```

Untuk menghentikan container tanpa menghapus volume database:

```bash
docker compose down
```

Perubahan HTML, CSS, dan JavaScript aplikasi langsung aktif saat browser dimuat ulang.

</details>

## Akun dan Peran

TugasMOT memisahkan tampilan dan hak akses ke dalam tiga peran kanonik pada kolom `users.role`:

- **Siswa (`student`)**: masuk ke **Ruang Siswa PKL** dengan halaman awal `/journal`. Setiap siswa terhubung ke satu guru pembimbing (`teacher_id`) dan satu pembimbing PKL (`supervisor_id`). Siswa mencatat kegiatan beserta lampiran, mengisi absensi hadir/izin hari ini, memperbaiki tugas berstatus `revision`, menghapus tugas `pending`, membaca hasil pengesahan TTD serta catatan bimbingan, dan memantau riwayat audit pribadi di `/audit`.
- **Guru Pembimbing (`teacher`)**: masuk ke **Ruang Guru Pembimbing** dengan mode pemantauan hanya-baca untuk siswa yang memiliki `teacher_id` miliknya. Guru dapat melihat dashboard, catatan harian, kegiatan, absensi, rekap bulanan, pratinjau/unduhan ekspor CSV, dan menulis catatan bimbingan (`pkl_comments`) di `/journal`. Guru tidak dapat memverifikasi kegiatan, mengesahkan atau mengoreksi absensi, membubuhkan TTD, maupun mengimpor CSV.
- **Pembimbing PKL (`supervisor`)**: masuk ke **Ruang Pembimbing PKL** untuk siswa yang memiliki `supervisor_id` miliknya. Pembimbing PKL memverifikasi kegiatan (dari `/admin/monitor` atau langsung di `/journal`), mengelola dan mengoreksi absensi, membubuhkan tanda tangan/paraf per catatan atau batch hingga 50 catatan, menulis catatan bimbingan, serta mengimpor CSV absensi.

> [!NOTE]
> **Koordinator (`is_coordinator = 1`)** adalah izin tambahan pada akun guru pembimbing atau pembimbing PKL, bukan peran keempat. Hanya koordinator yang dapat mengakses `/admin/users` (kelola akun dan penugasan siswa) serta `/admin/settings` (hari libur, opsi lewati akhir pekan/libur, branding login, dan pengumuman). Izin koordinator **tidak** membuka akses ke siswa yang tidak ditugaskan kepadanya.

### Matriks hak akses

| Area | Siswa (`student`) | Guru Pembimbing (`teacher`) | Pembimbing PKL (`supervisor`) |
| --- | --- | --- | --- |
| Catatan harian `/journal` | Membaca absensi, kegiatan, TTD, dan catatan sendiri | Memantau siswa bimbingan dan menulis catatan | Memantau siswa penugasan, menulis catatan, dan memverifikasi kegiatan |
| Jurnal kegiatan | Tambah, ubah `pending`/`revision`, hapus `pending` | Hanya baca | Setujui, minta revisi, atau hapus |
| Absensi | Isi hadir/izin hari ini milik sendiri | Hanya baca | Tambah, koreksi, putuskan izin, dan tanda tangan/paraf |
| Cetak `/journal/print` | Milik sendiri | Siswa bimbingan | Siswa penugasan |
| Dashboard, rekap, audit, ekspor | Data pribadi | Siswa bimbingan (tanpa impor CSV) | Siswa penugasan (termasuk impor CSV) |

### Aturan login dan siklus hidup akun

- Aplikasi tidak menyediakan registrasi mandiri. Koordinator membuat akun dan menetapkan penugasan `teacher_id` serta `supervisor_id`.
- Login hanya menerima **email** atau **username** (nama lengkap ditolak). Kata sandi di-hash dengan Argon2id.
- Percobaan login dibatasi 5 kali per menit untuk setiap kombinasi IP dan identitas, serta 20 kali per menit per IP.
- Perubahan kata sandi, peran, penugasan, izin koordinator, atau penonaktifan akun menaikkan `users.auth_version` sehingga seluruh sesi lama langsung berakhir (`401`).
- Akun yang sudah memiliki riwayat tugas, absensi, log, catatan bimbingan, TTD, hari libur, atau pengumuman tidak dapat dihapus (`409`). Nonaktifkan akun (`is_active = 0`) agar histori tetap utuh.

### Akun demo

Akun berikut dibuat oleh `DatabaseSeeder` untuk pengujian lokal:

| Peran | Nama | Username | Email | Kata sandi | Isi awal dari seeder |
| --- | --- | --- | --- | --- | --- |
| Pembimbing PKL + Koordinator | Pengurus Utama | `admin` | `admin@tugasmot.local` | `admin123` | Menangani 5 siswa demo, mengelola akun dan pengaturan |
| Guru Pembimbing | Guru Pembimbing Demo | `guru` | `guru@tugasmot.local` | `guru123` | Memantau 5 siswa demo dan menulis catatan bimbingan |
| Siswa | Rusdi | `rusdi` | `rusdi@tugasmot.local` | `user123` | 3 contoh kegiatan (`pending`, `approved`, `revision`) + lampiran PNG |
| Siswa | Fuad | `fuad` | `fuad@tugasmot.local` | `user123` | 3 contoh kegiatan (`pending`, `approved`, `revision`) + lampiran PDF |
| Siswa | Bima | `bima` | `bima@tugasmot.local` | `user123` | Akun siswa demo aktif tanpa kegiatan awal |
| Siswa | Rifqy | `rifqy` | `rifqy@tugasmot.local` | `user123` | Akun siswa demo aktif tanpa kegiatan awal |
| Siswa | Noval | `noval` | `noval@tugasmot.local` | `user123` | Akun siswa demo aktif tanpa kegiatan awal |

> [!WARNING]
> Seluruh kredensial di atas hanya untuk pengembangan lokal. Ganti semua kata sandi demo sebelum aplikasi dipakai bersama atau di produksi.

## Fitur dan Aturan Utama

### Catatan harian (`/journal`) dan tanda tangan absensi

Halaman `/journal` (alias `/daily-journal` dialihkan `302` ke `/journal`) menyatukan absensi, TTD aktif, kegiatan, dan catatan bimbingan (`pkl_comments`) per siswa dan tanggal. Tanggal masa depan ditolak (`422`). Pembimbing PKL dapat memverifikasi kegiatan langsung dari kartu kegiatan di `/journal`, sedangkan siswa melihat pintasan untuk mengisi absensi hari ini bila belum tercatat.

Pengesahan absensi dilakukan pembimbing PKL dengan menggambar tanda tangan baru pada canvas dan mencentang pernyataan konfirmasi. Server menyimpan PNG privat, identitas penanda tangan, waktu WIB, dan snapshot versi absensi dalam satu transaksi bersama audit. TTD hanya aktif untuk versi absensi yang cocok; setiap koreksi menonaktifkan TTD lama tanpa menghapus riwayatnya. Roster absensi juga mendukung paraf banyak catatan sekaligus (maksimal 50 catatan via `sign-batch`) memakai satu coretan per sesi dialog; catatan yang berubah atau gagal masuk ke `failed[]` tanpa membatalkan sisanya.

Gambar TTD dilayani melalui `/files/attendance-signature/:id` dengan pemeriksaan `PklAccess` dan header `private, no-store`. Gambar ini bukan tanda tangan elektronik tersertifikasi. Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan. Halaman cetak `/journal/print` memuat absensi, kegiatan, catatan bimbingan, dan TTD aktif.

### Jurnal kegiatan (`/tasks`, `/admin/monitor`)

Siswa mengirim kegiatan berstatus `pending` dengan judul 3 sampai 150 karakter, deskripsi 5 sampai 5000 karakter, dan `completed_at` yang tidak melewati waktu sekarang (toleransi 5 menit). Lampiran opsional maksimal 1 berkas (5 MiB, JPG/JPEG/PNG/WebP/PDF) disimpan dengan nama acak di `writable/uploads/tasks/` dan hanya dapat diunduh lewat `/files/task/:id`.

Saat siswa memperbaiki tugas berstatus `revision`, status kembali ke `pending`, penanda verifikasi dikosongkan, dan catatan lama tetap ditampilkan sebagai konteks. Tugas `approved` bersifat final bagi siswa; pembaruan memakai kondisi `WHERE status IN ('pending', 'revision')` untuk mencegah race condition (`409`). Saat tugas dihapus siswa maupun pembimbing PKL, server terlebih dahulu menyimpan aksi `deleted` beserta `task_owner_id` dan `task_title` di `task_logs` (`task_id` menjadi `NULL` lewat `ON DELETE SET NULL`) sehingga jejak audit tidak hilang.

### Absensi dan rekap bulanan (`/attendance`, `/admin/attendance`, `/admin/recap`)

Absensi memakai zona waktu `Asia/Jakarta` dengan indeks unik `(user_id, attendance_date)` dan menolak tanggal atau waktu masa depan. Siswa hanya mengisi catatan hari ini dengan status `pending`; waktu masuk untuk kehadiran ditetapkan server. Jenis `present` mendukung `pending` dan `approved`, sedangkan `leave` mendukung `pending`, `approved`, dan `rejected` dengan alasan wajib.

Setiap pembaruan oleh pembimbing PKL memakai `version` untuk mencegah konflik simpanan (`409`). Koreksi maupun penolakan wajib menyertakan catatan baru maksimal 2000 karakter. Aplikasi tidak menghitung keterlambatan atau alpha otomatis, tidak memiliki absen pulang/GPS, dan tidak menyediakan penghapusan absensi.

Halaman `/admin/recap` menampilkan matriks siswa x tanggal per bulan (`month=YYYY-MM`, `user_id` opsional) beserta cetak `/admin/attendance/recap/print`. Dropdown filter memakai daftar `all_members` agar pilihan siswa lain tetap tampil saat memfilter satu siswa. Koordinator dapat menambah hari libur dan mengaktifkan `attendance_skip_off_days` di `/admin/settings` supaya Sabtu, Minggu, dan hari libur tidak dihitung sebagai "Belum Absen" pada roster maupun ekspor.

### Ekspor dan impor CSV (`/admin/export`)

Halaman `/admin/export` menampilkan pratinjau maksimal 10 baris dari sumber query yang sama dengan unduhan penuh. Mengubah filter membatalkan tautan unduhan sampai pratinjau dimuat ulang. Ekspor memakai UTF-8 BOM, pengutipan standar, dan netralisasi formula spreadsheet. Tanpa filter tanggal eksplisit, ekspor absensi mencakup seluruh rentang data siswa yang berada dalam cakupan akses pembimbing.

<details>
<summary>Kontrak 18 kolom dan aturan impor CSV absensi</summary>

Laporan ekspor dan template impor (`/admin/attendance/import-template`) memakai 18 kolom yang sama:

```csv
Tanggal,ID Anggota,Username,Nama Anggota,Email Anggota,Anggota Aktif,Jenis,Status,Waktu Masuk (WIB),Alasan,Catatan Pengurus,ID Absensi,Dicatat Oleh,Waktu Pencatatan (WIB),Diperiksa Oleh,Waktu Pemeriksaan (WIB),Versi,Diperbarui (WIB)
```

Parser tetap menerima format lama 7 kolom (`username,attendance_date,type,status,check_in_at,reason,admin_note`).

- Berkas `.csv` UTF-8, maksimal 1 MiB, pemisah koma atau titik koma, tanpa batas jumlah baris.
- Baris kosong dan placeholder `Belum Absen` dilewati; setiap nilai divalidasi dengan `AttendanceRules::normalize`.
- `POST /api/admin/attendance/import-preview` tidak menulis database dan menandai baris yang sudah ada.
- `POST /api/admin/attendance/import` mewajibkan berkas identik, `preview_token` sesi (berlaku 15 menit, terikat digest SHA-256 berkas), dan `confirmed=1`.
- Seluruh batch berjalan dalam satu transaksi: baris baru dicatat (`created`), baris yang sudah ada diperbarui (versi naik, TTD lama tidak aktif, audit `updated`). Satu kesalahan atau konflik membatalkan seluruh batch.

</details>

### Notifikasi, pengumuman, audit, dan PWA

Notifikasi topbar menyesuaikan peran: siswa menerima hasil verifikasi kegiatan, keputusan absensi, dan catatan bimbingan baru; guru pembimbing menerima tautan pantauan ke `/journal`; pembimbing PKL menerima antrean verifikasi dan persetujuan. Server menyimpan `last_login_at` sebelumnya ke sesi saat login agar notifikasi sebelum login tetap berstatus belum dibaca.

Pengumuman aktif tampil di `/announcements` untuk seluruh peran yang sudah login, dan koordinator mengelolanya di `/admin/settings`. Riwayat audit gabungan `/audit` dan `/admin/audit` memakai SQL `UNION ALL` yang dibatasi `PklAccess`. Service worker (`public/sw.js`) hanya mencache app-shell statis; API, lampiran privat, ekspor, dan halaman terautentikasi tidak pernah dicache.

## Konfigurasi dan Keamanan

`docker/entrypoint.sh` menyalin `.env.example` ke `.env` hanya bila berkas belum ada.

| Variabel | Default lokal | Keterangan |
| --- | --- | --- |
| `CI_ENVIRONMENT` | `development` | Set `production` di server nyata (mematikan `/api/dev/stamp` dan mengaktifkan cache template) |
| `app.baseURL` | `http://localhost:8080/` | URL publik aplikasi dengan trailing slash |
| `app.allowedHostnames` | `192.168.100.52,192.168.100.60` | Hostname tambahan dipisah koma |
| `app.forceGlobalSecureRequests` | `false` | Set `true` di belakang HTTPS |
| `cookie.secure` | `false` | Dibaca oleh `Config\Cookie`; set `true` saat memakai HTTPS |
| `database.default.*` | `db`, `tugasmot`, `MySQLi` | Koneksi database aplikasi (`utf8mb4_unicode_ci`) |
| `MARIADB_*` | fallback lokal di `docker-compose.yml` | Dapat ditimpa melalui environment saat menjalankan Compose |
| `encryption.key` | kosong | Isi dengan kunci acak kuat pada lingkungan nyata |

Kontrol keamanan utama:

- Sesi disimpan di tabel `ci_sessions` (`tugasmot_session`, `HttpOnly`, `SameSite=Lax`).
- CSRF global memakai driver session (`csrf_tugasmot`, header `X-CSRF-TOKEN`) dengan `Security::$redirect = false` agar kegagalan CSRF pada SPA API selalu mengembalikan `403`, bukan redirect HTML.
- `SecurityHeadersFilter` mengirim `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP `script-src 'self'`, serta `Strict-Transport-Security` saat koneksi HTTPS.
- Frontend selalu mengikat data dinamis melalui `textContent`, `setMultilineText()`, atau `setAttribute()` tanpa merangkai string HTML dari input pengguna.

## Teknologi, Struktur, dan API

- **Backend**: PHP 8.3, CodeIgniter 4 (`^4.7`) dengan auto-routing dimatikan, MariaDB 11, Apache (`DocumentRoot /var/www/html/public`).
- **Frontend**: HTML modular, CSS modular, native ES modules, Material 3 Web Components (`material` `^3.15.1`), Chart.js (`^4.4`). Bun dipakai untuk memasang paket dan menyalin aset vendor ke `public/assets/vendor/` (gitignored).

<details>
<summary>Struktur direktori</summary>

```text
.github/
├── ISSUE_TEMPLATE/         Template laporan bug dan usulan fitur
├── PULL_REQUEST_TEMPLATE.md
└── workflows/ci.yml        Lint PHP/JS dan unit test otomatis
docker/
├── Dockerfile              Image PHP 8.3 + Apache + Bun
└── entrypoint.sh           Inisialisasi runtime, permission, dan aset vendor
app/
├── Config/                 Rute, filter, aplikasi, cookie, keamanan, sesi
├── Controllers/
│   ├── Api/                Endpoint JSON per domain (Auth, Task, Attendance, Journal, Audit, Recap, dll.)
│   ├── Admin*Controller.php Ekspor CSV, template impor, dan cetak rekap
│   ├── DailyJournalPrintController.php
│   ├── FileController.php  Lampiran tugas privat dengan cek akses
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
├── browser/                Skenario Playwright (port uji 8081)
└── _support/               Helper pendukung unit test (ConfigReader)
writable/uploads/
├── tasks/                  Penyimpanan privat lampiran tugas
└── attendance-signatures/  Penyimpanan privat gambar paraf/TTD
```

</details>

<details>
<summary>Ringkasan halaman dan endpoint API</summary>

Seluruh respons API JSON menyertakan objek `ok` dan `csrf` (`name`, `hash`, `header`). Mutasi menerima form POST atau JSON dan wajib mengirim header `X-CSRF-TOKEN`.

| Path halaman | Akses | Fungsi |
| --- | --- | --- |
| `/`, `/login`, `/profile`, `/announcements`, `/audit` | Publik / login | Gerbang, profil, pengumuman, audit sesuai `PklAccess` |
| `/journal` (`/daily-journal` dialihkan 302) | Login sesuai penugasan | Catatan harian gabungan dan pengesahan TTD |
| `/tasks`, `/tasks/create`, `/tasks/edit/:id`, `/attendance` | Siswa | Jurnal kegiatan dan absensi pribadi |
| `/admin/dashboard`, `/admin/monitor`, `/admin/attendance`, `/admin/recap`, `/admin/export`, `/admin/audit` | Guru pembimbing / pembimbing PKL | Pemantauan, verifikasi, absensi, rekap, ekspor/impor, audit |
| `/admin/users`, `/admin/settings` | Koordinator | Manajemen akun, penugasan, hari libur, branding, pengumuman |

| Grup | Endpoint | Akses |
| --- | --- | --- |
| Sesi dan publik | `GET /api/session`, `GET /api/branding`, `POST /api/auth/login`, `POST /api/auth/logout` | Publik / tamu / login |
| Profil dan notifikasi | `GET /api/profile`, `POST /api/profile/password`, `GET /api/notifications`, `POST /api/notifications/read`, `GET /api/announcements`, `GET /api/audit` | Login |
| Catatan harian | `GET /api/daily-journal`, `POST /api/daily-journal/comments` | Sesuai `PklAccess` (komentar khusus staf) |
| Tugas dan absensi siswa | `GET/POST /api/tasks`, `GET/POST /api/tasks/:id`, `POST /api/tasks/:id/delete`, `GET /api/tasks/:id/history`, `GET/POST /api/attendance`, `GET /api/attendance/:id/history` | Siswa |
| Pemantauan dan absensi staf | `GET /api/admin/dashboard`, `GET /api/admin/monitor`, `GET /api/admin/monitor/:id/history`, `GET /api/admin/attendance`, `GET /api/admin/attendance/:id/history`, `GET /api/admin/attendance/recap`, `GET /api/admin/audit` | Guru pembimbing / pembimbing PKL |
| Mutasi verifikasi dan TTD | `POST /api/admin/monitor/verify/:id`, `POST /api/admin/monitor/delete/:id`, `POST /api/admin/attendance`, `POST /api/admin/attendance/:id`, `POST /api/admin/attendance/:id/sign`, `POST /api/admin/attendance/sign-batch` | Pembimbing PKL (siswa penugasan) |
| Ekspor dan impor CSV | `GET /api/admin/{monitor,attendance}/export-preview`, `POST /api/admin/attendance/import-preview`, `POST /api/admin/attendance/import` | Preview staf; impor khusus pembimbing PKL |
| Koordinator | `GET/POST /api/admin/users*`, `GET/POST /api/admin/holidays*`, `POST /api/admin/settings/{skip-off-days,branding}`, `POST /api/admin/announcements*` | Koordinator |
| Berkas privat dan cetak | `GET /files/task/:id`, `GET /files/attendance-signature/:id`, `GET /journal/print`, `GET /admin/{monitor,attendance}/export`, `GET /admin/attendance/import-template`, `GET /admin/attendance/recap/print` | Dilindungi filter auth dan `PklAccess` |

</details>

## Pengujian

Pemeriksaan aman pada container aktif:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

> [!IMPORTANT]
> Jangan menjalankan `composer test` pada container aktif karena mencakup tes database framework. Suite `tests/integration/` hanya boleh berjalan pada container sekali pakai dengan `ATTENDANCE_TEST_DB=1`, host `tugasmot-attendance-test-db`, dan database `attendance_test` (driver `MySQLi`, prefix kosong).

```bash
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 php tests/integration/prepare.php"
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/integration"
```

Skenario Playwright di `tests/browser/` menargetkan aplikasi uji di `http://localhost:8081`: `attendance.cjs`, `attendance-editor.cjs`, `attendance-ui.cjs`, `pkl-workflow.cjs`, dan `attendance-transfer.cjs`. Jalankan suite integrasi terlebih dahulu agar fixture kembali bersih.

## Deployment dan Troubleshooting

Cadangkan MariaDB dan direktori `writable/uploads/` secara privat sebelum memperbarui aplikasi, lalu jalankan migrasi tanpa seeder atau reset:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
```

Untuk lingkungan produksi: jalankan di belakang reverse proxy HTTPS, set `CI_ENVIRONMENT=production`, `app.forceGlobalSecureRequests=true`, `cookie.secure=true`, isi `encryption.key`, ganti seluruh kredensial demo, dan batasi akses langsung ke port `8080` serta `writable/`.

<details>
<summary>Troubleshooting umum</summary>

- **Aplikasi tidak terbuka**: periksa `docker compose ps`, `docker compose logs app db`, dan pastikan `.env` mengarah ke layanan database yang tepat.
- **Error `Disposable attendance database required.`**: `ATTENDANCE_TEST_DB=1` belum aktif atau konfigurasi grup `tests` tidak menunjuk pasangan `tugasmot-attendance-test-db` dan `attendance_test`.
- **Login ditolak `429`**: batas 5 kali/menit per IP+identitas atau 20 kali/menit per IP tercapai. Tunggu satu menit.
- **Mutasi ditolak `403` CSRF**: muat ulang sesi untuk mendapatkan hash terbaru dari field `csrf`, lalu kirim pada header `X-CSRF-TOKEN`.
- **HTTP `409` saat simpan absensi atau impor**: `version` catatan berubah, tanggal duplikat, atau file/token pratinjau impor berubah. Muat ulang data atau periksa ulang CSV.
- **Komponen Material atau grafik kosong**: jalankan `bun install --frozen-lockfile && bun run sync:material && bun run sync:chartjs` di dalam container.
- **Unggahan ditolak**: lampiran tugas maksimal 5 MiB (JPG/PNG/WebP/PDF) dan CSV impor maksimal 1 MiB (`.csv` UTF-8).

</details>

## Kontribusi dan Lisensi

Baca [AGENTS.md](AGENTS.md) untuk konvensi arsitektur, otorisasi, dan frontend. Gunakan pesan commit Conventional Commits dan sertakan pemeriksaan yang relevan (PHP lint, unit test, serta integrasi/browser di database uji bila menyentuh API, migrasi, atau UI). Jangan menyertakan `.env`, dump database, lampiran privat, atau data nyata di commit.

Proyek ini menggunakan lisensi MIT. Lihat [LICENSE](LICENSE).
