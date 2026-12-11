<?php

namespace Datalogix\DataTable\Support;

/**
 * A CSV cell starting with =, +, -, @, a tab or a carriage return is run as a formula by spreadsheet apps:
 * an apostrophe in front keeps it text. Numeric text ("+5511999999999", "-12.50") is no formula and is left
 * alone: the apostrophe would stay in the value when the file is imported back. "-1+2" isn't numeric, so it
 * is still guarded.
 */
class CsvFormulaGuard
{
    public static function sanitize(string $value): string
    {
        if ($value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<int, mixed>
     */
    public static function sanitizeRow(array $cells): array
    {
        return array_map(static fn (mixed $cell): mixed => is_string($cell) ? static::sanitize($cell) : $cell, $cells);
    }
}
