# Database backups

The application creates a MySQL or MariaDB dump at 11:00 PM in the configured application timezone. Backups are saved under `storage/app/private/backups` and are not automatically deleted.

Run a backup manually with:

```powershell
php artisan database:backup
```

The command requires `mysqldump`. If it is not on `PATH`, set `DB_DUMP_BINARY` in `.env` to the full executable path, for example:

```dotenv
DB_DUMP_BINARY="C:\xampp\mysql\bin\mysqldump.exe"
```

The application database connection in `.env` must be configured for MySQL or MariaDB (`DB_CONNECTION=mysql` or `mariadb`).

Laravel's scheduler must be invoked regularly for the daily backup to run. On Windows, create a Task Scheduler task that runs every minute:

- **Program/script:** `C:\xampp\php\php.exe`
- **Arguments:** `artisan schedule:run`
- **Start in:** the project directory

Check `php artisan schedule:list` to confirm that `database:backup` is scheduled. Copy backup files to a separate safe location regularly; a backup stored only on the same machine is not protection against disk loss.
