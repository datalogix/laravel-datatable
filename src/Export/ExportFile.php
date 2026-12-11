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
    public const DIRECTORY = 'datatable-exports';

    public static function disk(): string
    {
        return (string) config('datatable.export.disk', 'local');
    }

    public static function path(string $exportId, string $format): string
    {
        return static::DIRECTORY.'/'.$exportId.'.'.$format;
    }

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
        $disk = static::disk();
        $storage = Storage::disk($disk);
        $path = static::path($exportId, $format);
        $localPath = LocalPath::workingPath($storage, $disk, $path);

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
            LocalPath::releaseTemporaryFile($localPath);

            throw $exception;
        }

        if (! LocalPath::isLocalDisk($disk)) {
            LocalPath::releaseTemporaryFile($localPath);
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'filename' => Str::slug($builder->name ?: $builder->key).'-'.now()->format('Y-m-d-His').'.'.$format,
        ];
    }
}
