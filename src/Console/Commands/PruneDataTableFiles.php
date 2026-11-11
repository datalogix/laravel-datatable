<?php

namespace Datalogix\DataTable\Console\Commands;

use Datalogix\DataTable\Export\ExportFile;
use Datalogix\DataTable\Import\ImportFile;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToRetrieveMetadata;

class PruneDataTableFiles extends Command
{
    protected $signature = 'datatable:prune-files';

    protected $description = 'Delete expired DataTable export/import files that were never downloaded or cleaned up.';

    public function handle(): int
    {
        $this->pruneDirectory(
            'export',
            ExportFile::disk(),
            ExportFile::DIRECTORY,
            (int) config('datatable.export.job_status.ttl', 3600),
        );

        $this->pruneDirectory(
            'import',
            (string) config('datatable.import.disk', 'local'),
            ImportFile::DIRECTORY,
            (int) config('datatable.import.job_status.ttl', 3600),
        );

        return self::SUCCESS;
    }

    /**
     * Every file is named after its job ("<id>.csv", "<id>-errors.csv"): one whose job still has a status (an
     * upload waiting in a busy queue, an export being written, a report the modal still offers) is kept however
     * old it is.
     */
    protected function pruneDirectory(string $type, string $disk, string $directory, int $ttl): void
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($directory)) {
            return;
        }

        $cutoff = now()->subSeconds($ttl)->getTimestamp();

        foreach ($storage->files($directory) as $file) {
            // A file can go while the directory is walked (downloaded, removed by its job): on to the next one.
            try {
                if ($storage->lastModified($file) >= $cutoff) {
                    continue;
                }

                $id = Str::before(pathinfo($file, PATHINFO_FILENAME), '-errors');

                // Kept while its job's status lives: still being written, waiting in the queue, or offered for download.
                if (DataTableStatusStore::get($type, $id) !== null) {
                    continue;
                }

                $storage->delete($file);
            } catch (UnableToRetrieveMetadata|UnableToDeleteFile $exception) {
                $storage->exists($file) && report($exception);
            }
        }
    }
}
