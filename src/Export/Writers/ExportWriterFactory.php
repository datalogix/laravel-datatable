<?php

namespace Datalogix\DataTable\Export\Writers;

use InvalidArgumentException;
use LogicException;

class ExportWriterFactory
{
    /**
     * @var array<string, class-string<CsvExportWriter|XlsxExportWriter>>
     */
    protected const WRITERS = [
        'csv' => CsvExportWriter::class,
        'xlsx' => XlsxExportWriter::class,
    ];

    /**
     * @param  string|null  $delimiter  For a CSV only.
     */
    public static function make(string $format, string $destination, ?string $delimiter = null): ExportWriter
    {
        $writer = static::writerClass($format);

        return $writer === CsvExportWriter::class ? new CsvExportWriter($destination, $delimiter) : new $writer($destination);
    }

    public static function assertSupported(string $format): void
    {
        static::writerClass($format)::assertSupported();
    }

    /**
     * @return array<int, string>
     */
    public static function supportedFormats(): array
    {
        return array_keys(array_filter(static::WRITERS, static fn (string $writer): bool => $writer::isSupported()));
    }

    /**
     * @return class-string<CsvExportWriter|XlsxExportWriter>
     */
    protected static function writerClass(string $format): string
    {
        return static::WRITERS[strtolower($format)]
            ?? throw new InvalidArgumentException("Unsupported export format [{$format}]. Supported formats: ".implode(', ', array_keys(static::WRITERS)).'.');
    }

    public static function assertAnySupported(): void
    {
        if (static::supportedFormats() === []) {
            throw new LogicException(
                'Exporting DataTable data requires at least one of the following packages: [league/csv] (CSV) or [openspout/openspout] (XLSX). Install one with: composer require league/csv (or composer require openspout/openspout).'
            );
        }
    }
}
