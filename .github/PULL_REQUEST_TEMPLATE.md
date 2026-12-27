## Ringkasan Perubahan
Jelaskan perubahan utama dan alasan teknisnya.

## Daftar Periksa
- [ ] `find app -name '*.php' -print0 | xargs -0 -n1 php -l` lulus tanpa error.
- [ ] `find public/assets/js public/modules -name '*.js' -print0 | xargs -0 -n1 node --check` lulus tanpa error.
- [ ] `vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit` lulus.
- [ ] Perubahan API/migrasi/UI sudah diuji pada database uji sekali pakai (bukan database aktif).
- [ ] Tidak ada inline `<script>`, `<style>`, atau event handler di HTML.
- [ ] Data dinamis di frontend diikat melalui `textContent` / `setAttribute` (anti-XSS).
- [ ] Tidak menyertakan `.env`, dump database, lampiran privat, atau data siswa nyata.
