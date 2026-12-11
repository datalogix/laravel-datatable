<?php

namespace Datalogix\DataTable\Support;

use Closure;
use Datalogix\DataTable\Exceptions\UnreadableFileException;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DiskDownload
{
    protected const CONTENT_TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * Streams a file the jobs left on a disk and deletes it once sent. Read through the disk rather than
     * a local path, since the export/import disk may be remote (S3...), where path() is only the object key.
     *
     * $claim takes the file for this request once it could be opened, returning what it took (null: someone else
     * took it, and the stream is closed again); a download the user doesn't get to the end of keeps the file and
     * hands that to $unclaim, so that it can be asked for again. That is a stream that fails midway, or a connection PHP sees dropped:
     * behind output buffering (PHP's, a proxy's) it may only see that once the file was handed over whole.
     *
     * @template TClaim
     *
     * @param  (Closure(): (TClaim|null))|null  $claim
     * @param  (Closure(TClaim): void)|null  $unclaim
     */
    public static function once(string $disk, string $path, string $filename, ?Closure $claim = null, ?Closure $unclaim = null): StreamedResponse
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            throw new LogicException("The file [{$path}] is no longer available on the [{$disk}] disk.");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // Opened before the response starts: a stream that can't be opened is an error the user can be told
        // about, instead of a download that breaks after its headers went out.
        $stream = $storage->readStream($path);

        if (! is_resource($stream)) {
            throw UnreadableFileException::onDisk($path, $disk);
        }

        $claimed = $claim instanceof Closure ? $claim() : true;

        if ($claimed === null) {
            fclose($stream);

            throw new LogicException("The file [{$path}] on the [{$disk}] disk was handed out already.");
        }

        return response()->streamDownload(
            function () use ($storage, $path, $stream, $unclaim, $claimed): void {
                // Run to the end even when the user goes away, to tell a download they got from one they didn't.
                $ignoredAbort = ignore_user_abort(true);

                try {
                    fpassthru($stream);
                } catch (Throwable $exception) {
                    if ($unclaim instanceof Closure) {
                        $unclaim($claimed);
                    }

                    throw $exception;
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                    ignore_user_abort((bool) $ignoredAbort);
                }

                if (connection_aborted()) {
                    if ($unclaim instanceof Closure) {
                        $unclaim($claimed);
                    }

                    return;
                }

                $storage->delete($path);
            },
            $filename,
            ['Content-Type' => static::CONTENT_TYPES[$extension] ?? 'application/octet-stream'],
        );
    }
}
