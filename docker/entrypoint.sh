#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/html"
WRITABLE_DIR="${APP_DIR}/writable"

mkdir -p \
    "${WRITABLE_DIR}/cache" \
    "${WRITABLE_DIR}/logs" \
    "${WRITABLE_DIR}/session" \
    "${WRITABLE_DIR}/debugbar" \
    "${WRITABLE_DIR}/uploads/tasks" \
    "${WRITABLE_DIR}/uploads/attendance-signatures"

chown -R www-data:www-data "${WRITABLE_DIR}"
chmod -R 775 "${WRITABLE_DIR}"

if [ ! -f "${APP_DIR}/.env" ] && [ -f "${APP_DIR}/.env.example" ]; then
    cp "${APP_DIR}/.env.example" "${APP_DIR}/.env"
fi

if [ ! -f "${APP_DIR}/vendor/autoload.php" ] && [ -f "${APP_DIR}/composer.json" ]; then
    composer install --no-interaction --working-dir="${APP_DIR}"
fi

if [ ! -d "${APP_DIR}/node_modules/material/dist" ] && [ -f "${APP_DIR}/package.json" ]; then
    bun install --cwd "${APP_DIR}" --frozen-lockfile || bun install --cwd "${APP_DIR}"
fi

if [ -d "${APP_DIR}/node_modules/material/dist" ] && [ ! -f "${APP_DIR}/public/assets/vendor/material/elements/index.js" ]; then
    mkdir -p "${APP_DIR}/public/assets/vendor"
    rm -rf "${APP_DIR}/public/assets/vendor/material"
    cp -r "${APP_DIR}/node_modules/material/dist" "${APP_DIR}/public/assets/vendor/material"
fi

if [ -f "${APP_DIR}/node_modules/chart.js/dist/chart.umd.min.js" ] && [ ! -f "${APP_DIR}/public/assets/vendor/chartjs/chart.umd.min.js" ]; then
    mkdir -p "${APP_DIR}/public/assets/vendor/chartjs"
    cp "${APP_DIR}/node_modules/chart.js/dist/chart.umd.min.js" "${APP_DIR}/public/assets/vendor/chartjs/"
fi

exec apache2-foreground
