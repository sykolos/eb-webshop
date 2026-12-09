<?php

namespace App\Support;

final class BackupRetention
{
    /**
     * Keep the newest $keep finished files with the given prefix. File names
     * start with a UTC timestamp, so name order equals age order.
     */
    public static function prune(string $directory, string $prefix, int $keep): int
    {
        $files = glob(rtrim($directory, '/').'/'.$prefix.'*') ?: [];
        $files = array_values(array_filter($files, fn (string $file) => is_file($file) && !str_ends_with($file, '.partial')));
        sort($files);

        $removed = 0;
        foreach (array_slice($files, 0, max(0, count($files) - $keep)) as $file) {
            if (@unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }
}
