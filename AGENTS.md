# AGENTS.md

Panduan teknis untuk AI agent yang bekerja pada repositori **TugasMOT**.

## Ringkasan Proyek

**TugasMOT** adalah aplikasi web pelaporan dan verifikasi tugas berbasis mobile-first (`480px` app shell) berbahasa Indonesia.

- **Anggota (`role: user`)**: menyetor laporan tugas selesai beserta lampiran bukti opsional, memfilter status tugas, memperbaiki tugas berstatus revisi, dan menghapus tugas yang masih pending.
- **Pengurus (`role: admin`)**: memantau KPI dan daftar tugas seluruh anggota, memeriksa lampiran, melakukan verifikasi (`approved` / `revision`), menghapus tugas, memfilter data (status, anggota, rentang tanggal), dan mengekspor laporan ke CSV.

---

## Tech Stack & Environment

- **Backend**: PHP 8.3 + CodeIgniter 4 (`^4.7`), auto-routing dimatikan (`$routes->setAutoRoute(false)`).
- **Database**: MariaDB 11 (`tugasmot`), session disimpan di tabel `ci_sessions` (`cookieName: tugasmot_session`).
- **Frontend**: Web components Material 3 dari paket `material` (`^3.15.1`, theme `ocean`), custom CSS (`resources/css/app.css`), dan vanilla ES module JS (`resources/js/app.js`).
- **Asset Bundler**: Bun (`bun build` via `package.json`).
- **Container**: Docker Compose (`docker-compose.yml`):
  - `tugasmot-app`: PHP 8.3 + Apache (`DocumentRoot /var/www/html/public`), port `8080:80` (`http://localhost:8080`, juga mengizinkan hostname `192.168.100.52` di `app/Config/App.php`).
  - `tugasmot-db`: MariaDB 11, port `127.0.0.1:3306:3306`.

---

## Struktur File Penting

- `app/Config/Routes.php`: Definisi seluruh rute aplikasi.
- `app/Config/Filters.php`: Filter global (`csrf`, `invalidchars`, `securityheaders`) dan alias (`auth`, `guest`, `role`).
- `app/Controllers/`
  - `Home.php`: Redirect sesuai status login dan role.
  - `AuthController.php`: Login (`/login`), rate limiting login (`5` percobaan per menit), logout (`POST /logout`).
  - `TaskController.php`: CRUD tugas milik anggota (`/tasks`, `/tasks/create`, `/tasks/store`, `/tasks/edit/:num`, `/tasks/update/:num`, `/tasks/delete/:num`).
  - `AdminMonitorController.php`: Monitoring (`/admin/monitor`), verifikasi (`/admin/monitor/verify/:num`), hapus tugas (`/admin/monitor/delete/:num`), dan export CSV (`/admin/monitor/export`).
  - `ProfileController.php`: Halaman profil & ringkasan aktivitas (`/profile`).
  - `FileController.php`: Pengiriman berkas lampiran privat (`/files/task/:num`) dengan cek otorisasi.
- `app/Models/`
  - `UserModel.php`: Query user aktif, daftar anggota, dan update `last_login_at`.
  - `TaskModel.php`: Query tugas anggota, ringkasan status, KPI admin, filter monitoring, dan aksi update/verifikasi/hapus.
  - `TaskLogModel.php`: Pencatatan audit log (`created`, `updated`, `approved`, `revision`).
- `app/Helpers/tugasmot_helper.php`: Helper `task_status_meta()`, `format_id_datetime()`, `user_initials()`, dan `ui_component()` untuk merender partial/komponen HTML secara terisolasi.
- `app/Database/Migrations/` & `app/Database/Seeds/DatabaseSeeder.php`: Skema tabel (`users`, `tasks`, `task_logs`, `ci_sessions`) dan data awal.
- `app/Views/`
  - `layouts/main.php` & `layouts/partials/` (`head.php`, `topbar.php`, `bottom_nav.php`, `flash_messages.php`): Shell utama `480px`, Top App Bar, Bottom Navigation Bar, flash alert & snackbar.
  - `components/` (`page_intro.php`, `alert_banner.php`, `status_strip.php`, `kpi_grid.php`, `filter_chips.php`, `attachment_link.php`, `admin_note_box.php`, `task_card.php`, `delete_dialog.php`, `empty_state.php`, `form_loading.php`): Komponen template HTML yang dipakai ulang lintas halaman.
  - `auth/login.php`: Halaman login.
  - `tasks/index.php` & `tasks/form.php`: Daftar tugas anggota dan form setor/ubah tugas.
  - `admin/monitor.php` & `admin/partials/` (`filter_dialog.php`, `verify_dialog.php`): Dashboard monitoring admin, dialog filter lanjutan, dan dialog verifikasi.
  - `profile/index.php` & `profile/partials/info_row.php`: Profil akun (hero, info rows, ringkasan aktivitas, logout sesi).
  - `errors/html/error_403.php` & `errors/html/error_404.php`: Halaman akses ditolak (403) dan tidak ditemukan (404) yang selaras dengan CSP.
- `resources/js/` (`app.js`, `core/material.js`, `modules/theme.js`, `modules/filter-navigation.js`, `modules/dialogs.js`, `modules/forms.js`) & `resources/css/` (`app.css`, `tokens.css`, `layout.css`, `components.css`, `forms-dialogs.css`, `pages.css`): Sumber frontend modular yang dikompilasi ke `public/assets/app.js` dan `public/assets/app.css`.
- `public/assets/theme-init.js`: Script sinkron sebelum render untuk mencegah kedipan mode terang/gelap.
- `writable/uploads/tasks/`: Penyimpanan privat lampiran tugas (tidak boleh diakses langsung dari `public/`).

---

## Aturan Bisnis & Keamanan

1. **Alur Status Tugas (`tasks.status`)**:
   - Tugas baru selalu berstatus `pending`.
   - Anggota hanya boleh mengubah tugas berstatus `pending` atau `revision`. Jika tugas `revision` diperbarui, status otomatis kembali menjadi `pending`, dan `verified_by` / `verified_at` di-reset menjadi `NULL`.
   - Anggota hanya boleh menghapus tugas berstatus `pending` (`deleteOwnedPending`).
   - Admin dapat menghapus tugas dengan status apa pun melalui `/admin/monitor/delete/:num` (`deleteByAdmin`), sekaligus menghapus lampiran fisiknya.
   - Tugas `approved` bersifat final bagi anggota (tidak bisa diubah atau dihapus).
   - Admin memverifikasi tugas ke `approved` atau `revision`. Jika memilih `revision`, `admin_note` wajib diisi (maksimal `2000` karakter).
   - Setiap pembuatan, pembaruan, dan verifikasi wajib mencatat riwayat di `task_logs` dalam transaksi database.
2. **Lampiran Bukti**:
   - Opsional, maksimal `5 MB` (`5_242_880` byte), tipe yang diizinkan: `image/jpeg`, `image/png`, `image/webp`, `application/pdf`.
   - Nama berkas diacak saat disimpan ke `writable/uploads/tasks/`. Lampiran lama dihapus saat diganti atau saat tugas dihapus.
   - Hanya pemilik tugas atau `admin` yang dapat mengakses `/files/task/:num`.
3. **Keamanan & Header**:
   - CSRF aktif secara global (`session` driver, token `csrf_tugasmot`, regenerasi per submit).
   - `SecurityHeadersFilter` menerapkan `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, dan CSP ketat (`script-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`).
   - Export CSV menggunakan `sanitizeCsvCell()` untuk mencegah CSV formula injection serta menyertakan UTF-8 BOM.

---

## Konvensi Frontend & Catatan Penting

- **Jangan edit `public/assets/app.js` atau `public/assets/app.css` secara langsung.** Selalu edit berkas di `resources/`, lalu jalankan `bun run build`.
- **Dilarang memakai inline `<script>` atau inline event handler** di view PHP karena diblokir oleh CSP `script-src 'self'`.
- **Material 3 Web Components (`material` v3.15.1)**:
  - Shadow DOM pada elemen seperti `m-button`, `m-icon-button`, dan `m-card` tidak mewarisi CSS dokumen global. Gaya ikon `.material-symbols-outlined` dan penyesuaian kartu disuntikkan melalui `registerStyles()` di `resources/js/core/material.js`.
  - **Aturan `m-dialog`**: `m-dialog:not([open])::part(dialog)` wajib mempertahankan `display: none; pointer-events: none;`, dan `display: flex` hanya diterapkan pada `m-dialog[open]::part(dialog)`. Jangan set `display: flex` pada `m-dialog::part(dialog)` tanpa `:not([open])` / `[open]`, karena akan menimpa `display: none` bawaan `<dialog>` yang tertutup dan membuat elemen di dalamnya (seperti `m-select`) tetap tertata secara transparan dan bisa tersentuh.
  - **Sinkronisasi Form Web Component**: `m-text-field` di `task-form` disinkronkan melalui event `formdata`, sedangkan `m-select` di dialog filter disinkronkan ke input tersembunyi `input[data-sync-for="user_id"]`. Tombol submit menggunakan atribut `data-submit-form="<form-id>"` dengan `form.requestSubmit()`.
- **Filter Tanpa Reload**:
  - Daftar tugas di `tasks/index.php` dan `admin/monitor.php` dibungkus dalam `<div id="tasks-content" data-tasks-content aria-live="polite">`.
  - `loadFilteredContent()` di `resources/js/modules/filter-navigation.js` melakukan `fetch` dengan header `X-Requested-With: XMLHttpRequest`, mem-parse HTML via `DOMParser`, menukar isi `[data-tasks-content]`, memperbarui status strip / chip filter, serta menjaga `history.pushState` dan `popstate`.
  - Listener dialog dinamis (`[data-open-delete]`, `[data-open-verify]`) menggunakan event delegation pada `document` agar tetap aktif setelah konten ditukar secara dinamis.
- **Gaya Visual & Copywriting**:
  - Tata letak mobile-first terpusat (`.app-shell` max-width `480px`) dengan dukungan mode terang dan gelap (`data-theme="ocean"`, `data-theme-mode="light" | "dark"`).
  - Kelompok kartu dan tombol aksi terhubung memakai pola sudut M3 connected group (sudut luar `20px`, sudut dalam antar item `6px`, jarak `8px`).
  - Seluruh teks UI berbahasa Indonesia yang jelas. Hindari penggunaan emoji dekoratif dan hindari karakter em dash.

---

## Perintah Pengembangan & Verifikasi

Jalankan perintah dari container `tugasmot-app` (atau pastikan Bun/PHP tersedia):

```bash
# Build aset produksi (wajib setelah mengubah resources/css/app.css atau resources/js/app.js)
docker exec tugasmot-app bash -c "cd /var/www/html && bun run build"

# Cek sintaks seluruh berkas PHP aplikasi
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Lihat daftar rute aktif
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"

# Jalankan unit test kesehatan aplikasi
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit tests/unit/HealthTest.php"

# Migrasi dan seed database (hanya jika database masih kosong)
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate && php spark db:seed DatabaseSeeder"
```

### Akun Seed Pengembangan (`DatabaseSeeder`)

- **Pengurus (`admin`)**: `admin@tugasmot.local` / `admin123`
- **Anggota 1 (`user`)**: `anggota1@tugasmot.local` / `user123`
- **Anggota 2 (`user`)**: `anggota2@tugasmot.local` / `user123`
