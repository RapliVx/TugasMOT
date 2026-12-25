# TugasMOT

Aplikasi web catatan harian PKL: jurnal kegiatan siswa, absensi dengan pengesahan dan gambar tanda tangan pembimbing PKL, serta catatan guru pembimbing. Antarmuka berbahasa Indonesia, memakai PHP dan CodeIgniter 4 di backend, MariaDB untuk basis data, serta HTML modular dan Web Components di frontend.

## Daftar Isi

- [Fitur dan Peran](#fitur-dan-peran)
- [Teknologi](#teknologi)
- [Menjalankan Secara Lokal](#menjalankan-secara-lokal)
- [Akun Demo](#akun-demo)
- [Panduan Penggunaan](#panduan-penggunaan)
- [Ekspor dan Impor CSV](#ekspor-dan-impor-csv)
- [Konfigurasi](#konfigurasi)
- [Struktur Proyek](#struktur-proyek)
- [Referensi API](#referensi-api)
- [Pengujian](#pengujian)
- [Pemeliharaan dan Deployment](#pemeliharaan-dan-deployment)
- [Troubleshooting](#troubleshooting)
- [Kontribusi](#kontribusi)
- [Lisensi](#lisensi)

## Fitur dan Peran

| Area | Siswa (`student`) | Guru pembimbing (`teacher`) | Pembimbing PKL (`supervisor`) |
| --- | --- | --- | --- |
| Catatan harian `/journal` | Melihat absensi, kegiatan, TTD, dan catatan pada satu tanggal | Memantau siswa bimbingan dan memberi catatan | Memantau siswa penugasan dan memberi catatan |
| Jurnal kegiatan | Mencatat kegiatan dan lampiran, memperbaiki revisi | Membaca dan memantau | Menyetujui atau meminta revisi |
| Absensi | Mengisi hadir/izin milik sendiri | Membaca, tanpa hak pengesahan | Mengelola dan menandatangani catatan siswa penugasan |
| Cetak | Mencetak catatan harian sendiri beserta TTD yang masih berlaku | Mencetak siswa bimbingan | Mencetak siswa penugasan |
| Dashboard, audit, rekap, CSV | Data pribadi pada halaman siswa | Data siswa bimbingan | Data siswa penugasan; impor absensi tanpa TTD |

Koordinator adalah izin tambahan pada akun guru/pembimbing, bukan peran keempat. Hanya koordinator yang dapat mengelola akun, penugasan `teacher_id`/`supervisor_id`, pengaturan, dan pengumuman. Izin ini **tidak melewati batas penugasan siswa**, termasuk untuk penandatanganan. Tidak ada registrasi mandiri. Perubahan kata sandi, peran, penugasan, izin koordinator, atau penonaktifan menaikkan `users.auth_version` agar sesi lama berakhir.

### Pengesahan dan tanda tangan absensi

- Buka catatan harian siswa atau roster absensi. Pembimbing PKL yang ditugaskan memeriksa catatan, menggambar TTD baru pada canvas, mencentang pernyataan, lalu memilih **Sahkan dan tanda tangani**.
- Gambar PNG, nama penanda tangan, waktu WIB, dan snapshot versi absensi disimpan atomik bersama audit. Gambar hanya dilayani melalui endpoint privat, bukan folder publik. TTD bukan tanda tangan digital tersertifikasi.
- Tidak ada stempel massal atau penggunaan otomatis gambar TTD lama. Guru, siswa, dan pembimbing siswa lain tidak dapat menandatangani.
- TTD hanya berlaku untuk versi absensi yang ditandatangani. Koreksi berikutnya membuat TTD lama tidak aktif dan memerlukan pengesahan baru; riwayatnya dipertahankan.
- **Mengesahkan absensi tidak otomatis menyetujui jurnal kegiatan.** Catatan kedua pembimbing juga terpisah dari keputusan verifikasi.

### Migrasi dari peran lama

Setelah backup privat, jalankan `php spark migrate` tanpa seeder/reset. Migrasi `000008` sampai `000012` menambah penugasan siswa, komentar harian, penyimpanan TTD, dan batasan peran kanonik. Akun `admin` lama menjadi `supervisor` dengan izin koordinator, akun `user` menjadi `student`, dan sesi lama dibatalkan. Migrasi `000012` menormalkan sisa nilai lama lalu membatasi kolom `users.role` ke `student`, `teacher`, dan `supervisor` dengan default `student`; aplikasi tidak lagi mengenali `admin` atau `user` sebagai peran basis data. Siswa lama yang belum memiliki pembimbing PKL ditautkan ke admin aktif pertama; koordinator perlu memeriksa serta menyesuaikan penugasan dan menambahkan guru pembimbing. Tugas, absensi, lampiran, dan riwayat lama tidak dihapus. Keputusan absensi lama tetap tersimpan tetapi **tidak memperoleh TTD otomatis**. Migrasi konversi peran tidak menyediakan rollback data otomatis.

Bagian panduan lama di bawah masih memakai istilah anggota/pengurus untuk alur historis. Untuk hak akses, matriks tiga peran dan batas penugasan di atas menjadi acuan.

## Teknologi

- PHP 8.3 dengan CodeIgniter 4 `^4.7`. `composer.json` mengizinkan PHP `^8.2`, sedangkan image Docker proyek memakai PHP 8.3.
- MariaDB 11 dengan database default `tugasmot` pada Compose.
- Apache dengan DocumentRoot `public/`. Auto-routing CodeIgniter dimatikan dan rute didaftarkan eksplisit.
- HTML modular, CSS modular, dan JavaScript native ES modules tanpa bundler frontend.
- Material 3 Web Components dari paket `material` `^3.15.1`. Bun dipakai untuk memasang paket dan menyalin aset Material ke `public/assets/vendor/material/`, bukan untuk membangun aplikasi.
- Zona waktu `Asia/Jakarta`, encoding UTF-8, dan locale default `id`. Font Roboto serta ikon Material Symbols saat ini dimuat dari Google Fonts, sehingga tampilan tipografi dan ikon bergantung pada akses jaringan.

## Menjalankan Secara Lokal

Prasyarat: Docker Engine atau Docker Desktop dengan Compose v2, port `8080` tersedia, dan akses jaringan untuk instalasi dependensi pada build pertama. Database hanya di-publish ke `127.0.0.1:3306`.

1. Bangun image dan jalankan layanan dari akar repositori:

   ```bash
   docker compose up -d --build
   ```

   Compose menjalankan `tugasmot-app` pada port `8080` dan `tugasmot-db` dengan volume `db_data`. Repositori di-mount ke `/var/www/html`.

2. Periksa status container dan log aplikasi:

   ```bash
   docker compose ps
   docker compose logs -f app
   ```

   Entrypoint menyalin `.env.example` ke `.env` hanya jika `.env` belum ada, memasang dependensi Composer jika `vendor/autoload.php` belum ada, membuat direktori `writable/`, lalu memasang serta menyalin Material jika asetnya belum tersedia. Entrypoint tidak menjalankan migrasi atau seeder.

3. Jalankan migrasi pada instalasi baru:

   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
   ```

4. Untuk database lokal yang masih kosong dan hanya berisi data demo, isi data awal:

   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed DatabaseSeeder"
   ```

   Seeder membuat satu pembimbing PKL dengan izin koordinator, satu guru pembimbing, dan lima siswa yang ditugaskan kepada keduanya, beberapa tugas contoh, serta lampiran contoh PNG dan PDF. Seeder tidak membuat data absensi atau gambar TTD. Pengulangan mempertahankan akun/password lama dan hanya mengisi penugasan guru yang masih kosong untuk lima siswa demo; perubahan penugasan mengakhiri sesi lama siswa tersebut.

Untuk data demo 30 hari terakhir (tugas harian, absensi hari kerja, pengumuman, dan satu hari libur), jalankan seeder aditif yang tidak menghapus data lama:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed Demo30DaysSeeder"
```

Seeder ini aman diulang: baris demo yang tercatat di tabel `settings` dibersihkan lebih dahulu sebelum di-seed ulang, sedangkan tugas asli hasil `DatabaseSeeder` tidak disentuh. Seeder membuat tugas harian untuk seluruh anggota aktif, absensi hari kerja dengan variasi hadir/izin/sakit, enam pengumuman, dua hari libur, serta riwayat audit. Hanya untuk database demo, jangan dijalankan pada database berisi data nyata. Seeder memeriksa keberadaan email admin demo dan dapat berhenti lebih awal, tetapi pemeriksaan ini bukan pengganti prosedur deployment. Jangan menjalankan seeder pada database yang berisi data nyata.

5. Buka `http://localhost:8080` lalu login dengan akun demo atau akun yang tersedia.

Untuk menghentikan layanan tanpa menghapus data:

```bash
docker compose down
```

`docker compose down -v` menghapus volume `db_data` beserta seluruh data database. Perintah itu hanya layak dipakai pada instance lokal sekali pakai, bukan database aktif.

### Memperbarui dependensi dan aset

Entrypoint hanya memasang dependensi atau aset saat belum ada. Setelah mengubah `composer.lock`, `bun.lock`, atau `package.json`, sinkronkan secara eksplisit di lingkungan pengembangan:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && composer install"
docker exec tugasmot-app bash -c "cd /var/www/html && bun install --frozen-lockfile && bun run sync:material"
```

`bun run sync:material` menyalin ulang `node_modules/material/dist` ke `public/assets/vendor/material/`. Aset vendor, `vendor/`, dan `node_modules/` tidak disimpan di Git. Jika mengubah HTML, CSS, atau JavaScript aplikasi, tidak ada build frontend yang perlu dijalankan. Muat ulang browser atau gunakan hot reload pengembangan.

## Akun Demo

Akun berikut berasal dari `DatabaseSeeder` dan hanya untuk pengembangan lokal atau demonstrasi. Jangan memakai kata sandi demo pada lingkungan bersama atau produksi.

| Peran | Nama | Email | Username | Kata sandi |
| --- | --- | --- | --- | --- |
| Pembimbing PKL + koordinator | Pengurus Utama | `admin@tugasmot.local` | `admin` | `admin123` |
| Guru pembimbing | Guru Pembimbing Demo | `guru@tugasmot.local` | `guru` | `guru123` |
| Siswa | Rusdi | `rusdi@tugasmot.local` | `rusdi` | `user123` |
| Siswa | Fuad | `fuad@tugasmot.local` | `fuad` | `user123` |
| Siswa | Bima | `bima@tugasmot.local` | `bima` | `user123` |
| Siswa | Rifqy | `rifqy@tugasmot.local` | `rifqy` | `user123` |
| Siswa | Noval | `noval@tugasmot.local` | `noval` | `user123` |

Login dapat memakai email, username, atau nama akun. Percobaan login dibatasi lima pemeriksaan per menit untuk kombinasi IP dan identifier, lalu dibersihkan setelah login berhasil. Kata sandi diverifikasi dengan `password_verify` dan sesi diperbarui saat login.

## Panduan Penggunaan

### Halaman aplikasi

| Path | Halaman | Peran |
| --- | --- | --- |
| `/` | Pintu masuk, pengalihan sesuai sesi | Semua |
| `/login` | Form login | Belum login |
| `/tasks` | Daftar dan filter tugas anggota | Siswa |
| `/tasks/create` | Form tugas baru | Siswa |
| `/tasks/edit/:id` | Form ubah tugas yang dapat diedit | Anggota pemilik |
| `/attendance` | Absensi hari ini dan riwayat pribadi | Siswa |
| `/journal` (alias `/daily-journal` dialihkan ke `/journal`) | Catatan harian: absensi, kegiatan, TTD, dan catatan bimbingan | Siswa sendiri atau pembimbing sesuai penugasan |
| `/profile` | Identitas dan ringkasan aktivitas | Semua |
| `/admin/dashboard` | Dashboard grafik tren tugas dan kehadiran | Pengurus |
| `/admin/monitor` | KPI, filter, pencarian, verifikasi, riwayat, dan hapus tugas | Pengurus |
| `/admin/attendance` | Roster, pencarian anggota, dan pengelolaan absensi | Pengurus |
| `/admin/recap` | Rekap absensi bulanan (matriks anggota x tanggal) dan cetak PDF | Pengurus |
| `/admin/export` | Pratinjau ekspor dan impor absensi | Pengurus |
| `/admin/users` | Kelola akun pengguna | Pengurus |
| `/audit` | Riwayat audit tugas dan absensi milik sendiri atau siswa penugasan | Semua (sesuai `PklAccess`) |
| `/admin/audit` | Riwayat audit gabungan tugas dan absensi | Pengurus |
| `/admin/settings` | Hari libur, opsi lewati akhir pekan/libur, pengumuman | Pengurus |
| `/announcements` | Pengumuman aktif untuk anggota | Siswa |

Semua path halaman berupa shell HTML. Pemeriksaan sesi, peran, dan kepemilikan data tetap dilakukan oleh filter serta API atau controller terkait. Mengetahui URL untuk mengakses shell tidak memberi akses ke data terproteksi.

### Laporan tugas anggota

Judul tugas wajib 3 sampai 150 karakter, deskripsi 5 sampai 5000 karakter, dan `completed_at` wajib diisi. Form menerima laporan baru dengan status `pending`.

Lampiran bukti bersifat opsional dengan maksimal satu berkas per tugas dan ukuran 5.242.880 byte (5 MiB). Tipe yang diterima adalah JPG/JPEG, PNG, WebP, dan PDF. Server memeriksa ukuran, ekstensi, dan MIME hasil deteksi. Berkas disimpan dengan nama fisik acak di `writable/uploads/tasks/` dan diunduh melalui `/files/task/:id` setelah pemeriksaan pemilik atau pengurus.

| Status | Arti | Tindakan anggota |
| --- | --- | --- |
| `pending` | Menunggu verifikasi | Dapat mengubah atau menghapus tugas |
| `revision` | Perlu revisi | Dapat mengubah setelah membaca catatan pengurus |
| `approved` | Disetujui | Bersifat final untuk anggota |

Saat anggota menyimpan perubahan pada tugas `revision`, status kembali menjadi `pending`. Penanda verifikasi (`verified_by` dan `verified_at`) dikosongkan, sedangkan catatan pengurus lama dipertahankan sebagai catatan sebelumnya. Lampiran dapat diganti atau dihapus dengan opsi `remove_attachment`. File lama dibersihkan setelah perubahan berhasil disimpan. Pembuatan, perubahan, dan verifikasi mencatat riwayat di `task_logs` dalam transaksi database. Menghapus tugas juga menghapus baris riwayat yang bergantung kepadanya melalui foreign key cascade dan menghapus lampiran fisiknya.

### Verifikasi tugas pengurus

Halaman monitor menampilkan KPI antrean pending, tugas hari ini, tugas disetujui, dan revisi. Filter menerima status, anggota, serta rentang tanggal. Pengurus dapat melihat lampiran privat, menyetujui tugas, atau mengembalikannya dengan status `revision`.

Catatan wajib diisi untuk permintaan revisi dan maksimal 2000 karakter. Pengurus dapat menghapus tugas dengan status apa pun beserta lampirannya.

### Absensi harian

Setiap anggota memiliki paling banyak satu catatan per tanggal dengan indeks unik di database. Tanggal dan waktu memakai `Asia/Jakarta`. Tanggal maupun waktu masa depan ditolak.

Anggota hanya dapat mencatat untuk dirinya sendiri pada hari server. Klien mengirim `attendance_date` sesuai form agar halaman yang dibiarkan melewati tengah malam ditolak. Status anggota selalu disimpan `pending`, dan waktu masuk untuk kehadiran dipasang server.

| Jenis | Status yang sah | Aturan |
| --- | --- | --- |
| `present` | `pending`, `approved` | Tanpa alasan izin. Waktu masuk dihitung server bagi anggota |
| `leave` | `pending`, `approved`, `rejected` | Alasan wajib diisi, maksimal 2000 karakter |

Kombinasi `present` dengan `rejected` tidak valid. Pengurus dapat menambah catatan untuk anggota aktif pada tanggal hari ini atau masa lalu, dan dapat mengoreksi catatan anggota nonaktif yang sudah ada. Pemilik catatan tidak dapat dipindahkan. Koreksi maupun penolakan wajib menyertakan catatan pengurus baru, maksimal 2000 karakter. Mengembalikan catatan ke `pending` membersihkan penanda pemeriksaan.

Perubahan memakai `version` untuk mencegah dua penyimpanan saling menimpa. Versi usang atau duplikasi tanggal menghasilkan HTTP `409`. Setiap perubahan dan snapshot di `attendance_logs` ditulis dalam satu transaksi. Riwayat hanya dapat dibaca pemilik atau pengurus.

Pada antarmuka pengurus, konfirmasi kehadiran, koreksi, dan keputusan izin dilakukan melalui popup yang meminta keputusan dan catatan baru. Catatan lama ditampilkan sebagai konteks, bukan sebagai isi otomatis alasan koreksi. Filter tanggal dan pencarian anggota tersedia langsung di halaman absensi, dan pengaturan rekap bulan/anggota juga berupa kontrol inline.

Aplikasi ini tidak memiliki absen pulang, GPS, lampiran absensi, perhitungan terlambat atau alpha otomatis, maupun hapus absensi. Status `missing` pada roster dan ekspor adalah label "Belum Absen" untuk anggota aktif yang belum memiliki catatan, bukan status tersimpan di database.

### Rekap absensi, hari libur, dan pengaturan

Halaman `/admin/recap` menampilkan matriks anggota x tanggal untuk satu bulan (`month=YYYY-MM`, `user_id` opsional). Sel diberi kode H (hadir terkonfirmasi), P (menunggu), I (izin disetujui), IP (izin menunggu), A (belum absen atau izin ditolak), `-` (akhir pekan atau hari libur), dan `·` (belum berlangsung atau anggota nonaktif). Tombol **Cetak / PDF** membuka `/admin/attendance/recap/print` yang memakai dialog cetak browser.

Pengurus dapat mendaftarkan hari libur dan mengaktifkan opsi **Lewati akhir pekan dan hari libur** di `/admin/settings`. Saat opsi aktif, Sabtu, Minggu, dan tanggal hari libur tidak dihitung sebagai "Belum Absen" pada roster maupun ekspor CSV absensi. Opsi ini tidak mengubah aturan validasi absensi atau data tersimpan.

Pengumuman aktif yang dibuat pengurus tampil di halaman `/announcements` anggota. Ikon lonceng di topbar menampilkan notifikasi ringan (antrean verifikasi bagi pengurus, hasil verifikasi tugas bagi anggota) dan dapat ditandai sudah dibaca.

### Dashboard, pengguna, audit, dan PWA

- `/admin/dashboard` menampilkan KPI, grafik garis tren tugas 14 hari, ringkasan absensi hari ini, dan grafik garis tren kehadiran 7 hari. Grafik memakai Chart.js melalui `public/assets/js/shared/charts.js` dan mengikuti mode terang/gelap.
- `/admin/users` mengelola akun: tambah, ubah, aktif/nonaktif, reset kata sandi, dan hapus akun tanpa riwayat. Akun dengan riwayat tugas atau absensi tidak dapat dihapus; nonaktifkan sebagai gantinya. Perubahan kata sandi atau penonaktifan menaikkan `users.auth_version` sehingga sesi lain berakhir.
- `/audit` menampilkan riwayat audit gabungan `task_logs` dan `attendance_logs` yang dibatasi `PklAccess` ke data siswa sendiri atau siswa penugasan. `/admin/audit` tetap menjadi tampilan pengurus dengan data penugasan yang sama.
- `public/manifest.webmanifest` dan `public/sw.js` menyediakan dukungan PWA (cache app-shell saja; API, lampiran privat, ekspor, dan halaman terautentikasi tidak pernah dicache). Tombol **Pasang Aplikasi** muncul di profil bila browser mendukung.

## Ekspor dan Impor CSV

Pengurus membuka `/admin/export` untuk memilih laporan tugas atau absensi. Tombol **Tampilkan Pratinjau** memakai API preview yang sama dengan data unduhan. Pratinjau menampilkan maksimal 10 baris dan jumlah seluruh hasil. **Unduh CSV Lengkap** mengambil semua baris yang cocok dengan filter aktif, bukan hanya sepuluh baris pertama. Tidak ada pagination untuk unduhan laporan.

Mengubah filter membatalkan pratinjau dan menonaktifkan tautan unduhan sampai filter tersebut diperiksa ulang. Response preview memakai `Cache-Control: no-store`.

### Filter ekspor tugas

| Parameter | Nilai | Keterangan |
| --- | --- | --- |
| `status` | `all`, `pending`, `approved`, `revision` | Default `all` |
| `user_id` | ID anggota positif | Opsional |
| `date_from`, `date_to` | `YYYY-MM-DD` | Opsional, mengacu pada `completed_at`; urutan terbalik ditolak |

CSV tugas berisi 17 kolom: ID tugas, identitas anggota, judul, deskripsi, status, waktu selesai WIB, nama dan jenis lampiran, tautan lampiran privat, catatan serta identitas dan waktu verifikasi, ID anggota/pemeriksa, waktu dibuat dan diperbarui. Tautan lampiran tetap memerlukan sesi yang berwenang.

### Filter ekspor absensi

| Parameter | Nilai | Keterangan |
| --- | --- | --- |
| `date_from`, `date_to`, atau `attendance_date` | `YYYY-MM-DD` | Kosongkan rentang untuk seluruh data absensi tersimpan; filter eksplisit dibatasi rentang inklusif dan tidak boleh melewati hari ini |
| `user_id` | ID anggota positif | Opsional |
| `status` | `all`, `missing`, `pending`, `approved`, `rejected` | Default `all` |
| `type` | `all`, `present`, `leave` | Default `all` |

CSV absensi berisi 18 kolom: `Tanggal,ID Anggota,Username,Nama Anggota,Email Anggota,Anggota Aktif,Jenis,Status,Waktu Masuk (WIB),Alasan,Catatan Pengurus,ID Absensi,Dicatat Oleh,Waktu Pencatatan (WIB),Diperiksa Oleh,Waktu Pemeriksaan (WIB),Versi,Diperbarui (WIB)`. Header yang sama dipakai oleh laporan ekspor dan template impor. Tanpa filter tanggal eksplisit, ekspor dan pratinjau pengurus mencakup seluruh rentang data absensi tersimpan dalam satu CSV; bila belum ada data, rentang jatuh ke hari server. Filter `date_from`/`date_to`/`attendance_date` yang diberikan tetap dihormati. Anggota aktif yang belum memiliki catatan pada tanggal dalam rentang mendapat baris placeholder **Belum Absen**. Anggota nonaktif hanya muncul pada tanggal yang memiliki catatan. Tanggal masa depan dan rentang terbalik menghasilkan HTTP `422`.

### Format file

Ekspor memakai UTF-8 BOM, pengutipan CSV standar, dan netralisasi nilai yang berpotensi menjadi formula spreadsheet. CSV laporan tugas maupun absensi tidak menyertakan kata sandi, token sesi, atau path penyimpanan privat.

Laporan ekspor dan template impor memakai kontrak CSV yang sama. Template header-only dapat diunduh dengan **Unduh Template CSV** dari `/admin/export` atau endpoint `/admin/attendance/import-template`. Laporan ekspor dapat diedit lalu diimpor kembali: baris **Belum Absen** dilewati, baris anggota/tanggal yang sudah ada diperbarui sebagai versi baru (riwayat lama tetap tersimpan di audit dan TTD lama tidak lagi aktif), sedangkan baris baru ditambahkan.

Header template dan ekspor (18 kolom):

```csv
Tanggal,ID Anggota,Username,Nama Anggota,Email Anggota,Anggota Aktif,Jenis,Status,Waktu Masuk (WIB),Alasan,Catatan Pengurus,ID Absensi,Dicatat Oleh,Waktu Pencatatan (WIB),Diperiksa Oleh,Waktu Pemeriksaan (WIB),Versi,Diperbarui (WIB)
```

Parser mengenali nama header, jadi urutan berbeda masih diterima selama nama header sama persis tanpa kolom tambahan atau duplikat. Baris dengan header kanonik boleh menghilangkan sel kosong di bagian akhir. Saat impor hanya kolom `Tanggal`, `Username`, `Jenis`, `Status`, `Waktu Masuk (WIB)`, `Alasan`, dan `Catatan Pengurus` yang dibaca; kolom identitas dan riwayat lain diabaikan. Header lama 7 kolom kode (`username,attendance_date,type,status,check_in_at,reason,admin_note`) tetap didukung untuk kompatibilitas.

| Aturan | Nilai |
| --- | --- |
| Encoding dan ekstensi | UTF-8 valid, ekstensi `.csv` |
| Ukuran maksimal | 1 MiB |
| Jumlah data maksimal | Tidak dibatasi jumlah baris; baris kosong dan placeholder `Belum Absen` dilewati |
| Pemisah kolom | Koma atau titik koma; nilai berkutip dapat berisi baris baru |
| `Username` | Username anggota aktif yang sudah ada |
| `Tanggal` | `YYYY-MM-DD`, tidak boleh masa depan |
| `Jenis` | Label `Masuk` atau `Izin` (kode `present` atau `leave` juga diterima) |
| `Status` | Label ekspor seperti `Hadir Terkonfirmasi`, `Izin Disetujui`, `Izin Ditolak`, atau kode `pending`, `approved`, `rejected` sesuai jenis |
| `Waktu Masuk (WIB)` | Untuk `Masuk`: format yang disarankan `YYYY-MM-DD HH:mm:ss` WIB, tanggal harus cocok dan waktu tidak melewati sekarang. Untuk `Izin` harus kosong |
| `Alasan` | Wajib untuk `Izin`; pada baris `Masuk` dipindahkan ke `Catatan Pengurus`; maksimal 2000 karakter |
| `Catatan Pengurus` | Opsional untuk data baru sesuai jenis dan status, wajib untuk penolakan izin. Saat memperbarui data lama yang belum memiliki catatan, diisi otomatis `Diperbarui melalui impor CSV.`; maksimal 2000 karakter |

Validasi memakai aturan domain `AttendanceRules::normalize` yang sama dengan entri manual, ditambah pemeriksaan nilai yang saling bertentangan. Duplikasi di dalam satu file ditolak. Baris untuk pasangan anggota/tanggal yang sudah ada di database diperbarui secara atomik (versi naik, `reviewed_by`/`reviewed_at` mengikuti keputusan, audit `updated` dicatat, TTD revisi lama tidak lagi valid); baris baru ditambahkan dengan audit `created`. Impor tidak pernah menghapus absensi yang tidak disebutkan di CSV.

### Alur pratinjau dan konfirmasi

1. Pilih file dengan **Periksa CSV**, lalu kirim `POST /api/admin/attendance/import-preview`. Tahap ini hanya memeriksa isi dan tidak menulis data. Kesalahan ditampilkan per baris beserta nomor baris fisik awal, dan setiap baris valid ditandai data baru atau akan diperbarui; pratinjau tidak mengembalikan daftar entri siap simpan.
2. Jika valid, server membuat `preview_token` acak yang berlaku 15 menit dan mengikatnya ke sesi, ID pengurus, serta digest SHA-256 dari byte file. Hanya ada satu preview impor opsi aktif per sesi; preview baru menggantikan yang lama.
3. Periksa hasil lalu tekan **Impor Absensi**. Dialog **Konfirmasi Impor Absensi** meminta konfirmasi eksplisit. **Batal** menutup dialog tanpa menyimpan. **Simpan Seluruh Absensi** mengirim file yang sama, `preview_token`, dan `confirmed=1`.
4. Server memeriksa token, sesi, kedaluwarsa, dan byte file, lalu memvalidasi ulang seluruh isi. File yang berubah atau konfirmasi yang hilang ditolak dengan HTTP `409`. Kesalahan validasi menghasilkan `422`.
5. Semua baris dan audit disimpan dalam satu transaksi. Jika terjadi konflik di tengah proses, seluruh batch dibatalkan. Sukses mengembalikan HTTP `201` dengan jumlah `imported` (baru) dan `updated` (diperbarui), lalu menghapus token preview.

Mengubah file atau filter membatalkan unduhan atau token yang terkait pada antarmuka. Respons lama diabaikan dengan generation guard agar tidak menimpa pratinjau yang lebih baru.

## Konfigurasi

`docker-entrypoint.sh` menyalin `.env.example` menjadi `.env` hanya saat `.env` belum ada. Untuk Compose pengembangan, nilai default tersedia di `.env.example`. Kredensial database di file contoh dan `docker-compose.yml` adalah kredensial lokal demo. Ganti sebelum menjalankan pada host bersama.

| Pengaturan | Default pengembangan | Keterangan |
| --- | --- | --- |
| `CI_ENVIRONMENT` | `development` | `development` mengaktifkan endpoint stamp hot reload; produksi harus memakai `production` |
| `app.baseURL` | `http://localhost:8080/` | Harus ditutup garis miring dan disesuaikan dengan URL publik |
| `app.forceGlobalSecureRequests` | `false` | Belum memaksa HTTPS atau cookie aman secara default |
| `database.default.hostname` | `db` | Nama layanan MariaDB pada Compose |
| `database.default.database` | `tugasmot` | Database aplikasi |
| `database.default.username` | `tugasmot` | Pengguna database dari Compose |
| `database.default.DBDriver` | `MySQLi` | Driver database aplikasi |
| `database.default.DBPrefix` | kosong | Prefix tabel default |
| `database.default.port` | `3306` | Port database dalam jaringan Compose |
| `database.default.charset`, `DBCollat` | `utf8mb4`, `utf8mb4_unicode_ci` | Encoding dan collation |
| `encryption.key` | kosong di contoh | Isi dengan kunci acak yang dikelola privat pada lingkungan nyata |

Variabel lingkungan dapat ditimpa lewat shell atau Compose. Perhatikan bahwa CodeIgniter dapat membaca nilai berdot dari `.env` lebih dahulu daripada variabel bergaris bawah dari container. Jika `.env` sudah ada di mount repositori, periksa konfigurasi efektif Apache dan jangan mengandalkan variabel Docker saja. `app/Config/App.php` juga memuat daftar hostname yang diizinkan; sesuaikan dengan host deployment, jangan menyalin alamat LAN pengembang lain.

Session disimpan di tabel `ci_sessions` dengan cookie `tugasmot_session`. CSRF global memakai driver session, token `csrf_tugasmot`, dan header `X-CSRF-TOKEN`. Token beregenerasi setelah submit. Cookie `secure` belum aktif secara default; HTTPS, cookie aman, URL publik, dan kunci enkripsi perlu dikonfigurasi saat deployment.

## Struktur Proyek

```text
app/
├── Config/                 Rute, filter, aplikasi, database, dan layanan
├── Controllers/
│   ├── Api/                Endpoint JSON per area
│   ├── AdminMonitorController.php
│   ├── AdminAttendanceController.php
│   ├── FileController.php  Lampiran privat dengan cek akses
│   └── AppController.php   Shell HTML dan stamp pengembangan
├── Database/
│   ├── Migrations/         Skema users, tasks, task_logs, ci_sessions, attendance
│   └── Seeds/              DatabaseSeeder untuk demo
├── Filters/                Auth, role, CSRF, dan security headers
├── Libraries/              TaskExport, AttendanceExport, AttendanceImport, AttendanceRules, CsvReport
├── Models/                 User, Task, TaskLog, Attendance
└── Helpers/
public/
├── app.html                Shell aplikasi
├── modules/                Pasangan page.html dan page.js per halaman
├── templates/components/   Komponen HTML bersama
└── assets/
    ├── css/                Token, layout, komponen, halaman, absensi, ekspor
    ├── js/
    │   ├── app.js          Registrasi halaman dan router
    │   ├── core/           Material, template, API, state, preload, dev reload
    │   └── shared/         Tema, shell, dialog, daftar tugas, absensi
    ├── theme-init.js       Tema sebelum render dan deteksi perangkat
    └── vendor/material/    Salinan aset Material, gitignored
tests/
├── unit/                   Aturan domain dan struktur frontend
├── integration/            MariaDB terisolasi dan fixture absensi
├── browser/                Skenario Playwright
├── database/               Contoh bawaan framework
└── session/                Contoh bawaan framework
writable/
├── cache/, logs/, session/, debugbar/, uploads/
└── uploads/tasks/          Lampiran tugas privat
```

Skema database terdiri dari `users`, `tasks`, `task_logs`, `ci_sessions`, `attendances`, `attendance_logs`, `holidays`, `announcements`, dan `settings`. Migrasi berurutan berada di `app/Database/Migrations/`. `task_logs` mencatat perubahan tugas dalam transaksi. `attendances` memiliki indeks unik anggota dan tanggal. `attendance_logs` menyimpan snapshot perubahan. `users.auth_version` dipakai untuk mengakhiri sesi saat kata sandi diubah atau akun dinonaktifkan.

Shell HTML disusun oleh `AppController` dari template di `public/templates/` dan `public/modules/`, lalu loader JavaScript tetap mendukung fallback fetch. Halaman didaftarkan eksplisit di `public/assets/js/app.js`; tidak ada auto-discovery. HTML tidak boleh memakai inline `<script>`, inline `<style>`, atau inline event handler karena CSP membatasi script ke origin sendiri. Data dinamis diisi melalui `textContent`, `setMultilineText()`, atau `setAttribute()`, bukan perangkaian string HTML dari input pengguna.

Tata letak memakai app shell mobile 480px dengan bottom bar dan desktop penuh dengan sidebar mulai lebar 720px saat deteksi perangkat menyatakan desktop. Deteksi di `theme-init.js` memeriksa User Agent PC/Android terlebih dahulu lalu DPI/pointer sebagai fallback. Ambang 840px hanya fallback terakhir pada deteksi perangkat, bukan breakpoint umum desktop. Tema terang atau gelap dipilih dari preferensi tersimpan di browser atau preferensi sistem.

## Referensi API

Endpoint JSON berada di bawah `/api/*`. Mutasi menerima form POST atau body JSON `application/json` sesuai controller. Klien harus mengirim token CSRF di header `X-CSRF-TOKEN`; `GET /api/session` dapat dipakai untuk memeriksa sesi dan memperoleh metadata awal. Respons sukses maupun error dari `BaseApiController` menyertakan `ok` dan objek `csrf` berisi `name`, `hash`, serta `header`; hash dapat berubah setelah submit. Respons error memuat `message` dan kadang `errors` atau `code`. Respons filter keamanan, autentikasi, atau role dapat berbeda karena bukan respons controller API.

Gunakan HTTPS dan perilakukan token CSRF sebagai data sensitif. Jangan menyalin cookie atau token dari browser produksi ke log, issue, atau berkas repositori.

### API catatan harian dan tanda tangan

| Metode | Endpoint | Akses dan fungsi |
| --- | --- | --- |
| GET | `/api/daily-journal?date=YYYY-MM-DD&user_id=ID` | Siswa sendiri atau pembimbing sesuai penugasan; absensi, TTD aktif, kegiatan, dan catatan |
| POST | `/api/daily-journal/comments` | Guru/pembimbing sesuai penugasan; `user_id`, `date`, `body` |
| POST | `/api/admin/attendance/:id/sign` | Pembimbing PKL sesuai penugasan; `version`, `signature` (PNG data URL); konfirmasi eksplisit diminta oleh UI |
| GET | `/files/attendance-signature/:id` | Gambar privat untuk pemilik atau pembimbing sesuai penugasan |
| GET | `/journal/print?date=YYYY-MM-DD&user_id=ID` | Cetak/PDF browser dengan pemeriksaan akses yang sama dan TTD aktif |

Rute `/api/tasks` dan `/api/attendance` kini memakai peran `student`. Rute baca `/api/admin/*` untuk `teacher` dan `supervisor` dibatasi siswa penugasan, mutasi absensi/verifikasi kegiatan hanya `supervisor`, dan pengelolaan akun/pengaturan hanya koordinator. Nama path `admin` dipertahankan agar tautan lama tetap berguna; bukan berarti tersedia peran `admin` baru.

### Sesi, autentikasi, dan profil

| Metode | Endpoint | Akses | Fungsi |
| --- | --- | --- | --- |
| GET | `/api/session` | Publik | Status autentikasi, identitas sesi, dan token CSRF awal |
| POST | `/api/auth/login` | Tamu | Login dengan `identifier` dan `password`; `email` diterima sebagai fallback lama |
| POST | `/api/auth/logout` | Login | Menghapus sesi |
| GET | `/api/profile` | Login | Identitas, peran, dan statistik aktivitas sesuai peran |
| GET | `/api/dev/stamp` | `development` saja | Stamp perubahan file untuk hot reload; `404` di luar development |

### Tugas anggota

Semua endpoint di bawah ini memerlukan peran `student` dan membatasi data ke pemilik sesi.

| Metode | Endpoint | Fungsi dan isian utama |
| --- | --- | --- |
| GET | `/api/tasks` | Daftar milik sendiri, ringkasan status, filter opsional `status` |
| GET | `/api/tasks/:id` | Detail tugas pemilik untuk form edit; tugas `approved` ditolak `409` |
| POST | `/api/tasks` | Buat tugas baru dengan `title`, `description`, `completed_at`, serta lampiran opsional |
| POST | `/api/tasks/:id` | Ubah tugas `pending` atau `revision`; isian teks dan `completed_at` diperlukan, `attachment` dan `remove_attachment` opsional |
| POST | `/api/tasks/:id/delete` | Hapus tugas milik sendiri yang masih `pending` |

`completed_at` menerima nilai waktu lokal seperti `YYYY-MM-DDTHH:mm`, dengan detik, atau variasi spasi. Pembuatan, perubahan, dan hapus mengembalikan `404` atau `409` bila tugas tidak ditemukan, sudah final, atau status tidak mengizinkan.

### Absensi anggota

| Metode | Endpoint | Fungsi |
| --- | --- | --- |
| GET | `/api/attendance?month=YYYY-MM&page=1` | Absensi hari ini dan daftar bulanan milik sendiri, 20 baris per halaman |
| POST | `/api/attendance` | Catat `attendance_date`, `type`, `reason`; `status` dari anggota selalu dipaksa `pending` |
| GET | `/api/attendance/:id/history` | Riwayat audit catatan milik sendiri |

Detail catatan memuat `id`, `user_id`, `attendance_date`, `type`, `status`, `check_in_at`, `reason`, `admin_note`, `version`, dan metadata pembuatan serta pembaruan.

### Monitoring tugas pengurus

Semua rute berada di grup yang memerlukan autentikasi dan peran `teacher` atau `supervisor`; nama path `admin` dipertahankan untuk kompatibilitas tautan.

| Metode | Endpoint | Fungsi |
| --- | --- | --- |
| GET | `/api/admin/monitor` | KPI, daftar tugas seluruh anggota, anggota aktif; filter `status`, `user_id`, `date_from`, `date_to`, `search` |
| GET | `/api/admin/monitor/:id/history` | Riwayat audit perubahan satu tugas |
| POST | `/api/admin/monitor/verify/:id` | Verifikasi dengan `status` (`approved` atau `revision`) dan `admin_note` |
| POST | `/api/admin/monitor/delete/:id` | Hapus tugas berstatus apa pun beserta lampirannya |
| GET | `/api/admin/monitor/export-preview` | Pratinjau maksimal 10 baris dan total untuk filter ekspor tugas |

### Fitur tambahan pengurus dan anggota

| Metode | Endpoint | Akses | Fungsi |
| --- | --- | --- | --- |
| GET | `/api/admin/dashboard` | Pengurus | KPI, tren tugas 14 hari, ringkasan absensi hari ini, tren kehadiran 7 hari |
| GET | `/api/admin/users` | Pengurus | Daftar akun dengan filter `search`, `role`, `active` |
| POST | `/api/admin/users` | Pengurus | Tambah akun (`name`, `username`, `email`, `role`, `is_active`, `password`) |
| POST | `/api/admin/users/:id` | Pengurus | Ubah akun; `password` kosong berarti tidak diubah |
| POST | `/api/admin/users/:id/delete` | Pengurus | Hapus akun tanpa riwayat tugas/absensi |
| GET | `/api/admin/holidays` | Pengurus | Daftar hari libur dan pengaturan `skip_off_days` |
| POST | `/api/admin/holidays` | Pengurus | Tambah hari libur (`holiday_date`, `name`) |
| POST | `/api/admin/holidays/:id/delete` | Pengurus | Hapus hari libur |
| POST | `/api/admin/settings/skip-off-days` | Pengurus | Aktifkan/nonaktifkan pelewatan akhir pekan dan hari libur |
| GET | `/api/admin/attendance/recap` | Pengurus | Rekap bulanan (`month`, `user_id` opsional) |
| GET | `/admin/attendance/recap/print` | Pengurus | Halaman cetak/PDF rekap bulanan |
| GET | `/api/audit` | Login | Audit gabungan sesuai `PklAccess` (`type`, `date_from`, `date_to`, `page`) |
| GET | `/api/admin/audit` | Pengurus | Audit gabungan siswa penugasan (`type`, `date_from`, `date_to`, `page`) |
| GET | `/api/announcements` | Login | Pengumuman aktif untuk anggota; semua pengumuman untuk pengurus |
| POST | `/api/admin/announcements` | Pengurus | Publikasikan pengumuman (`title`, `body`, `is_active`) |
| POST | `/api/admin/announcements/:id` | Pengurus | Perbarui pengumuman |
| POST | `/api/admin/announcements/:id/delete` | Pengurus | Hapus pengumuman |
| GET | `/api/notifications` | Login | Feed notifikasi ringan dan jumlah belum dibaca |
| POST | `/api/notifications/read` | Login | Tandai notifikasi sudah dibaca |
| POST | `/api/profile/password` | Login | Ganti kata sandi sendiri (`current_password`, `new_password`, `confirm_password`) |
| GET | `/api/tasks/:id/history` | Anggota pemilik | Riwayat perubahan tugas milik sendiri |

Pada monitor, tanggal terbalik pada filter daftar saling ditukar oleh parser. Endpoint preview dan unduhan ekspor justru menolak rentang terbalik dengan `422`. Verifikasi revisi tanpa catatan ditolak, dan catatan lebih dari 2000 karakter ditolak. Parameter query daftar monitor adalah `status`, `user_id`, `date_from`, dan `date_to`.

### Absensi pengurus

| Metode | Endpoint | Fungsi |
| --- | --- | --- |
| GET | `/api/admin/attendance` | Roster tanggal `attendance_date` dengan filter `user_id`, `status`, `type`, `page`; 20 baris per halaman |
| POST | `/api/admin/attendance` | Tambah catatan untuk `user_id` anggota aktif pada tanggal yang sah |
| POST | `/api/admin/attendance/:id` | Koreksi lengkap dengan `version`, jenis, status, waktu masuk bila hadir, alasan, dan `admin_note` |
| GET | `/api/admin/attendance/:id/history` | Snapshot riwayat catatan anggota |

Nilai `status` roster mencakup `all`, `missing`, `pending`, `approved`, dan `rejected`. Nilai `type` mencakup `all`, `present`, dan `leave`. Untuk `present` pada input pengurus, `check_in_at` harus cocok dengan tanggal absensi dan tidak melewati waktu sekarang; format yang disarankan adalah `YYYY-MM-DD HH:mm:ss` WIB. Server menerima variasi format jam lainnya yang diizinkan validator. `reason` wajib untuk izin. `admin_note` wajib untuk koreksi dan penolakan.

### Transfer CSV pengurus

| Metode | Endpoint | Fungsi |
| --- | --- | --- |
| GET | `/api/admin/attendance/export-preview` | Pratinjau absensi dan total |
| GET | `/admin/monitor/export` | Unduh CSV tugas sesuai query filter |
| GET | `/admin/attendance/export` | Unduh CSV absensi sesuai query filter |
| GET | `/admin/attendance/import-template` | Unduh template impor |
| POST | `/api/admin/attendance/import-preview` | Periksa unggahan multipart `csv_file`, tanpa menulis database |
| POST | `/api/admin/attendance/import` | Konfirmasi dengan file yang sama, `preview_token`, dan `confirmed=1` |

Endpoint unduhan CSV berada di luar prefix `/api`, tetapi tetap dilindungi autentikasi pengurus. Endpoint preview mengembalikan header, filter tervalidasi, baris pratinjau, total, daftar anggota untuk pilihan, dan tanggal server.

## Pengujian

Pilih lingkungan uji sesuai jenis tes. Jangan menjalankan pengujian yang mengubah data pada database pengembangan atau produksi. Suite PHPUnit lengkap mencakup contoh tes database bawaan framework yang dapat mengubah skema, sehingga bukan perintah rutin untuk container aktif.

### Unit test tanpa database

Unit test di `tests/unit/` memeriksa aturan absensi, kesehatan aplikasi, serta struktur dan referensi frontend. Perintah ini tidak menjalankan tes integrasi dan dapat dipakai tanpa mengubah database bisnis:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

Opsi `--no-coverage --no-logging --do-not-cache-result` mencegah penulisan laporan atau cache ke mount yang mungkin read-only. Opsi tersebut dipakai pada seluruh perintah PHPUnit dalam dokumen ini.

PHPUnit berada di dev dependency Composer. Jangan menjalankan script `composer test` pada lingkungan aktif karena script tersebut menjalankan seluruh suite PHPUnit termasuk tes database framework.

### Integrasi absensi pada MariaDB terisolasi

`docker-compose.yml` di repositori hanya menyediakan layanan aplikasi dan database pengembangan. Repositori tidak menyertakan layanan uji Compose. Pengujian integrasi memerlukan aplikasi uji sementara dan MariaDB sementara yang disiapkan terpisah, dengan database `attendance_test` pada host `tugasmot-attendance-test-db`. Jangan memakai container aktif, database `tugasmot`, atau kredensial produksi.

Fixture menolak berjalan sebelum migrasi atau data apa pun bila ketentuan ini tidak terpenuhi:

- `ATTENDANCE_TEST_DB=1` aktif untuk proses tes.
- Konfigurasi grup `tests` memakai hostname tepat `tugasmot-attendance-test-db` dan database tepat `attendance_test`.
- Grup `tests` memakai driver `MySQLi` dengan kredensial khusus database sementara dan prefix `DBPrefix` kosong.
- Database sementara benar-benar dapat dibuang. Jangan arahkan host atau nama tersebut ke database aktif.

Konfigurasikan grup `tests` pada `.env` instance uji terisolasi atau variabel lingkungan container uji yang dipakai. Nilai pengaturan yang harus diperiksa adalah `database.tests.hostname`, `database.tests.database`, `database.tests.username`, `database.tests.password`, `database.tests.DBDriver`, dan `database.tests.DBPrefix`. Untuk menjalankan aplikasi web uji, grup default juga harus menunjuk database sementara. Periksa konfigurasi efektif Apache, karena `.env` di mount dapat lebih diutamakan daripada variabel Docker. Jangan memakai instance atau mount yang terhubung ke database aktif.

Setelah container aplikasi uji dan database sementara tersedia serta konfigurasi efektif telah diperiksa, siapkan skema dan fixture:

```bash
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 php tests/integration/prepare.php"
```

Fixture menjalankan migrasi aplikasi pada grup `tests`, dapat diulang, dan membuat atau memulihkan tiga akun fixture dengan ID tetap (pembimbing koordinator `1`, siswa `2` dan `3`). Penugasan akun browser tambahan ke pembimbing fixture dilepas agar roster deterministik, tanpa menghapus akun tersebut. Kredensial fixture hanya berlaku pada database sekali pakai dan tidak sama dengan akun demo. `prepare.php` tidak mengosongkan catatan absensi yang sudah ada.

Jalankan seluruh suite pada isolated test container:

```bash
docker exec tugasmot-attendance-test-app bash -c "cd /var/www/html && ATTENDANCE_TEST_DB=1 vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result"
```

Tes integrasi dibersihkan atau dilewati bila flag opt-in tidak diberikan. Saat dijalankan, `setUp()` tes absensi menghapus log serta catatan absensi pada database uji, mengaktifkan kembali fixture anggota, dan sebagian tes mengubah skema atau memasang trigger kegagalan audit untuk membuktikan rollback. Inilah alasan database harus sekali pakai. Suite penuh juga diperlukan sebelum uji browser CSV agar baris fixture deterministik.

### Uji browser

Skenario Playwright berada di `tests/browser/`. Pengujian ini memakai aplikasi uji di `http://localhost:8081`, bukan `http://localhost:8080` milik pengembangan. Container uji dan Playwright tidak disediakan oleh Compose utama; pasang dependensi browser secara terpisah di lingkungan uji.

| Skrip | Cakupan utama |
| --- | --- |
| `tests/browser/attendance.cjs` | Alur tombol Back browser, editor tersembunyi, dan navigasi profil |
| `tests/browser/attendance-editor.cjs` | Validasi catatan, keputusan, dan koreksi absensi |
| `tests/browser/attendance-ui.cjs` | Alur anggota dan pengurus pada lebar 320, 390, 1280, dan 1440px, filter, penyimpanan, serta mode gelap |
| `tests/browser/pkl-workflow.cjs` | Tiga peran, gambar TTD per catatan, batas hak guru, catatan bimbingan, gambar privat, PDF, dan mobile |
| `tests/browser/attendance-transfer.cjs` | Impor CSV, pratinjau ekspor, unduhan penuh, file berubah, konfirmasi, dan tampilan mobile gelap |

Jalankan suite PHPUnit integrasi pada lingkungan uji yang sama sebelum skenario browser yang bergantung pada fixture bersih. Skenario browser tidak selalu membersihkan keadaan yang dihasilkannya, jadi pengulangan alur dapat mengubah hasil yang diharapkan. Beberapa skrip memakai Chromium bawaan Playwright dan tidak membaca `CHROMIUM_PATH`; skrip lain mendukung `CHROMIUM_PATH`. Screenshot pengujian ditulis ke `/tmp`. Jangan mengarahkan pengujian browser ke database aktif.

### Pemeriksaan lain

```bash
# Sintaks seluruh berkas PHP aplikasi
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Daftar rute efektif
docker exec tugasmot-app bash -c "cd /var/www/html && php spark routes"
```

## Pemeliharaan dan Deployment

### Pembaruan database aktif

Cadangkan database dan `writable/uploads/` secara privat sebelum pembaruan. Lampiran berada di luar volume database dan tidak ikut tercakup oleh dump SQL. Setelah backup diverifikasi dan dapat dipulihkan, terapkan perubahan skema hanya melalui migrasi:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
```

Jangan menjalankan `php spark db:seed DatabaseSeeder`, `php spark migrate:refresh`, `docker compose down -v`, atau reset volume pada database aktif. Seeder membuat data contoh dan dapat menambah lampiran. Migrasi menambah atau mengubah skema tanpa mengganti data bisnis; tetap cadangkan terlebih dahulu karena migrasi tidak menggantikan prosedur rollback.

### Backup dan pemulihan

- Simpan dump MariaDB terenkripsi di lokasi privat di luar repositori dan akses publik.
- Cadangkan direktori lampiran privat bersama database pada titik waktu yang berdekatan.
- Uji pemulihan secara berkala pada lingkungan sekali pakai sebelum mengandalkan backup.
- Jangan menaruh dump, file CSV berisi data nyata, kredensial, atau `writable/` di commit.
- Saat mengubah dependensi atau aplikasi, siapkan jendela pemeliharaan dan periksa kompatibilitas migrasi terlebih dahulu.

### Rekomendasi produksi

Compose proyek ini ditujukan untuk pengembangan. `tugasmot-app` mem-publish port 8080 ke seluruh antarmuka host dan memakai kredensial database demo. Hardening produksi perlu direncanakan dan diuji terpisah; jangan menganggap konfigurasi pengembangan sudah siap menghadapi internet publik.

- Jalankan aplikasi di belakang reverse proxy HTTPS dan batasi port 8080 serta database dari akses publik.
- Set `CI_ENVIRONMENT=production`, URL dasar HTTPS yang benar, `app.forceGlobalSecureRequests`, cookie aman, dan `encryption.key` yang kuat.
- Ganti seluruh kredensial demo, gunakan rahasia dari mekanisme pengelolaan yang aman, dan jangan membagikan file `.env`.
- Batasi direktori `writable/` ke proses aplikasi. Jangan menyajikan lampiran atau backup melalui web server statis.
- Terapkan backup terenkripsi, log akses, pembaruan keamanan image, dan pemantauan disk.
- Alihkan dependensi font atau ikon ke hosting sendiri jika pengguna tidak boleh bergantung pada Google Fonts.

## Troubleshooting

### Aplikasi tidak dapat dibuka

Periksa container dan log:

```bash
docker compose ps
docker compose logs app
docker compose logs db
```

Pastikan database sehat, `.env` tidak menunjuk host yang salah, migrasi sudah dijalankan pada database yang benar, dan port 8080 tidak dipakai proses lain. Jangan menghapus volume sebagai langkah pertama karena tindakan itu menghapus data.

### Error koneksi database atau data ternyata dari database lain

Periksa konfigurasi efektif container, bukan hanya variabel shell atau Compose. `.env` yang sudah ada dapat memiliki prioritas lebih tinggi daripada variabel Docker berdot atau bergaris bawah. Pastikan `database.default.*` untuk aplikasi dan `database.tests.*` untuk tes terisolasi menunjuk target yang benar. Lemparan `Disposable attendance database required.` berarti `ATTENDANCE_TEST_DB=1` tidak aktif atau host/database grup `tests` bukan pasangan `tugasmot-attendance-test-db` dan `attendance_test`.

### Login ditolak sementara dengan HTTP 429

Pembatasan lima pemeriksaan login per menit berlaku untuk pasangan IP dan identifier. Tunggu satu menit. Periksa kredensial dan pastikan akun aktif. Jangan menambah bypass atau menghapus data throttler sebagai solusi biasa.

### Mutasi ditolak karena CSRF

Muat ulang sesi untuk memperoleh token baru, baca `csrf.name`, `csrf.hash`, dan `csrf.header` dari respons, lalu kirim header `X-CSRF-TOKEN` yang sesuai. Token lama tidak berlaku setelah submit. Cookie sesi harus ikut dikirim oleh klien. Jangan menonaktifkan filter CSRF untuk mengatasi error klien.

### Simpan absensi menghasilkan HTTP 409

Versi catatan sudah berubah atau tanggal sudah memiliki catatan. Muat ulang roster dan baca nilai `version` terbaru sebelum mencoba lagi. Pada impor, `409` juga dapat berarti file berubah, konfirmasi tidak dikirim, token sesi kedaluwarsa, atau pengguna sesi berbeda. Ulangi pemeriksaan CSV agar token baru dibuat.

### KPI atau daftar tidak berubah setelah data diperbarui

Absensi dan preview ekspor tidak memakai cache API. Muat ulang data atau periksa filter yang aktif. Pada mode pengembangan, stamp hot reload hanya memantau file yang didukung dan endpoint stamp mengembalikan `404` pada produksi. Pastikan request selesai dan respons terbaru berasal dari server yang benar.

### Tombol atau operator Material tidak tampil

Aset Material ada di `public/assets/vendor/material/` dan tidak dilacak Git. Jika direktori itu kosong, jalankan:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && bun install --frozen-lockfile && bun run sync:material"
```

Periksa log browser untuk file aset yang gagal dimuat. Ikon dan font yang dimuat dari Google Fonts tetap memerlukan koneksi jaringan. Jika jaringan memblokir sumber tersebut, hosting aset sendiri diperlukan.

### Tata letak tidak sesuai lebar layar

Perangkat mobile memakai app shell 480px dan bottom bar. Perangkat yang terdeteksi desktop memakai sidebar penuh mulai lebar 720px. Deteksi mengutamakan User Agent sebelum fallback DPI/pointer; `840px` bukan breakpoint utama. Jika browser desktop memalsukan User Agent sebagai mobile atau sebaliknya, hasil deteksi dapat berbeda. Uji pada browser normal dan bandingkan sebelum mengubah ambang breakpoint.

### Unggahan ditolak

PHP image mengizinkan unggahan 8 MiB dan total body 10 MiB, tetapi batas domain tetap lebih kecil: satu lampiran tugas maksimal 5 MiB dengan tipe yang diizinkan, sedangkan CSV impor maksimal 1 MiB, tanpa batas jumlah baris, serta ekstensi `.csv`. Laporan ekspor dan template impor memakai header yang sama sehingga laporan dapat diimpor kembali; baris anggota/tanggal yang sudah ada diperbarui sebagai versi baru dengan audit. Periksa ukuran, tipe MIME nyata, ekstensi, header CSV, dan pesan validasi per baris.

## Kontribusi

Periksa migrasi, rute, validasi, transaksi, otorisasi, dan konvensi frontend sebelum mengubah perilaku. Aturan teknis untuk kontributor dan agent tercatat di [AGENTS.md](AGENTS.md), termasuk larangan inline script dan perangkaian HTML dari input pengguna.

Gunakan pesan commit bergaya Conventional Commits dalam bahasa Inggris, mengikuti riwayat repositori. Contoh riwayat: `feat(reports): add CSV exports and validated attendance import` dan `fix(attendance): align UI and edit popup with task workflows`. Jelaskan alasan dan dampak perubahan di badan commit bila perubahannya tidak sepele.

Jalankan pemeriksaan yang sesuai dengan perubahan:

- PHP lint dan `php spark routes` untuk perubahan PHP atau rute.
- Unit test `tests/unit/` untuk perubahan domain atau frontend.
- Suite integrasi penuh pada database sekali pakai untuk perubahan absensi, CSV, transaksi, atau otorisasi.
- Skenario browser terkait pada lingkungan uji jika perubahan menyentuh alur antarmuka.

Jangan memasukkan kredensial, `.env`, database dump, data absensi atau tugas nyata, lampiran privat, screenshot berisi data pribadi, atau file lingkungan lokal ke dalam commit. Jangan menurunkan validasi, melewati transaksi, atau mematikan lapisan keamanan untuk meluluskan tes. Jika menemukan masalah keamanan atau data pribadi, laporkan secara privat kepada pemilik repositori, jangan membukanya sebagai issue publik berisi data sensitif.

## Lisensi

Proyek ini memakai lisensi MIT. Lihat [LICENSE](LICENSE) untuk ketentuan lengkap, termasuk pemberitahuan hak cipta dan atribusi CodeIgniter Foundation yang dipertahankan.
