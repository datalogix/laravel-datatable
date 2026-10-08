<?php

namespace Datalogix\DataTable\Export;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Support\LocalPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes an export to the export disk, where the download route streams it from: the queued job and an export
 * run in the request alike.
 */
class ExportFile
{
    /**
     * @param  Closure(int): void|null  $onChunkWritten  Told how many rows are written, after each chunk.
     * @return array{disk: string, path: string, filename: string}
     */
    public static function write(
        DataTableBuilder $builder,
        ExportConfiguration $config,
        string $exportId,
        string $format,
        ?DataTableState $state,
        ?array $recordKeys,
        ?array $columns,
        ?string $delimiter,
        ?Closure $onChunkWritten = null,
    ): array {
        $disk = config('datatable.export.disk', 'local');
        $storage = Storage::disk($disk);
        $isLocalDisk = LocalPath::isLocalDisk($disk);
        $path = 'datatable-exports/'.$exportId.'.'.$format;
        $localPath = $isLocalDisk ? $storage->path($path) : tempnam(sys_get_temp_dir(), 'datatable-export-');

        if (! $isLocalDisk) {
            LocalPath::registerTemporaryFileCleanup($localPath);
        }

        try {
            app(DataTableExporter::class)->run(
                builder: $builder,
                config: $config,
                writer: ExportWriterFactory::make($format, $localPath, $delimiter),
                state: $state,
                recordKeys: $recordKeys,
                columns: $columns,
                onChunkWritten: $onChunkWritten,
            );

            LocalPath::persist($storage, $disk, $path, $localPath);
        } catch (Throwable $exception) {
            // Cancelled or failed: the half-written file is left to remove.
            if ($isLocalDisk) {
                LocalPath::releaseTemporaryFile($localPath);
            }

            throw $exception;
        } finally {
            if (! $isLocalDisk) {
                LocalPath::releaseTemporaryFile($localPath);
            }
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'filename' => Str::slug($builder->name ?: $builder->key).'-'.now()->format('Y-m-d-His').'.'.$format,
        ];
    }
}
