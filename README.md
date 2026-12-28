# TugasMOT

Aplikasi catatan harian, absensi, dan berita acara kunjungan PKL berbasis web dalam bahasa Indonesia. TugasMOT menyediakan tiga ruang kerja terpisah untuk siswa, guru pembimbing, dan pembimbing PKL dengan tata letak adaptif mobile (`480px`) dan desktop (`>= 720px`).

Dibangun di atas PHP 8.3 (CodeIgniter 4 `^4.7`), MariaDB 11, HTML/CSS modular, native ES modules, Chart.js (`^4.4`), dan Material 3 Web Components (`material` `^3.15.1`, tema `ocean`) tanpa bundler.

> [!WARNING]
> Jangan menjalankan seeder, `migrate:refresh`, atau `docker compose down -v` pada database aktif yang berisi data nyata. Cadangkan MariaDB dan `writable/uploads/` sebelum memperbarui aplikasi, lalu ganti seluruh kata sandi akun demo sebelum digunakan bersama atau di produksi.

## Mengapa Pemisahan Peran Ini Diperlukan

Setiap request terautentikasi pada TugasMOT melewati lapisan pemeriksaan berikut sebelum menyentuh data atau mutasi database:

`Login (Argon2id + Rate Limit) -> AuthFilter (auth_version) -> PklAccess (teacher_id / supervisor_id) -> Aturan Domain -> Transaksi DB + Audit`

Guru pembimbing (`teacher`) dan pembimbing PKL (`supervisor`) sama-sama dapat mengelola akun, penugasan siswa, hari libur, branding login, dan pengumuman. Pemisahan tetap dijaga pada alur PKL: hanya pembimbing PKL yang dapat memverifikasi kegiatan, mengesahkan atau mengoreksi absensi, membubuhkan paraf, dan mengimpor CSV absensi; hanya guru pembimbing yang dapat menerbitkan dan menulis hasil kunjungan PKL sebelum disahkan bersama. Setiap query tetap dibatasi oleh `PklAccess` sehingga akun tidak dapat mengakses siswa di luar penugasannya.

## Ringkasan Peran dan Akses

| Area | Siswa (`student`) | Guru Pembimbing (`teacher`) | Pembimbing PKL (`supervisor`) |
| :--- | :--- | :--- | :--- |
| **Catatan Harian (`/journal`)** | Membaca absensi, kegiatan, TTD aktif, dan catatan milik sendiri | Memantau siswa bimbingan dan menulis catatan bimbingan | Memantau siswa penugasan, menulis catatan, dan memverifikasi kegiatan |
| **Jurnal Kegiatan (`/tasks`, `/admin/monitor`)** | Tambah, ubah `pending`/`revision`, hapus `pending` | Hanya baca | Setujui, minta revisi, atau hapus |
| **Absensi & Paraf (`/attendance`, `/admin/attendance`)** | Isi hadir atau izin hari ini milik sendiri | Hanya baca | Tambah, koreksi, putuskan izin, dan paraf per catatan atau batch |
| **Kunjungan PKL (`/visits`)** | Tidak tersedia (`403`) | Terbitkan jadwal, ubah, tulis hasil, dan TTD penerbit | Lihat jadwal, minta revisi hasil, dan TTD pengesah |
| **Rekap, Audit, & Ekspor (`/admin/recap`, `/audit`, `/admin/export`)** | Audit pribadi di `/audit` | Siswa bimbingan (tanpa impor CSV) | Siswa penugasan (termasuk impor CSV) |
| **Pengguna, Pengaturan, & Pengumuman (`/admin/users`, `/admin/settings`)** | Baca pengumuman aktif di `/announcements` | Kelola akun, penugasan, hari libur, branding, dan pengumuman | Kelola akun, penugasan, hari libur, branding, dan pengumuman |

---

## Alur Harian PKL (Kegiatan, Absensi, dan Paraf)

Siswa mencatat kegiatan (opsional lampiran) dan absensi harian (hadir atau izin hari ini dalam zona waktu `Asia/Jakarta`). Guru pembimbing memantau seluruh data siswa bimbingannya dan menulis catatan bimbingan (`pkl_comments`). Pembimbing PKL memverifikasi kegiatan secara terpisah dari absensi, memutuskan izin, serta membubuhkan paraf gambar baru dari canvas per catatan atau melalui batch (`sign-batch`, maksimal 50 catatan per sesi dialog).

Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan. Setiap koreksi absensi menaikkan `version`, menonaktifkan TTD versi lama tanpa menghapus riwayatnya, dan menulis snapshot audit dalam satu transaksi database.

```mermaid
flowchart LR
    S["Siswa"] --> ACT["Catat kegiatan (pending)"]
    S --> ATT["Isi hadir / izin hari ini (pending)"]
    ACT --> T1["Guru: pantau & beri catatan"]
    ATT --> T1
    ACT --> V["Pembimbing PKL: setujui / minta revisi"]
    V -- "revision" --> S
    ATT --> SG["Pembimbing PKL: keputusan & paraf canvas"]
    SG --> P["Cetak /journal/print (TTD aktif)"]
    V --> P
```

---

## Alur Kunjungan PKL (4 Tahap)

Fitur `/visits` memisahkan penjadwalan kunjungan dari penulisan hasil lapangan agar sesuai urutan kerja nyata. Guru pembimbing menerbitkan jadwal dan agenda terlebih dahulu (`scheduled`), melaksanakan kunjungan ke lokasi PKL, menulis hasil kunjungan beserta tindak lanjut/lampiran, lalu membubuhkan TTD penerbit (`pending_supervisor`). Pembimbing PKL kemudian memeriksa hasil laporan untuk meminta revisi atau mengesahkan dengan TTD kedua (`completed`).

```mermaid
flowchart LR
    G1["Guru: terbitkan jadwal & agenda"] --> SCH["Dijadwalkan (scheduled)"]
    SCH --> VISIT["Kunjungan ke lokasi PKL"]
    VISIT --> RES["Guru: tulis hasil & lampiran"]
    RES --> SIGN1["TTD Guru (pending_supervisor)"]
    SIGN1 --> REV{"Pemeriksaan Pembimbing PKL"}
    REV -- "Minta revisi" --> FIX["Perlu Revisi (revision, versi naik)"]
    FIX --> RES
    REV -- "Sahkan & TTD" --> DONE["Sah / Selesai (completed)"]
    DONE --> PDF["Cetak /visits/:id/print (TTD ganda)"]
```

> [!NOTE]
> Batasan integritas pada tanda tangan dan kunjungan:
> - Hasil kunjungan yang masih berstatus `draft` (belum ditandatangani guru) disembunyikan dari daftar, detail, cetak, dan audit pembimbing PKL sampai guru membubuhkan tanda tangan.
> - Revisi memutus ikatan tanda tangan guru versi sebelumnya (`version` naik) sehingga guru wajib menandatangani ulang setelah perbaikan.
> - Gambar PNG pada `/files/attendance-signature/:id` dan `/files/visit-signature/:id` dilayani dengan header `private, no-store` dan bukan tanda tangan elektronik tersertifikasi.

### Aturan Domain dan Keamanan

| Komponen | Batas / Kontrak Aktif | Keterangan |
| :--- | :--- | :--- |
| **Autentikasi & Sesi** | Argon2id, `ci_sessions` (`HttpOnly`, `SameSite=Lax`), `auth_version` | Percobaan login dibatasi 5/menit per IP+identitas dan 20/menit per IP; ubah sandi atau nonaktifkan akun mengakhiri sesi lama (`401`) |
| **CSRF & Header HTTP** | `csrf_tugasmot` (`X-CSRF-TOKEN`), CSP `script-src 'self'` | Kegagalan CSRF pada SPA API selalu mengembalikan `403` JSON; `X-Frame-Options: DENY` dan `nosniff` aktif |
| **Lampiran Tugas & Kunjungan** | Maksimal 5 MiB (`JPG`, `PNG`, `WebP`, `PDF`) | Disimpan dengan nama acak di `writable/uploads/{tasks,visits}/` dan hanya diakses lewat `FileController` dengan cek `PklAccess` |
| **Absensi & Paraf** | Unik `(user_id, attendance_date)`, WIB, tanpa tanggal masa depan | `present`: `pending`/`approved`; `leave`: `pending`/`approved`/`rejected` (alasan wajib); catatan pembimbing opsional; batch paraf maks 50 catatan |
| **Ekspor & Impor CSV** | 18 kolom `AttendanceExport::HEADERS`, UTF-8, maks 1 MiB | Format lama 7 kolom tetap diterima; konfirmasi impor memakai `preview_token` sesi (15 menit, SHA-256) dalam satu transaksi |
| **PWA & Service Worker** | `public/sw.js` (`tugasmot-shell-v2`) | `/assets/*` memakai strategi *network-first* dengan fallback cache agar selalu sinkron dengan `/modules/*`; `/api/*`, `/files/*`, dan `/admin/*` tidak pernah dicache |

---

## Cara Penggunaan

### Langkah 1: Jalankan container dan migrasi database

Prasyarat: Docker dengan Compose v2 dan port `8080` tersedia. MariaDB hanya dipublish ke `127.0.0.1:3306`.

```bash
docker compose up -d --build
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
```

Migrasi berjalan berurutan dari `000001` hingga `000015` (termasuk tabel PKL, TTD absensi, pelestarian audit tugas terhapus, dan kunjungan 4 tahap). Entrypoint container sengaja tidak menjalankan migrasi maupun seeder otomatis.

Setelah mengubah `composer.lock`, `bun.lock`, atau `package.json`, sinkronkan ulang aset vendor:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && composer install"
docker exec tugasmot-app bash -c "cd /var/www/html && bun install --frozen-lockfile && bun run sync:material && bun run sync:chartjs"
```

### Langkah 2: Opsional, isi akun dan data demo lokal

Khusus database lokal kosong:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed DatabaseSeeder"
docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed Demo30DaysSeeder"
```

Buka `http://localhost:8080` di browser. `DatabaseSeeder` membuat akun berikut (`Demo30DaysSeeder` menambahkan riwayat 30 hari terakhir):

| Peran | Nama | Username | Email | Kata Sandi |
| :--- | :--- | :--- | :--- | :--- |
| Pembimbing PKL | Pengurus Utama | `admin` | `admin@tugasmot.local` | `admin123` |
| Guru Pembimbing | Guru Pembimbing Demo | `guru` | `guru@tugasmot.local` | `guru123` |
| Siswa | Rusdi | `rusdi` | `rusdi@tugasmot.local` | `user123` |
| Siswa | Fuad | `fuad` | `fuad@tugasmot.local` | `user123` |
| Siswa | Bima | `bima` | `bima@tugasmot.local` | `user123` |
| Siswa | Rifqy | `rifqy` | `rifqy@tugasmot.local` | `user123` |
| Siswa | Noval | `noval` | `noval@tugasmot.local` | `user123` |

### Langkah 3: Konfigurasi produksi dan pengujian

Untuk lingkungan produksi di belakang HTTPS, sesuaikan `.env`:

- `CI_ENVIRONMENT=production` (mematikan `/api/dev/stamp` dan mengaktifkan cache template)
- `app.baseURL=https://domain-anda/` dan `app.allowedHostnames` (daftar dipisah koma)
- `app.forceGlobalSecureRequests=true`, `cookie.secure=true`, dan `encryption.key` acak kuat

Pemeriksaan aman pada container aktif:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

Suite integrasi dan Playwright hanya boleh dijalankan pada database sekali pakai (`ATTENDANCE_TEST_DB=1`, host `tugasmot-attendance-test-db`, database `attendance_test`, driver `MySQLi`, prefix kosong) dan port uji `8081`:

```bash
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 php tests/integration/prepare.php"
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/integration"
```

Daftar skenario Playwright di `tests/browser/`: `attendance.cjs`, `attendance-editor.cjs`, `attendance-ui.cjs`, `attendance-transfer.cjs`, `pkl-workflow.cjs`, dan `visit-workflow.cjs`.

Untuk menghentikan layanan tanpa menghapus volume database:

```bash
docker compose down
```

## Struktur Repositori

- `.github/`: template issue/PR dan workflow CI (`ci.yml`) untuk lint PHP/JS serta unit test.
- `app/Config/`: rute (`Routes.php`), filter global/alias, aplikasi, cookie, keamanan, dan sesi.
- `app/Controllers/`: endpoint JSON di `Api/`, `FileController.php`, ekspor CSV, serta cetak PDF/HTML (`DailyJournalPrintController.php`, `VisitPrintController.php`, `AdminAttendanceRecapController.php`).
- `app/Database/`: migrasi `000001` sampai `000015` serta `DatabaseSeeder` dan `Demo30DaysSeeder`.
- `app/Libraries/`: `PklAccess`, `VisitRules`, `AttendanceRules`/`Export`/`Import`/`Recap`/`Signature`, `TaskExport`, `CsvReport`, `QueryFilters`, dan `UserRules`.
- `app/Models/`: `UserModel`, `TaskModel`, `TaskLogModel`, `AttendanceModel`, `VisitModel`, `HolidayModel`, `AnnouncementModel`, dan `SettingModel`.
- `docker/`: `Dockerfile` (PHP 8.3 + Apache + Bun) dan `entrypoint.sh`.
- `public/`: `app.html`, `manifest.webmanifest`, `sw.js`, `modules/<halaman>/{page.html,page.js}`, `templates/components/`, serta `assets/{css,js,icons,vendor}`.
- `tests/`: unit test (`tests/unit`), integrasi MariaDB (`tests/integration`), dan E2E Playwright (`tests/browser`).
- `writable/uploads/`: penyimpanan privat lampiran tugas (`tasks/`), kunjungan (`visits/`), dan gambar paraf.
- `AGENTS.md`: panduan teknis arsitektur, otorisasi, dan konvensi frontend repositori ini.
- `LICENSE`: lisensi MIT.
