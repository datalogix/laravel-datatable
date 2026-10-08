<?php

namespace Datalogix\DataTable\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneDataTableFiles extends Command
{
    protected $signature = 'datatable:prune-files';

    protected $description = 'Delete expired DataTable export/import files that were never downloaded or cleaned up.';

    public function handle(): int
    {
        $this->pruneDirectory(
            (string) config('datatable.export.disk', 'local'),
            'datatable-exports',
            (int) config('datatable.export.job_status.ttl', 3600),
        );

        $this->pruneDirectory(
            (string) config('datatable.import.disk', 'local'),
            'datatable-imports',
            (int) config('datatable.import.job_status.ttl', 3600),
        );

        return self::SUCCESS;
    }

    protected function pruneDirectory(string $disk, string $directory, int $ttl): void
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($directory)) {
            return;
        }

        $cutoff = now()->subSeconds($ttl)->getTimestamp();

        foreach ($storage->files($directory) as $file) {
            if ($storage->lastModified($file) < $cutoff) {
                $storage->delete($file);
            }
        }
    }
}
