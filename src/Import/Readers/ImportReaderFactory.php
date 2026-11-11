<?php

namespace Datalogix\DataTable\Import\Readers;

use InvalidArgumentException;
use LogicException;

class ImportReaderFactory
{
    protected const READERS = [
        'csv' => CsvImportReader::class,
        'xlsx' => XlsxImportReader::class,
    ];

    public static function make(string $format, string $path): ImportReader
    {
        return new (static::readerClass($format))($path);
    }

    public static function assertSupported(string $format): void
    {
        static::readerClass($format)::assertSupported();
    }

    protected static function readerClass(string $format): string
    {
        return static::READERS[strtolower($format)]
            ?? throw new InvalidArgumentException("Unsupported import format [{$format}]. Supported formats: ".implode(', ', array_keys(static::READERS)).'.');
    }

    /**
     * Formats actually usable end to end: the row-error report is always written
     * as CSV, so [league/csv] must be available before XLSX import can be offered too.
     *
     * @return array<int, string>
     */
    public static function supportedFormats(): array
    {
        if (! CsvImportReader::isSupported()) {
            return [];
        }

        return array_keys(array_filter(static::READERS, static fn (string $reader): bool => $reader::isSupported()));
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
