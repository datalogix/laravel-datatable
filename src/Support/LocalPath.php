<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;

class LocalPath
{
    public static function ensureDirectoryExists(string $path): void
    {
        if (str_contains($path, '://') && ! str_starts_with($path, 'file://')) {
            return;
        }

        File::ensureDirectoryExists(dirname($path));
    }

    public static function isLocalDisk(string $disk): bool
    {
        return (config("filesystems.disks.{$disk}.driver") ?? 'local') === 'local';
    }

    /**
     * Guard against a leaked temporary file if an uncatchable fatal error
     * happens between creating it and the caller's own `finally` cleanup.
     */
    public static function registerTemporaryFileCleanup(string $path): void
    {
        register_shutdown_function(static function () use ($path): void {
            if (file_exists($path)) {
                @unlink($path);
            }
        });
    }

    public static function materialize(Filesystem $storage, string $disk, string $path): string
    {
        if (self::isLocalDisk($disk)) {
            return $storage->path($path);
        }

        $local = tempnam(sys_get_temp_dir(), 'datatable-');
        self::registerTemporaryFileCleanup($local);

        $stream = $storage->readStream($path);

        file_put_contents($local, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        return $local;
    }

    public static function persist(Filesystem $storage, string $disk, string $destinationPath, string $localPath): void
    {
        if (self::isLocalDisk($disk)) {
            return;
        }

        $stream = fopen($localPath, 'r');
        $storage->put($destinationPath, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }
    }
}
