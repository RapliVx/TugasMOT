# AGENTS.md

Panduan teknis untuk AI agent yang bekerja pada repositori **TugasMOT**.

## Ringkasan Proyek

**TugasMOT** adalah aplikasi web pelaporan dan verifikasi tugas berbasis mobile-first (`480px` app shell) berbahasa Indonesia dengan arsitektur **Frontend HTML Modular + Backend PHP JSON API**.

- **Siswa (`role: student`)**: mencatat jurnal kegiatan, absensi sendiri, membaca hasil pengesahan/TTD dan catatan bimbingan pada `/journal`, memperbaiki revisi, serta mengelola tugas pending.
- **Guru pembimbing (`role: teacher`)**: membaca dan memantau siswa dengan `teacher_id` yang sesuai, memberi catatan; tidak dapat mengesahkan absensi atau memverifikasi kegiatan.
- **Pembimbing PKL (`role: supervisor`)**: memantau siswa dengan `supervisor_id` yang sesuai, memverifikasi kegiatan, mengelola absensi, menggambar TTD per catatan, dan memberi catatan.
- **Koordinator (`is_coordinator`)**: izin tambahan guru/pembimbing untuk mengelola akun, penugasan, pengaturan, dan pengumuman; bukan peran keempat dan tidak melewati batas penugasan siswa. `PklAccess` menjadi acuan otorisasi. Peran lama `admin`/`user` dikonversi migrasi `000009` dan `000012`; kolom `users.role` dibatasi ke `student`, `teacher`, `supervisor`. Istilah anggota/pengurus pada bagian historis di bawah tidak berarti akses global.

---

## Tech Stack & Environment

- **Backend**: PHP 8.3 + CodeIgniter 4 (`^4.7`), auto-routing dimatikan (`$routes->setAutoRoute(false)`), menyediakan JSON API di `/api/*`, serving HTML shell `public/app.html`, file lampiran privat `/files/task/:num`, dan export CSV `/admin/monitor/export`.
- **Database**: MariaDB 11 (`tugasmot`), session disimpan di tabel `ci_sessions` (`cookieName: tugasmot_session`).
- **Frontend**: Pure HTML modular templates (`public/app.html`, `public/modules/`, & `public/templates/components/`), Web Components Material 3 (`material` `^3.15.1`, theme `ocean`), modular CSS (`public/assets/css/`), dan native ES module JS (`public/assets/js/`) **tanpa perlu build Bun** agar edit HTML/CSS/JS langsung aktif saat refresh atau via dev hot-reload (`/api/dev/stamp`).
- **Container**: Docker Compose (`docker-compose.yml`):
  - `tugasmot-app`: PHP 8.3 + Apache (`DocumentRoot /var/www/html/public`), port `8080:80` (`http://localhost:8080`, juga mengizinkan hostname `192.168.100.52` di `app/Config/App.php`).
  - `tugasmot-db`: MariaDB 11, port `127.0.0.1:3306:3306`.

---

## Struktur File Penting

- `app/Config/Routes.php`: Definisi rute shell HTML, download file/CSV, dan grup JSON API `/api/*`.
- `app/Config/Filters.php`: Filter global (`csrf`, `invalidchars`, `securityheaders`) dan alias (`auth`, `guest`, `role`).
- `app/Controllers/`
  - `AppController.php`: Menyajikan shell HTML (`public/app.html`) dan endpoint `/api/dev/stamp` (khusus `development`) untuk dev hot-reload.
  - `AdminMonitorController.php`: Export CSV (`/admin/monitor/export`).
  - `AdminAttendanceController.php`: Export CSV dan template impor absensi.
  - `AdminAttendanceRecapController.php`: Halaman cetak/PDF rekap absensi bulanan (`/admin/attendance/recap/print`).
  - `FileController.php`: Pengiriman berkas lampiran privat (`/files/task/:num`) dengan cek otorisasi.
  - `Api/`: Seluruh endpoint JSON API dengan sinkronisasi token CSRF otomatis:
    - Inti: `BaseApiController`, `AuthApiController`, `TaskApiController`, `ProfileApiController`, `PasswordApiController`, `AdminMonitorApiController`, `AttendanceApiController`/`AdminAttendanceApiController`, `AdminAttendanceTransferApiController`.
    - Fitur tambahan: `AdminDashboardApiController`, `AdminUserApiController`, `HolidayApiController`, `AnnouncementApiController`, `NotificationApiController`, `AttendanceRecapApiController`, `AuditApiController`.
- `app/Models/` (`UserModel.php`, `TaskModel.php`, `TaskLogModel.php`, `AttendanceModel.php`, `HolidayModel.php`, `AnnouncementModel.php`, `SettingModel.php`): Query database, ringkasan/KPI, verifikasi, hapus, dan audit log (`task_logs`/`attendance_logs`).
- `app/Libraries/` (`AttendanceRules.php`, `AttendanceExport.php`, `AttendanceImport.php`, `AttendanceRecap.php`, `TaskExport.php`, `CsvReport.php`, `UserRules.php`, `AnnouncementRules.php`, `PdfReport.php`): Domain dan validasi bersama.
- `app/Helpers/tugasmot_helper.php`: Helper `task_status_meta()`, `format_id_datetime()`, `user_initials()`, dan `remove_task_attachment()`.
- `app/Database/Migrations/` & `app/Database/Seeds/DatabaseSeeder.php`: Skema tabel (`users` termasuk `username` dan `auth_version`, `tasks`, `task_logs`, `ci_sessions`, `attendances`, `attendance_logs`, `holidays`, `announcements`, `settings`) dan data awal.
- `public/`
  - `app.html`: Shell utama aplikasi (`480px` mobile, full-width desktop) yang memuat CSS, slot `#app-nav-slot`, manifest PWA, & native ES modules.
  - `manifest.webmanifest`, `sw.js`, `assets/icons/`: Dukungan PWA. Service worker hanya mencache app-shell statis; API, lampiran, ekspor, dan halaman terautentikasi tidak pernah dicache.
  - `templates/components/`: Template HTML reusable (`topbar.html`, `app-nav.html`, `alert-banner.html`, `page-intro.html`, `status-tile.html`, `kpi-card.html`, `task-card.html`, `empty-state.html`, `fab-create.html`, `delete-dialog.html`, `filter-dialog.html`, `verify-dialog.html`, `history-dialog.html`, `profile-info-row.html`).
  - `modules/{login,tasks,task-form,admin-monitor,admin-export,admin-dashboard,admin-users,admin-recap,admin-audit,admin-settings,announcements,attendance,admin-attendance,profile,error}/`: Setiap modul halaman menyatukan `page.html` dan `page.js`. Rute dan import halaman tetap didaftarkan eksplisit di `assets/js/app.js`, bukan auto-discovery.
  - `assets/css/` (`app.css`, `tokens.css`, `connected-shape.css`, `layout.css`, `components.css`, `forms-dialogs.css`, `pages.css`, `attendance.css`, `export.css`, `features.css`): Modular CSS native bersama dengan `@import` langsung.
  - `assets/js/` (`app.js`, `core/{material,templates,api,state,preload,dev-reload,pwa}.js`, `shared/{theme,shell,dialogs,task-list,connected-shape,notifications,charts,attendance,attendance-dialog}.js`): Infrastruktur dan helper UI bersama, dimuat sebagai native ES modules tanpa bundler.
  - Loader template memakai path `modules/<nama>/page.html` untuk halaman dan `components/<nama>.html` untuk komponen bersama. `AppController` menyisipkan HTML dari `templates/` dan `modules/` ke shell; loader tetap mendukung fallback fetch.
  - `assets/vendor/material/`: Salinan `node_modules/material/dist` (gitignored, otomatis disalin oleh `docker-entrypoint.sh` atau `bun run sync:material`).
  - `assets/theme-init.js`: Script sinkron sebelum render untuk mencegah kedipan mode terang/gelap serta menetapkan `data-device="mobile" | "desktop"` (deteksi User Agent PC/Android terlebih dahulu dengan fallback DPI/pointer).
- `writable/uploads/tasks/`: Penyimpanan privat lampiran tugas (tidak boleh diakses langsung dari `public/`).

---

## Aturan Bisnis & Keamanan

1. **Alur Status Tugas (`tasks.status`)**:
   - Tugas baru selalu berstatus `pending`.
   - Anggota hanya boleh mengubah tugas berstatus `pending` atau `revision`. Jika tugas `revision` diperbarui, status otomatis kembali menjadi `pending`, dan `verified_by` / `verified_at` di-reset menjadi `NULL` (sedangkan `admin_note` lama tetap dipertahankan dengan label `Catatan Pengurus Sebelumnya`).
   - Anggota hanya boleh menghapus tugas berstatus `pending` (`deleteOwnedPending`).
   - Admin dapat menghapus tugas dengan status apa pun melalui `POST /api/admin/monitor/delete/:num` (`deleteByAdmin`), sekaligus menghapus lampiran fisiknya.
   - Tugas `approved` bersifat final bagi anggota (tidak bisa diubah atau dihapus).
   - Admin memverifikasi tugas ke `approved` atau `revision`. Jika memilih `revision`, `admin_note` wajib diisi (maksimal `2000` karakter).
   - Setiap pembuatan, pembaruan, dan verifikasi wajib mencatat riwayat di `task_logs` dalam transaksi database.
2. **Lampiran Bukti**:
   - Opsional, maksimal `5 MB` (`5_242_880` byte), tipe yang diizinkan: `image/jpeg`, `image/png`, `image/webp`, `application/pdf` (divalidasi di client sebelum upload dan di server).
   - Nama berkas diacak saat disimpan ke `writable/uploads/tasks/`. Lampiran lama dihapus saat diganti, saat opsi `remove_attachment` dicentang, atau saat tugas dihapus.
   - Hanya pemilik tugas atau `admin` yang dapat mengakses `/files/task/:num`.
3. **Keamanan & Header**:
   - CSRF aktif secara global (`session` driver, token `csrf_tugasmot`, regenerasi per submit). Klien API mengirim header `X-CSRF-TOKEN` dan memperbarui hash dari field `csrf` di setiap respons JSON.
   - `SecurityHeadersFilter` menerapkan `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, dan CSP ketat (`script-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`).
   - Export CSV menggunakan `CsvReport::cell()` untuk mencegah CSV formula injection serta menyertakan UTF-8 BOM.

---

## Konvensi Frontend & Catatan Penting

- **Tanpa Build Step Wajib**: Edit langsung pasangan `page.html` / `page.js` di `public/modules/<nama>/`, komponen `.html` di `public/templates/components/`, shell `public/app.html`, CSS bersama di `public/assets/css/`, dan JS bersama di `public/assets/js/`, lalu refresh browser (atau biarkan `dev-reload.js` me-refresh otomatis saat `CI_ENVIRONMENT=development`).
- **Dilarang memakai inline `<script>`, `<style>`, atau inline event handler** di HTML karena diblokir oleh CSP `script-src 'self'`.
- **Anti-XSS Template Binding**: Selalu isi data dinamis ke node template menggunakan `textContent` / `setMultilineText()` / `setAttribute()`, jangan merangkai string HTML dari input pengguna.
- **Material 3 Web Components (`material` v3.15.1)**:
  - Shadow DOM pada elemen seperti `m-button`, `m-icon-button`, dan `m-card` tidak mewarisi CSS dokumen global. Gaya ikon `.material-symbols-outlined` dan penyesuaian kartu disuntikkan melalui `registerStyles()` di `public/assets/js/core/material.js` memakai `s_ripple` dan `s_card` dari `public/assets/vendor/material/elements/styles.js`.
  - **Aturan `m-dialog`**: `m-dialog:not([open])::part(dialog)` wajib mempertahankan `display: none; pointer-events: none;`, dan `display: flex` hanya diterapkan pada `m-dialog[open]::part(dialog)`.
  - **Aturan `m-chips`**: Gunakan hanya event `change` pada `m-chips[data-filter-chips]` (jangan pasang listener `click` terpisah pada `m-chip`) agar `history.pushState` dan fetch API tidak berjalan ganda.
  - **Helper Connected Shape (`data-connected` & `shared/connected-shape.js`)**: Kelompok 1D cukup memakai atribut `data-connected="row" | "col"` (`connected-shape.css`), sedangkan grid responsif 2D (`.kpi-grid`, `.task-list` desktop 2–3 kolom / mobile 1 kolom) memakai `data-connected="grid"` + `observeConnectedShapes(container)` agar sudut luar tetap `20px` dan sudut dalam bersebelahan `6px` secara otomatis.
- **Gaya Visual & Copywriting**:
  - Tata letak adaptif berbasis perangkat (`data-device="mobile" | "desktop"` dari `theme-init.js` via UA PC/Android lalu fallback DPI): `480px` app shell + bottom bar pada mobile (atau viewport sempit `< 720px`), serta penuh satu layar browser pada desktop PC (`>= 720px` dengan sidebar navigasi kiri + grid kartu 2–3 kolom), dengan dukungan mode terang dan gelap (`data-theme="ocean"`, `data-theme-mode="light" | "dark"`).
  - Seluruh teks UI berbahasa Indonesia yang jelas. Hindari penggunaan emoji dekoratif dan karakter em dash.

---

## Catatan Harian PKL dan TTD

- `/journal` (alias `/daily-journal`), API `DailyJournalApiController`, modul `public/modules/journal/`, cetak `DailyJournalPrintController` dengan stylesheet eksternal `journal-print.css`.
- Gabungkan absensi, kegiatan, TTD aktif, dan komentar `pkl_comments` per siswa/tanggal; kegiatan dan absensi tetap domain/status terpisah. Pengesahan absensi tidak otomatis menyetujui kegiatan.
- TTD gambar baru per catatan melalui `shared/attendance-signature.js`, `AttendanceSignatureApiController`, `AttendanceSignature::png`, dan `AttendanceModel::signEntry`. Tombol `Paraf` per kartu dan checkbox/tombol `Paraf semua` memakai satu gambar per sesi dialog; `sign-batch` memanggil `signEntry` per record sehingga item gagal masuk `failed[]` tanpa membatalkan sisanya. Simpan PNG privat di `attendance_signatures` bersama identitas, waktu WIB, snapshot, versi absensi, serta audit dalam satu transaksi. Jangan membuat stempel massal atau memakai ulang gambar tersimpan.
- TTD hanya aktif pada versi absensi yang cocok; koreksi mengharuskan penandatanganan baru tanpa menghapus riwayat lama. `/files/attendance-signature/:id` memeriksa akses penugasan dan mengirim `private, no-store`.
- Gunakan `PklAccess::scope`/`assertStudent` pada semua daftar, detail, lampiran, ekspor, audit, dan mutasi. Guru read-only selain catatan; penandatanganan/verifikasi hanya pembimbing PKL siswa tersebut.
- Migrasi `000008` sampai `000012` menambah peran/penugasan, konversi peran lama, komentar, TTD, dan constraint peran kanonik. Jangan seed/reset database aktif. `000009` dan `000012` menolak rollback data otomatis.
- Tes `PklWorkflowTest`, `AttendanceSignatureTest`, dan browser `tests/browser/pkl-workflow.cjs` hanya pada lingkungan uji sekali pakai; PHP fixture melepas penugasan akun browser tambahan dari pembimbing fixture agar roster deterministik.

## Absensi Harian

- Shell `/attendance` untuk anggota dan `/admin/attendance` untuk pengurus; item Absensi pada navigasi kedua role.
- Domain `app/Libraries/AttendanceRules.php`, persistence `app/Models/AttendanceModel.php`, API `AttendanceApiController.php` / `AdminAttendanceApiController.php`. Tabel terpisah `attendances` dan `attendance_logs` ditambahkan migrasi `2026-12-22-000006_CreateAttendanceTables.php`.
- Satu absensi per anggota/tanggal (unique DB), timezone Asia/Jakarta, tanpa tanggal/waktu masa depan. Anggota hanya mengirim milik sendiri untuk hari ini dan selalu `pending`; `attendance_date` wajib cocok hari server untuk menolak form usang setelah tengah malam.
- Jenis `present`: `pending` / `approved` melalui popup keputusan. Jenis `leave`: `pending` / `approved` / `rejected`, alasan wajib. Kombinasi `present + rejected` tidak valid.
- Pengurus menambah catatan hanya untuk anggota aktif, tetapi dapat mengoreksi catatan nonaktif yang sudah ada. Pemilik tidak dapat diganti. Keputusan eksplisit wajib; catatan wajib setiap koreksi/penolakan, maksimal 2000 karakter. Kembali pending mengosongkan reviewer/waktu keputusan.
- Semua mutasi dan snapshot audit satu transaksi. Update memakai conditional `version`; duplikasi dan versi usang HTTP 409. Tidak ada endpoint hapus, checkout, lampiran, GPS, atau alpha/terlambat otomatis.
- API anggota GET/POST `/api/attendance`, GET `/api/attendance/:id/history`; admin GET/POST `/api/admin/attendance`, POST `/api/admin/attendance/:id`, GET `/api/admin/attendance/:id/history`. Filter roster `attendance_date`, `user_id`, `status` (termasuk `missing`), `type`, `search`, `page`; riwayat pribadi `month`, `page`; 20 baris/halaman.
- Rekap bulanan: `AttendanceRecap::build()` dan GET `/api/admin/attendance/recap` (`month=YYYY-MM`, `user_id` opsional) serta halaman cetak `/admin/attendance/recap/print` (HTML cetak, bukan PDF biner). Hari libur disimpan di tabel `holidays`; opsi `attendance_skip_off_days` di tabel `settings` membuat `AttendanceExport::records()` melewati Sabtu, Minggu, dan hari libur (tidak dihitung "Belum Absen"). Jangan mengubah `AttendanceRules::normalize` untuk opsi ini.
- Frontend `public/modules/{attendance,admin-attendance}/`, helper `shared/attendance.js`, editor `shared/attendance-dialog.js`, CSS `attendance.css`. GET tanpa cache/dedup/prefetch, response generation guard, refresh visibility/midnight. Popup edit mengikuti verifikasi tugas: ringkasan, `m-radios`, `m-text-field`, validasi inline, `setFormLoading`, flash sukses, refresh daftar. Catatan lama hanya ditampilkan sebagai konteks, bukan diisi ulang sebagai alasan koreksi. Konfirmasi hadir, koreksi, dan keputusan izin melalui popup yang sama. Filter tanggal dan pencarian anggota tampil inline di halaman absensi; rekap memakai kontrol bulan/anggota inline. Data dinamis hanya node teks.
- Tes unit domain dan integrasi MariaDB di `tests/integration/`. Integrasi opt-in `ATTENDANCE_TEST_DB=1`, wajib database `attendance_test` pada host `tugasmot-attendance-test-db`; jangan jalankan pada database aktif. Lihat README untuk bootstrap/perintah.
- Deployment hanya `php spark migrate` setelah backup privat. Jangan seed ulang atau reset database aktif, tugas, ataupun lampiran.

## Fitur Pengurus, Akun, dan PWA

- Manajemen pengguna `/admin/users` (`AdminUserApiController`): tambah, ubah, aktif/nonaktif, reset kata sandi, hapus hanya untuk akun tanpa riwayat tugas/absensi. Jangan izinkan pengurus menonaktifkan/menurunkan/menghapus akun sendiri atau menghilangkan pengurus aktif terakhir. Validasi di `UserRules`.
- Ganti kata sandi sendiri di profil via `POST /api/profile/password` (`PasswordApiController`). Perubahan kata sandi, penonaktifan akun, atau reset oleh pengurus menaikkan `users.auth_version`; `AuthFilter` membandingkan `auth_version` sesi dan mengakhiri sesi lain (401 API / redirect login).
- Hari libur, opsi lewati akhir pekan/libur, dan branding login dikelola di `/admin/settings`. Branding publik dibaca `GET /api/branding` dan dipakai halaman login.
- Pengumuman: tabel `announcements`, API `AnnouncementApiController` (pengurus CRUD di `/api/admin/announcements*`, anggota membaca aktif di `/api/announcements`), halaman `/announcements`.
- Notifikasi ringan: `GET /api/notifications` dan `POST /api/notifications/read` (penanda baca disimpan di sesi per pengguna). Jangan menambah tabel notifikasi.
- Dashboard `/admin/dashboard`: `AdminDashboardApiController` (KPI, tren tugas 14 hari, absensi hari ini, tren kehadiran 7 hari). Grafik memakai Chart.js (`chart.js` `^4.4`, build UMD di `public/assets/vendor/chartjs/chart.umd.min.js`, disalin oleh `bun run sync:chartjs` / entrypoint) dan dibungkus `shared/charts.js` (dimuat dinamis, mengikuti mode terang/gelap, `destroyAllCharts()` dipanggil saat pergantian peran).
- Audit gabungan `/audit` (semua login, dibatasi `PklAccess`) dan `/admin/audit` (pengurus): `AuditApiController` membaca `task_logs` dan `attendance_logs` (read-only, 20 baris/halaman, filter `type`, `date_from`, `date_to`, `page`).
- PWA: `public/manifest.webmanifest`, `public/sw.js`, `public/assets/icons/`. Service worker hanya mencache app-shell statis; jangan pernah mencache `/api/*`, `/files/*`, `/admin/*`, ekspor, atau respons terautentikasi. Tombol pasang memakai event `beforeinstallprompt` (`core/pwa.js`).
- `app/Config/App.php` menggabungkan hostname tambahan dari env `app.allowedHostnames` (dipisah koma) agar tidak perlu edit PHP saat IP LAN berubah.

## Ekspor dan Impor

- SPA pengurus `/admin/export`, modul `public/modules/admin-export/`, CSS `export.css`. Menu Ekspor dan tombol monitoring menuju halaman ini; unduhan tetap endpoint CSV tersendiri.
- `TaskExport` / `AttendanceExport` menyediakan filter tervalidasi, anggota, dan baris yang dipakai bersama oleh preview JSON serta download. `CsvReport` menangani BOM/pengutipan/formula injection. Preview maksimal 10 baris tetapi total dan unduhan seluruh hasil filter, tanpa pagination UI. CSV absensi maksimal 366 hari, tidak boleh masa depan, menggunakan WIB serta placeholder Belum Absen bagi anggota aktif. Riwayat nonaktif hanya tanggal dengan catatan.
- API GET `/api/admin/{monitor,attendance}/export-preview`; CSV GET `/admin/{monitor,attendance}/export`. Template GET `/admin/attendance/import-template`. Seluruh rute khusus admin; JSON preview tidak dicache.
- `AttendanceImport`: UTF-8, maksimal 1 MiB, tanpa batas jumlah baris, header 18 kolom `AttendanceExport::HEADERS` (format lama 7 kolom `username,attendance_date,type,status,check_in_at,reason,admin_note` tetap diterima); parser mendukung koma/titik koma serta quoted multiline. Pakai `AttendanceRules::normalize`, jangan melonggarkan aturan domain. Preview POST `/api/admin/attendance/import-preview` dengan `csv_file`, tidak menyimpan apa pun; baris ditandai `existing` bila pasangan anggota/tanggal sudah ada.
- Konfirmasi POST `/api/admin/attendance/import` memerlukan file identik, `preview_token` berbasis sesi (15 menit), dan `confirmed=1`, lalu validasi ulang. `AttendanceModel::importEntries()` memakai satu transaksi seluruh batch dan audit: baris dengan `existing_id` diperbarui (versi naik, TTD lama tidak aktif, audit `updated`), baris baru ditambahkan (audit `created`), dan respons berisi `imported` serta `updated`. Kesalahan/konflik rollback total. Tidak ada migrasi tambahan.
- Frontend membatalkan link unduhan saat filter berubah dan token konfirmasi saat file berubah; generation guard mencegah preview usang. Data CSV selalu melalui node teks, tabel lebar hanya scroll di kontainer. Browser disposable: `tests/browser/attendance-transfer.cjs` setelah suite integrasi mereset fixture.

## Perintah Pengembangan & Verifikasi

```bash
# Sinkronkan ulang aset Material bila package.json diperbarui
docker exec tugasmot-app bash -c "cd /var/www/html && bun run sync:material"

# Cek sintaks seluruh berkas PHP aplikasi
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Lihat daftar rute aktif
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"

# Jalankan unit test kesehatan dan struktur frontend (tanpa laporan coverage)
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage tests/unit"
```
