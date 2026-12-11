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
        $count = $this->pruneDirectory('export', ExportFile::disk(), ExportFile::DIRECTORY)
            + $this->pruneDirectory('import', ImportFile::disk(), ImportFile::DIRECTORY);

        $this->components->info("Deleted {$count} expired DataTable file(s).");

        return self::SUCCESS;
    }

    /**
     * Every file is named after its job ("<id>.csv", "<id>-errors.csv"): one whose job still has a status (an
     * upload waiting in a busy queue, an export being written, a report the modal still offers) is kept however
     * old it is.
     */
    protected function pruneDirectory(string $type, string $disk, string $directory): int
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($directory)) {
            return 0;
        }

        $cutoff = now()->subSeconds(DataTableStatusStore::ttl($type))->getTimestamp();
        $count = 0;

        foreach ($storage->files($directory) as $file) {
            // A file can go while the directory is walked (downloaded, removed by its job): on to the next one.
            try {
                if ($storage->lastModified($file) >= $cutoff) {
                    continue;
                }

                $id = Str::before(pathinfo($file, PATHINFO_FILENAME), ImportFile::ERROR_REPORT_SUFFIX);

                // Kept while its job's status lives: still being written, waiting in the queue, or offered for download.
                if (DataTableStatusStore::get($type, $id) !== null) {
                    continue;
                }

                if ($storage->delete($file)) {
                    $count++;
                }
            } catch (UnableToRetrieveMetadata|UnableToDeleteFile $exception) {
                if ($storage->exists($file)) {
                    report($exception);
                }
            }
        }

        return $count;
    }
}
