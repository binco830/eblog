#!/bin/sh
# 容器启动前确保 data/ photo/ 存在且 www-data 可写（适配 NAS 挂载目录）
set -e
DATA_DIR=/var/www/html/data
PHOTO_DIR=/var/www/html/photo
mkdir -p "$DATA_DIR" "$PHOTO_DIR"

if [ "$(id -u)" = "0" ]; then
    WWW_UID="$(id -u www-data)"
    NEED_FIX=0
    for d in "$DATA_DIR" "$PHOTO_DIR"; do
        if [ "$(stat -c '%u' "$d" 2>/dev/null || echo '')" != "$WWW_UID" ]; then
            NEED_FIX=1
        fi
    done
    if [ "$NEED_FIX" = "1" ]; then
        chown -R www-data:www-data "$DATA_DIR" "$PHOTO_DIR" 2>/dev/null || true
        chmod -R 775 "$DATA_DIR" "$PHOTO_DIR" 2>/dev/null || true
    fi
fi

exec "$@"
