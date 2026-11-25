#!/usr/bin/env bash
set -euo pipefail

WRITABLE_DIR="/var/www/html/writable"

mkdir -p \
    "${WRITABLE_DIR}/cache" \
    "${WRITABLE_DIR}/logs" \
    "${WRITABLE_DIR}/session" \
    "${WRITABLE_DIR}/debugbar" \
    "${WRITABLE_DIR}/uploads/tasks"

chown -R www-data:www-data "${WRITABLE_DIR}"
chmod -R 775 "${WRITABLE_DIR}"

exec apache2-foreground
