# Deploying to Render with TiDB Cloud

The root `render.yaml` configures a free Render web service for TiDB Cloud using the MySQL protocol. It does not create a TiDB cluster or copy the existing XAMPP data. The Docker image includes `pdo_mysql` and the system CA certificates needed for verified TLS.

## Create and allow access to TiDB

1. Create a TiDB Cloud Starter cluster and a database for the POS application.
2. In TiDB Cloud's network access settings, allow the outbound IP ranges for the Render service's region. Use the ranges published by [Render](https://render.com/docs/outbound-ip-addresses); do not allow all IP addresses.
3. Copy the cluster's endpoint hostname, port, database name, exact username, and password from TiDB's connection dialog. For shared public endpoints, the username can include a required cluster/account prefix. TiDB Cloud Starter uses TLS and commonly exposes its MySQL endpoint on port `4000`; use the port shown by TiDB if it differs.

## Configure Render

Create or update the Render web service from `render.yaml`. In the service's **Environment** settings, enter the TiDB values for `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. Keep these settings:

| Variable | Value |
| --- | --- |
| `DB_CONNECTION` | `mysql` |
| `DB_PLATFORM` | `tidb` |
| `DB_PORT` | TiDB endpoint port, normally `4000` |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT` | `true` |

Use the individual connection settings, not `DB_URL`; remove any old `DB_URL` variable from the Render service if one remains. Keep `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL` set to the Render HTTPS URL. Preserve the existing `APP_KEY` when updating a deployed service. The free-service blueprint stores sessions and cache on the local filesystem and uses a synchronous queue and stderr logging. Sessions can be lost when Render restarts or redeploys the service.

Set the `KSM_*_EMAIL` and `KSM_*_PASSWORD` variables for Admin, Manager, Cashier, and Inventory in Render's Environment settings. Use four distinct valid emails and passwords of at least 8 characters; keep all passwords as Render secrets. Startup creates or synchronizes the Owner, Store Manager, Cashier, and Inventory Clerk accounts after migrations, using the existing role permissions—no public account-creation page is added. Sign in with each account's email and password, not its internal username. If any account settings are missing or invalid, startup fails and the deployment logs identify the problem.

The Render blueprint sets `SEED_DEMO_DATA=true`. This idempotently adds three demo customers, one demo supplier, and sample products with sample prices and starting inventory. It does not create orders, payments, or sales reports. These prices and quantities are examples, not verified business data. Set `SEED_DEMO_DATA=false` before importing real catalog data to prevent additional demo records; this does not delete demo records already created.

After saving the environment variables, deploy the service. Container startup clears Laravel's configuration cache and applies pending migrations automatically, so a Render Shell is not required. Check the deployment logs for successful migration output; a database connection failure stops startup and appears in those logs.

The migrations create the app schema in TiDB. The dashboard notification triggers have been replaced with Eloquent model events because TiDB does not support database triggers. Keep `DB_PLATFORM=tidb` set so compatibility migrations do not try to run unsupported trigger DDL.

See TiDB's [MySQL compatibility notes](https://docs.pingcap.com/tidbcloud/mysql-compatibility/) for unsupported MySQL features and its [TLS connection guide](https://docs.pingcap.com/tidbcloud/secure-connections-to-serverless-clusters/?plan=starter) for certificate requirements.

## Move the existing XAMPP data

Keep a private backup of the XAMPP database before exporting. After the first successful Render deployment has created the schema in TiDB, export the application tables' **data only** from phpMyAdmin and import that SQL into TiDB using a database client or TiDB's SQL editor:

- Do not export/import table structure; Laravel migrations create it.
- Exclude the `migrations` table so the TiDB migration history remains intact.
- Do not include trigger definitions. TiDB does not support importing MySQL triggers.
- Keep the SQL dump and all database credentials out of Git and chat.

If the database contains data not represented by the current Laravel migrations, reconcile that schema separately before importing; do not overwrite the XAMPP database.

## Operational notes

- If the app cannot connect, check the TiDB host, port, username, password, database, TLS settings, and Render-region IP allowlist. Do not disable certificate verification to work around a connection problem.
- Render's free service filesystem is ephemeral. Product images stored on the local `public` disk may disappear after a restart or deploy; use persistent object storage for durable uploads.
- Free hosting can sleep or have limited resources and is best suited to demos, not as the only durable POS deployment.
