<?php

namespace Datalogix\DataTable\Export\Writers;

use InvalidArgumentException;
use LogicException;

class ExportWriterFactory
{
    /**
     * @param  string|null  $delimiter  For a CSV only.
     */
    public static function make(string $format, string $destination, ?string $delimiter = null): ExportWriter
    {
        return match (strtolower($format)) {
            'csv' => new CsvExportWriter($destination, $delimiter),
            'xlsx' => new XlsxExportWriter($destination),
            default => throw new InvalidArgumentException("Unsupported export format [{$format}]. Supported formats: csv, xlsx."),
        };
    }

    public static function assertSupported(string $format): void
    {
        match (strtolower($format)) {
            'csv' => CsvExportWriter::assertSupported(),
            'xlsx' => XlsxExportWriter::assertSupported(),
            default => throw new InvalidArgumentException("Unsupported export format [{$format}]. Supported formats: csv, xlsx."),
        };
    }

    /**
     * @return array<int, string>
     */
    public static function supportedFormats(): array
    {
        return array_keys(array_filter([
            'csv' => CsvExportWriter::isSupported(),
            'xlsx' => XlsxExportWriter::isSupported(),
        ]));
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
