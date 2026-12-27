# Pengujian TugasMOT

Direktori ini dibagi menjadi tiga jenis pengujian:

## 1. Unit Test (`tests/unit/`)

Menguji aturan domain, konfigurasi keamanan, dan struktur frontend tanpa database. Aman dijalankan pada container aktif:

```bash
docker exec tugasmot-app bash -c "cd /var/www/html && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/unit"
```

## 2. Integration Test (`tests/integration/`)

Menguji query MariaDB, migrasi, otorisasi `PklAccess`, tanda tangan, serta ekspor/impor CSV. **Wajib** dijalankan pada database uji sekali pakai (`tugasmot-attendance-test-db`, database `attendance_test`, `ATTENDANCE_TEST_DB=1`):

```bash
docker exec -e ATTENDANCE_TEST_DB=1 tugasmot-attendance-test-app bash -c "cd /var/www/html && php tests/integration/prepare.php && vendor/bin/phpunit --no-coverage --no-logging --do-not-cache-result tests/integration"
```

## 3. Browser Test (`tests/browser/`)

Skenario Playwright end-to-end yang menargetkan aplikasi uji di `http://localhost:8081`:

- `attendance.cjs`
- `attendance-editor.cjs`
- `attendance-ui.cjs`
- `attendance-transfer.cjs`
- `pkl-workflow.cjs`

Jalankan suite integrasi terlebih dahulu sebelum menjalankan skenario browser agar fixture kembali bersih.
