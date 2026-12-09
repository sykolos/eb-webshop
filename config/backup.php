<?php

return [
    // Daily database dump and weekly upload archive (App\Console\Kernel).
    'enabled' => (bool) env('BACKUP_ENABLED', true),

    // Kept outside storage/app so the upload archive never contains backups.
    'path' => env('BACKUP_PATH', storage_path('backups')),

    'keep_database' => (int) env('BACKUP_KEEP_DATABASE', 14),
    'keep_files' => (int) env('BACKUP_KEEP_FILES', 4),

    'mysqldump_binary' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    'tar_binary' => env('BACKUP_TAR', 'tar'),
    'timeout_seconds' => (int) env('BACKUP_TIMEOUT', 900),
];
