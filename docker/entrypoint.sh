#!/bin/sh
# 容器启动前确保 data/ photo-public/ photo-private/ photo-cache/ 存在且 www-data 可写（适配 NAS 挂载目录）
set -e
DATA_DIR=/var/www/html/data
PUBLIC_DIR=/var/www/html/photo-public
PRIVATE_DIR=/var/www/html/photo-private
CACHE_DIR=/var/www/html/photo-cache
mkdir -p "$DATA_DIR" "$PUBLIC_DIR" "$PRIVATE_DIR" "$CACHE_DIR/public" "$CACHE_DIR/private"

if [ "$(id -u)" = "0" ]; then
    WWW_UID="$(id -u www-data)"
    NEED_FIX=0
    for d in "$DATA_DIR" "$PUBLIC_DIR" "$PRIVATE_DIR" "$CACHE_DIR"; do
        if [ "$(stat -c '%u' "$d" 2>/dev/null || echo '')" != "$WWW_UID" ]; then
            NEED_FIX=1
        fi
    done
    if [ "$NEED_FIX" = "1" ]; then
        chown -R www-data:www-data "$DATA_DIR" "$PUBLIC_DIR" "$PRIVATE_DIR" "$CACHE_DIR" 2>/dev/null || true
        chmod -R 775 "$DATA_DIR" "$PUBLIC_DIR" "$PRIVATE_DIR" "$CACHE_DIR" 2>/dev/null || true
    fi
fi

exec "$@"
