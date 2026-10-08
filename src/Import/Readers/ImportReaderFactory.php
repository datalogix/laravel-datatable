<?php

namespace Datalogix\DataTable\Import\Readers;

use InvalidArgumentException;
use LogicException;

class ImportReaderFactory
{
    public static function make(string $format, string $path): ImportReader
    {
        return match (strtolower($format)) {
            'csv' => new CsvImportReader($path),
            'xlsx' => new XlsxImportReader($path),
            default => throw new InvalidArgumentException("Unsupported import format [{$format}]. Supported formats: csv, xlsx."),
        };
    }

    public static function assertSupported(string $format): void
    {
        match (strtolower($format)) {
            'csv' => CsvImportReader::assertSupported(),
            'xlsx' => XlsxImportReader::assertSupported(),
            default => throw new InvalidArgumentException("Unsupported import format [{$format}]. Supported formats: csv, xlsx."),
        };
    }

    /**
     * Formats actually usable end to end: the row-error report is always written
     * as CSV, so [league/csv] must be available before XLSX import can be offered too.
     *
     * @return array<int, string>
     */
    public static function supportedFormats(): array
    {
        $csv = CsvImportReader::isSupported();

        return array_keys(array_filter([
            'csv' => $csv,
            'xlsx' => $csv && XlsxImportReader::isSupported(),
        ]));
    }

    public static function assertAnySupported(): void
    {
        if (static::supportedFormats() === []) {
            throw new LogicException(
                'Importing DataTable data requires the [league/csv] package (used to read CSV files and to write the row-error report for any import format). Install it with: composer require league/csv'
            );
        }
    }
}
