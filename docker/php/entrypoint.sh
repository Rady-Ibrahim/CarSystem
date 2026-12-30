#!/bin/sh
set -eu

for path in storage/logs storage/framework bootstrap/cache; do
    mkdir -p "$path"
    chown -R www-data:www-data "$path"
    chmod -R ug+rwX "$path"
done

if [ "${1:-}" = "php-fpm" ]; then
    exec "$@"
fi

exec su-exec www-data "$@"
