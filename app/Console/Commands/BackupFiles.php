<?php

namespace App\Console\Commands;

use App\Support\BackupRetention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class BackupFiles extends Command
{
    protected $signature = 'backup:files {--path= : Target directory} {--keep= : Number of archives to keep}';

    protected $description = 'Archive uploaded files (storage/app: public media and private files) and prune old archives.';

    public function handle(): int
    {
        $directory = rtrim((string) ($this->option('path') ?: config('backup.path')), '/');
        $keep = max(1, (int) ($this->option('keep') ?: config('backup.keep_files')));
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->error('Backup directory cannot be created.');

            return self::FAILURE;
        }

        $target = $directory.'/files-'.now()->utc()->format('Ymd\THis\Z').'.tar.gz';
        $process = new Process([(string) config('backup.tar_binary'), '-czf', $target.'.partial', '-C', storage_path('app'), '.']);
        $process->setTimeout((int) config('backup.timeout_seconds'));
        $process->run();

        if (!$process->isSuccessful()) {
            @unlink($target.'.partial');
            Log::error('File backup failed.', ['exit' => $process->getExitCode(), 'error' => trim(substr($process->getErrorOutput(), 0, 500))]);
            $this->error('File backup failed.');

            return self::FAILURE;
        }

        rename($target.'.partial', $target);
        chmod($target, 0600);
        $removed = BackupRetention::prune($directory, 'files-', $keep);
        Log::info('File backup written.', ['file' => basename($target), 'bytes' => filesize($target), 'pruned' => $removed]);
        $this->info('File backup: '.$target);

        return self::SUCCESS;
    }
}
