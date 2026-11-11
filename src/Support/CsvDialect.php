<?php

namespace Datalogix\DataTable\Support;

use NumberFormatter;

/**
 * What it takes for a CSV file to open right in Excel, and for one saved by Excel to be read right. Excel
 * separates fields with the "list separator" of the system's locale, which is ";" wherever the decimal
 * separator is a comma (pt_BR, de, fr...), and "CSV" saved by an older Excel on Windows is Windows-1252.
 */
class CsvDialect
{
    public const BOM = "\xEF\xBB\xBF";

    protected const DELIMITERS = [',', ';', "\t", '|'];

    /**
     * The separators every export modal offers, Excel splitting a file on the one its system's locale uses;
     * exportDelimiters() adds the configured one.
     */
    public const EXPORT_DELIMITERS = [',', ';'];

    /**
     * The separators a user may pick in the export modal: a comma, a semicolon, and the configured
     * `export.csv.delimiter` when it is another one (a tab, a pipe...).
     *
     * @return array<int, string>
     */
    public static function exportDelimiters(): array
    {
        $configured = config('datatable.export.csv.delimiter');

        return is_string($configured) && $configured !== '' && ! in_array($configured, static::EXPORT_DELIMITERS, true)
            ? [...static::EXPORT_DELIMITERS, $configured]
            : static::EXPORT_DELIMITERS;
    }

    /**
     * $delimiter if it is one a user may pick, the default otherwise.
     */
    public static function exportDelimiter(?string $delimiter = null): string
    {
        if ($delimiter !== null && in_array($delimiter, static::exportDelimiters(), true)) {
            return $delimiter;
        }

        $delimiter = config('datatable.export.csv.delimiter');

        if (is_string($delimiter) && $delimiter !== '') {
            return $delimiter;
        }

        return static::localeUsesDecimalComma(app()->getLocale()) ? ';' : ',';
    }

    /**
     * Without a BOM, Excel reads a UTF-8 file as the system's legacy encoding: "Título" shows as "TÃ­tulo".
     */
    public static function exportBom(): bool
    {
        return (bool) config('datatable.export.csv.bom', true);
    }

    /**
     * The candidate found most often outside quotes in the header line, "," when there is none.
     */
    public static function detectDelimiter(string $headerLine): string
    {
        $unquoted = preg_replace('/"(?:[^"]|"")*"/', '', $headerLine) ?? $headerLine;
        $best = ',';
        $bestCount = 0;

        foreach (static::DELIMITERS as $delimiter) {
            if (($count = substr_count($unquoted, $delimiter)) > $bestCount) {
                [$best, $bestCount] = [$delimiter, $count];
            }
        }

        return $best;
    }

    /**
     * The decimal separator a CSV export writes with $delimiter: a comma where the fields are split by ";", as
     * Excel does wherever the decimal separator is one.
     */
    public static function decimalSeparator(string $delimiter): string
    {
        return $delimiter === ';' ? ',' : '.';
    }

    /**
     * "1234,5" as "1234.5", for a number read from a file, and "1.234,5" (Excel's thousands points) as "1234.5"
     * too: a point before a decimal comma can be nothing else. "1,500" is only taken for 1.5 where the app's
     * locale writes decimals with a comma: elsewhere it may be a thousands separator, and is left for validation.
     */
    public static function normalizeDecimal(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (preg_match('/^\s*[+-]?\d{1,3}(\.\d{3})+,\d+\s*$/', $value)) {
            return str_replace(['.', ','], ['', '.'], trim($value));
        }

        if (! preg_match('/^\s*[+-]?\d+,(\d+)\s*$/', $value, $matches)) {
            return $value;
        }

        if (strlen($matches[1]) === 3 && ! static::localeUsesDecimalComma(app()->getLocale())) {
            return $value;
        }

        return str_replace(',', '.', trim($value));
    }

    protected static function localeUsesDecimalComma(string $locale): bool
    {
        if (! OptionalDependency::isAvailable(NumberFormatter::class)) {
            return false;
        }

        return (new NumberFormatter($locale, NumberFormatter::DECIMAL))->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL) === ',';
    }
}
