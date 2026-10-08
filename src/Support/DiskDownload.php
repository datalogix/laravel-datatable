<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiskDownload
{
    protected const CONTENT_TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * Streams a file the jobs left on a disk and deletes it once sent. Read through the disk rather than
     * a local path, since the export/import disk may be remote (S3...), where path() is only the object key.
     */
    public static function once(string $disk, string $path, string $filename): StreamedResponse
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            throw new LogicException("The file [{$path}] is no longer available on the [{$disk}] disk.");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return response()->streamDownload(
            function () use ($storage, $path): void {
                $stream = $storage->readStream($path);

                fpassthru($stream);
                fclose($stream);

                $storage->delete($path);
            },
            $filename,
            ['Content-Type' => self::CONTENT_TYPES[$extension] ?? 'application/octet-stream'],
        );
    }
}
