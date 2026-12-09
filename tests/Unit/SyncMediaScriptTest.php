<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class SyncMediaScriptTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = dirname(__DIR__, 2).'/storage/framework/testing/eb-media-test-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/storage/products', 0777, true);
        mkdir($this->directory.'/public/media/products', 0777, true);
        file_put_contents($this->directory.'/storage/products/new.webp', 'from-storage');
        file_put_contents($this->directory.'/storage/products/existing.webp', 'old-storage-copy');
        file_put_contents($this->directory.'/storage/.gitignore', '*');
        file_put_contents($this->directory.'/public/media/products/existing.webp', 'newer-public-copy');
    }

    protected function tearDown(): void
    {
        $root = realpath($this->directory);
        $this->assertStringStartsWith(realpath(dirname(__DIR__, 2).'/storage/framework/testing').DIRECTORY_SEPARATOR.'eb-media-test-', $root);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($root);
    }

    public function test_missing_uploads_are_copied_without_overwriting_or_deleting(): void
    {
        $result = $this->sync($this->directory.'/storage', $this->directory.'/public/media');

        $this->assertSame(0, $result->getExitCode(), $result->getErrorOutput());
        $this->assertStringContainsString('newly copied files: 1', $result->getOutput());
        $this->assertSame('from-storage', file_get_contents($this->directory.'/public/media/products/new.webp'));
        $this->assertSame('newer-public-copy', file_get_contents($this->directory.'/public/media/products/existing.webp'));
        $this->assertFileExists($this->directory.'/storage/products/new.webp');
        $this->assertFileDoesNotExist($this->directory.'/public/media/.gitignore');

        $again = $this->sync($this->directory.'/storage', $this->directory.'/public/media');
        $this->assertStringContainsString('newly copied files: 0', $again->getOutput());
    }

    public function test_missing_source_only_creates_the_target(): void
    {
        $result = $this->sync($this->directory.'/absent', $this->directory.'/public/new-media');

        $this->assertSame(0, $result->getExitCode(), $result->getErrorOutput());
        $this->assertDirectoryExists($this->directory.'/public/new-media');
    }

    private function sync(string $source, string $target): Process
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/scripts/deploy/sync-media.php', $source, $target]);
        $process->run();

        return $process;
    }
}
