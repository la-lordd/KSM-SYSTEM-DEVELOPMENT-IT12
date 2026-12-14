<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'database:backup';

    protected $description = 'Create a private SQL backup of the MySQL database';

    public function handle(): int
    {
        $connectionName = config('database.default');
        $connection = DB::connection($connectionName);
        $database = $connection->getConfig();

        if (! in_array($database['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('Database backups require a MySQL or MariaDB connection.');

            return self::FAILURE;
        }

        $backupDirectory = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDirectory);

        $timestamp = now()->format('Ymd_His');
        $backupPath = $backupDirectory.DIRECTORY_SEPARATOR."database_{$timestamp}.sql";
        $partialPath = $backupPath.'.partial';
        $credentialsPath = $backupDirectory.DIRECTORY_SEPARATOR.'.mysql-client_'.bin2hex(random_bytes(8)).'.cnf';

        $credentials = [
            'host' => $database['host'] ?? '127.0.0.1',
            'user' => $database['username'] ?? '',
            'password' => $database['password'] ?? '',
        ];

        if (! empty($database['port'])) {
            $credentials['port'] = (string) $database['port'];
        }

        if (! empty($database['unix_socket'])) {
            $credentials['socket'] = $database['unix_socket'];
        }

        $optionFile = "[client]\n";
        foreach ($credentials as $key => $value) {
            $optionFile .= $key.'='.$this->quoteOptionFileValue((string) $value)."\n";
        }

        try {
            if (File::put($credentialsPath, $optionFile) === false) {
                throw new RuntimeException('Could not write temporary database credentials.');
            }

            if (DIRECTORY_SEPARATOR !== '\\' && ! chmod($credentialsPath, 0600)) {
                throw new RuntimeException('Could not restrict access to temporary database credentials.');
            }

            $process = new Process([
                config("database.connections.{$connectionName}.dump_binary", 'mysqldump'),
                '--defaults-extra-file='.$credentialsPath,
                '--single-transaction',
                '--quick',
                '--routines',
                '--events',
                '--triggers',
                '--result-file='.$partialPath,
                '--databases',
                $database['database'],
            ]);
            $process->setTimeout(null);

            try {
                $process->run();
            } catch (ProcessStartFailedException $exception) {
                File::delete($partialPath);
                $this->error(
                    'Could not start mysqldump. Set DB_DUMP_BINARY to its executable path. '.$exception->getMessage()
                );

                return self::FAILURE;
            }

            if (! $process->isSuccessful()) {
                File::delete($partialPath);
                $this->error('Database backup failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));

                return self::FAILURE;
            }

            if (! is_file($partialPath) || filesize($partialPath) === 0) {
                File::delete($partialPath);
                $this->error('Database backup failed: mysqldump produced an empty file.');

                return self::FAILURE;
            }

            if (! rename($partialPath, $backupPath)) {
                File::delete($partialPath);
                $this->error('Database backup failed: could not finalize the backup file.');

                return self::FAILURE;
            }
        } finally {
            File::delete($credentialsPath);
        }

        $this->info("Database backup saved to {$backupPath}");

        return self::SUCCESS;
    }

    private function quoteOptionFileValue(string $value): string
    {
        return '"'.addcslashes($value, '\\"').'"';
    }
}
