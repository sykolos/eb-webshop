<?php

// CLI-only: copy public uploads that are still only in storage/app/public into
// PUBLIC_PATH/media, so the web server can serve them as static files.
// Existing target files are never overwritten and the source is never deleted.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$source = $argv[1] ?? '';
$target = $argv[2] ?? '';
$fail = function (string $message): void {
    fwrite(STDERR, "ERROR: $message\n");
    exit(1);
};

if ($target === '' || is_link($target)) {
    $fail('Media target must be a real directory path.');
}
if (!is_dir($target) && !mkdir($target, 0755, true)) {
    $fail('Cannot create the media target directory.');
}
chmod($target, 0755);

if ($source === '' || !is_dir($source)) {
    echo "No legacy public storage to migrate.\n";
    exit(0);
}

$sourceRoot = realpath($source);
$targetRoot = realpath($target);
if ($sourceRoot === false || $targetRoot === false || $sourceRoot === $targetRoot) {
    $fail('Media source and target must be different existing directories.');
}

$copied = 0;
$items = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($items as $item) {
    $relative = substr($item->getPathname(), strlen($sourceRoot) + 1);
    if ($item->isLink() || basename($relative) === '.gitignore') {
        continue;
    }
    $destination = $targetRoot.DIRECTORY_SEPARATOR.$relative;
    if ($item->isDir()) {
        if (!is_dir($destination) && !mkdir($destination, 0755, true)) {
            $fail("Cannot create media directory: $relative");
        }
        chmod($destination, 0755);
        continue;
    }
    if (file_exists($destination)) {
        continue;
    }
    if (!copy($item->getPathname(), $destination)) {
        $fail("Cannot copy media file: $relative");
    }
    chmod($destination, 0644);
    $copied++;
}

echo "Public media synchronised; newly copied files: $copied.\n";
