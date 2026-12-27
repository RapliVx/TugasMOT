# Panduan Kontribusi TugasMOT

Terima kasih telah berkontribusi pada **TugasMOT**. Ikuti panduan singkat ini agar perubahan tetap konsisten, aman, dan mudah ditinjau.

## Pengembangan Lokal

1. Salin `.env.example` menjadi `.env` jika belum tersedia.
2. Jalankan aplikasi dengan Docker Compose:
   ```bash
   docker compose up -d --build
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark migrate"
   ```
3. Untuk database lokal kosong, seeder demo boleh dijalankan:
   ```bash
   docker exec tugasmot-app bash -c "cd /var/www/html && php spark db:seed DatabaseSeeder"
   ```
   Jangan menjalankan seeder atau reset pada database aktif yang berisi data nyata.

## Konvensi Kode & Keamanan

- Ikuti panduan arsitektur dan otorisasi `PklAccess` di [AGENTS.md](AGENTS.md).
- Dilarang menulis inline `<script>`, `<style>`, atau inline event handler di berkas HTML (diblokir CSP `script-src 'self'`).
- Selalu bind data dinamis di frontend melalui `textContent`, `setMultilineText()`, atau `setAttribute()`.
- Gunakan bahasa Indonesia yang jelas untuk seluruh teks antarmuka.
- Pertahankan token warna dan pola komponen Material 3 (`ocean`).

## Pengujian Sebelum Commit

```bash
# Lint PHP
docker exec tugasmot-app bash -c "cd /var/www/html && find app -name '*.php' -print0 | xargs -0 -n1 php -l"

# Cek sintaks JavaScript
find public/assets/js public/modules -name '*.js' -print0 | xargs -0 -n1 node --check

# Unit test
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

Pengujian integrasi (`tests/integration/`) dan browser Playwright (`tests/browser/`) wajib berjalan pada container uji sekali pakai (`tugasmot-attendance-test-db`, database `attendance_test`, `ATTENDANCE_TEST_DB=1`).

## Format Commit

Gunakan Conventional Commits dalam bahasa Inggris singkat atau deskriptif:

- `feat(scope): ...` untuk fitur baru
- `fix(scope): ...` untuk perbaikan bug
- `refactor(scope): ...` untuk perapian tanpa mengubah perilaku
- `style(scope): ...` untuk penyesuaian tampilan/CSS
- `docs: ...` untuk dokumentasi
- `chore(repo): ...` untuk konfigurasi repositori/CI

Jangan menyertakan `.env`, dump database, lampiran privat, atau data siswa nyata dalam commit.
