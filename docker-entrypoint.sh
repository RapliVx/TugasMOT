#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/html"
WRITABLE_DIR="${APP_DIR}/writable"

mkdir -p \
    "${WRITABLE_DIR}/cache" \
    "${WRITABLE_DIR}/logs" \
    "${WRITABLE_DIR}/session" \
    "${WRITABLE_DIR}/debugbar" \
    "${WRITABLE_DIR}/uploads/tasks"

chown -R www-data:www-data "${WRITABLE_DIR}"
chmod -R 775 "${WRITABLE_DIR}"

if [ ! -f "${APP_DIR}/.env" ] && [ -f "${APP_DIR}/.env.example" ]; then
    cp "${APP_DIR}/.env.example" "${APP_DIR}/.env"
fi

if [ ! -f "${APP_DIR}/vendor/autoload.php" ] && [ -f "${APP_DIR}/composer.json" ]; then
    composer install --no-interaction --working-dir="${APP_DIR}"
fi

exec apache2-foreground
