<?php

namespace App\Console\Commands;

use App\Support\BackupRetention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database
        {--path= : Target directory (default: config backup.path)}
        {--keep= : Number of database backups to keep}
        {--label=scheduled : Short label in the file name, e.g. pre-deploy}
        {--connection= : Database connection (default: database.default)}';

    protected $description = 'Write a compressed database dump and prune old dumps.';

    public function handle(): int
    {
        $directory = rtrim((string) ($this->option('path') ?: config('backup.path')), '/');
        $keep = max(1, (int) ($this->option('keep') ?: config('backup.keep_database')));
        $label = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $this->option('label'))) ?: 'scheduled';

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->error('Backup directory cannot be created.');

            return self::FAILURE;
        }

        $connection = (string) ($this->option('connection') ?: config('database.default'));
        $config = config("database.connections.$connection");
        $stamp = now()->utc()->format('Ymd\THis\Z');

        try {
            $file = match ($config['driver'] ?? null) {
                'mysql', 'mariadb' => $this->dumpMysql($config, "$directory/db-$stamp-$label.sql.gz"),
                'sqlite' => $this->copySqlite($config, "$directory/db-$stamp-$label.sqlite.gz"),
                default => throw new \RuntimeException('Unsupported database driver for backup.'),
            };
        } catch (Throwable $exception) {
            Log::error('Database backup failed.', ['connection' => $connection, 'error' => $exception->getMessage()]);
            $this->error('Database backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        chmod($file, 0600);
        $removed = BackupRetention::prune($directory, 'db-', $keep);
        Log::info('Database backup written.', ['file' => basename($file), 'bytes' => filesize($file), 'pruned' => $removed]);
        $this->info('Database backup: '.$file);

        return self::SUCCESS;
    }

    private function dumpMysql(array $config, string $target): string
    {
        $command = [
            (string) config('backup.mysqldump_binary'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? '3306'),
            '--user='.($config['username'] ?? ''),
            (string) ($config['database'] ?? ''),
        ];
        if (!empty($config['unix_socket'])) {
            $command[] = '--socket='.$config['unix_socket'];
        }

        // The password goes through the environment, never the command line.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
        $process->setTimeout((int) config('backup.timeout_seconds'));

        $partial = $target.'.partial';
        $gz = gzopen($partial, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException('Backup file cannot be opened.');
        }

        $errors = '';
        try {
            $process->run(function (string $type, string $buffer) use ($gz, &$errors): void {
                if ($type === Process::OUT) {
                    gzwrite($gz, $buffer);
                } else {
                    $errors .= $buffer;
                }
            });
        } finally {
            gzclose($gz);
        }

        if (!$process->isSuccessful()) {
            @unlink($partial);
            throw new \RuntimeException('mysqldump exited with '.$process->getExitCode().': '.trim(substr($errors, 0, 500)));
        }

        rename($partial, $target);

        return $target;
    }

    private function copySqlite(array $config, string $target): string
    {
        $source = (string) ($config['database'] ?? '');
        if ($source === '' || $source === ':memory:' || !is_file($source)) {
            throw new \RuntimeException('SQLite database file not found.');
        }

        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');
        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);

        return $target;
    }
}
