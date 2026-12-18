# Render with an external MySQL database

The root `render.yaml` configures the existing Render web service for MySQL. It does not create a database or import data. The Docker image includes `pdo_mysql`.

## Host the existing database

Railway is a convenient demo option because it supports MySQL and provides a public TCP proxy. Its Free plan has a limited monthly usage allowance; database and proxy usage can exhaust the allowance and pause the service. Review Railway's current plan limits before proceeding.

1. Create a Railway MySQL service on the Free plan. This is an empty hosting target for the existing database, not a replacement for its data.
2. In the MySQL service's **Settings → Networking**, enable **Public Access** to create its TCP proxy.
3. Export the existing XAMPP database, including its schema and data, from phpMyAdmin. Keep the SQL dump private and out of Git.
4. Import that dump into Railway MySQL using the host and port from Railway's `MYSQL_PUBLIC_URL` and a MySQL client such as MySQL Workbench. Do not send the URL or password in chat or commit them.

## Configure Render

In the Render web service's **Environment** settings:

- Set `DB_CONNECTION` to `mysql`.
- Set `DB_URL` to the Railway `MYSQL_PUBLIC_URL`.
- Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL` to the service's HTTPS URL.
- Keep `SESSION_DRIVER=database`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, and `LOG_CHANNEL=stderr`.
- Keep the existing `APP_KEY` if one is already configured. If it is missing, generate it once and save it as a Render secret.

Save the environment changes and redeploy. In the Render Shell, run `php artisan config:clear`, then `php artisan migrate:status`. If the imported database has Laravel's migrations table, run `php artisan migrate --force` to apply pending migrations. Do not run seeders when you want to preserve the imported data.

Render's Free filesystem is ephemeral, so product-image uploads on the local `public` disk can disappear after a deploy or restart. Free hosting is suitable for a demo, not durable POS records or uploads.
