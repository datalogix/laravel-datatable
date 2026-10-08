<?php

namespace Datalogix\DataTable\Http;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\DiskDownload;
use Illuminate\Support\Facades\URL;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hands out a finished export, or an import's error report, through a plain request: the page goes to a
 * short-lived signed URL of this route. A file returned from a Livewire action would instead be read whole
 * into memory and sent base64 encoded inside the component's response.
 */
class DataTableDownloadController
{
    /**
     * The signed URL of an export ("export") or of an import's error report ("import"), valid for `download.ttl`.
     * Relative, so that a scheme or host forced for generated URLs (URL::forceScheme('https') behind a proxy)
     * can't make it differ from the URL the request arrives at. The app's base path (an app served from /app)
     * goes in front: a relative route leaves it out, and the signature is checked without it.
     */
    public static function url(string $type, string $id): string
    {
        $path = URL::temporarySignedRoute('datatable.download', now()->addSeconds((int) config('datatable.download.ttl', 300)), ['type' => $type, 'id' => $id], absolute: false);

        return request()->getBaseUrl().$path;
    }

    public function __invoke(string $type, string $id): StreamedResponse
    {
        $status = DataTableStatusStore::get($type, $id);
        [$disk, $path] = $type === 'export'
            ? [$status['disk'] ?? config('datatable.export.disk', 'local'), $status['path'] ?? null]
            : [$status['errorReportDisk'] ?? config('datatable.import.disk', 'local'), $status['errorReportPath'] ?? null];

        // Only for whoever started the job, and only while there is a file to send: the file is opened before the
        // status is taken, so a failed attempt leaves it for another try, and so does a download cut short.
        abort_unless(DataTableStatusStore::isOwnedByCurrentOwner($type, $id), 403);
        abort_if($path === null, 404);

        $claimed = null;

        try {
            $response = DiskDownload::once(
                $disk,
                $path,
                $type === 'export' ? ($status['filename'] ?? basename($path)) : 'import-errors.csv',
                claim: function () use ($type, $id, &$claimed): bool {
                    $claimed = $type === 'export' ? DataTableStatusStore::claim('export', $id) : DataTableStatusStore::claimErrorReport($id);

                    return $claimed !== null;
                },
                unclaim: function () use ($type, $id, &$claimed): void {
                    DataTableStatusStore::unclaim($type, $id, $claimed);
                },
            );
        } catch (LogicException) {
            abort(404);
        }

        return $response;
    }
}
