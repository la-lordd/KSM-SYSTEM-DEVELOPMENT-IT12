#!/bin/sh
set -eu

port="${PORT:-10000}"
case "$port" in
    ''|*[!0-9]*)
        echo "PORT must be a numeric TCP port." >&2
        exit 1
        ;;
esac

chown www-data:www-data /var/www/html/storage/app/public
sed -ri "s|^Listen [0-9]+$|Listen ${port}|" /etc/apache2/ports.conf
sed -ri "s|<VirtualHost \\*:[0-9]+>|<VirtualHost *:${port}>|" \
    /etc/apache2/sites-available/000-default.conf

php artisan config:clear --no-interaction
php artisan migrate --force --no-interaction
php artisan db:seed --class=UserSeeder --force --no-interaction

case "${SEED_DEMO_DATA:-false}" in
    true)
        php artisan db:seed --class=CustomerSeeder --force --no-interaction
        php artisan db:seed --class=ProductSeeder --force --no-interaction
        ;;
    false)
        ;;
    *)
        echo "SEED_DEMO_DATA must be either true or false." >&2
        exit 1
        ;;
esac

exec "$@"
