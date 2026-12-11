<?php

namespace Datalogix\DataTable\Support;

use Datalogix\DataTable\Exceptions\UnreadableFileException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class LocalPath
{
    /**
     * Temporary files not released yet, removed at shutdown if a fatal error skipped the caller's cleanup.
     *
     * @var array<string, true>
     */
    protected static array $temporaryFiles = [];

    protected static bool $cleanupRegistered = false;

    /**
     * Creates the directory $path (a file) goes in. A stream wrapper's path (s3://) has none to create.
     */
    public static function ensureParentDirectoryExists(string $path): void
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
     * Guard against a leaked temporary file if an uncatchable fatal error happens between creating it and the
     * caller's own cleanup (releaseTemporaryFile()). One shutdown function for the whole process: a queue worker
     * runs many jobs, and one per file would pile up for as long as it lives.
     */
    public static function registerTemporaryFileCleanup(string $path): void
    {
        static::$temporaryFiles[$path] = true;

        if (! static::$cleanupRegistered) {
            static::$cleanupRegistered = true;

            register_shutdown_function(static fn () => static::releaseTemporaryFiles());
        }
    }

    /**
     * Removes every temporary file not released yet (what the shutdown function does).
     */
    public static function releaseTemporaryFiles(): void
    {
        foreach (array_keys(static::$temporaryFiles) as $path) {
            static::releaseTemporaryFile($path);
        }
    }

    public static function releaseTemporaryFile(string $path): void
    {
        unset(static::$temporaryFiles[$path]);

        if (file_exists($path)) {
            @unlink($path);
        }
    }

    /**
     * Where to write a file meant for $path on $disk: the file itself on a local disk, else a temporary file to
     * persist() and release afterwards, removed at shutdown if the caller never gets to.
     */
    public static function workingPath(Filesystem $storage, string $disk, string $path): string
    {
        if (static::isLocalDisk($disk)) {
            return $storage->path($path);
        }

        $local = tempnam(sys_get_temp_dir(), 'datatable-');
        static::registerTemporaryFileCleanup($local);

        return $local;
    }

    /**
     * A disk that doesn't throw (Laravel's default) gives no stream for a file it can't read: an error here, not
     * an empty file to import.
     */
    public static function materialize(Filesystem $storage, string $disk, string $path): string
    {
        if (static::isLocalDisk($disk)) {
            return $storage->path($path);
        }

        $stream = $storage->readStream($path);

        if (! is_resource($stream)) {
            throw UnreadableFileException::onDisk($path, $disk);
        }

        $local = tempnam(sys_get_temp_dir(), 'datatable-');
        static::registerTemporaryFileCleanup($local);

        try {
            file_put_contents($local, $stream);
        } catch (Throwable $exception) {
            static::releaseTemporaryFile($local);

            throw $exception;
        } finally {
            fclose($stream);
        }

        return $local;
    }

    /**
     * Like materialize(), a write the disk refused is an error: not a finished export with no file behind it.
     */
    public static function persist(Filesystem $storage, string $disk, string $destinationPath, string $localPath): void
    {
        if (static::isLocalDisk($disk)) {
            return;
        }

        $stream = @fopen($localPath, 'r');

        try {
            if ($stream === false || $storage->put($destinationPath, $stream) === false) {
                throw new RuntimeException("The file [{$destinationPath}] could not be written to the [{$disk}] disk.");
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
