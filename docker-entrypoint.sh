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

if [ -n "${KSM_ADMIN_EMAIL:-}" ] || [ -n "${KSM_ADMIN_PASSWORD:-}" ]; then
    if [ -z "${KSM_ADMIN_EMAIL:-}" ] || [ -z "${KSM_ADMIN_PASSWORD:-}" ]; then
        echo "Both KSM_ADMIN_EMAIL and KSM_ADMIN_PASSWORD must be set to bootstrap the owner account." >&2
        exit 1
    fi

    php artisan db:seed --class=OwnerAccountSeeder --force --no-interaction
else
    echo "Owner account not bootstrapped; set KSM_ADMIN_EMAIL and KSM_ADMIN_PASSWORD in the service environment." >&2
fi

exec "$@"
