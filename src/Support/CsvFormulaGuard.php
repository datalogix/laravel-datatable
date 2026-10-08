<?php

namespace Datalogix\DataTable\Support;

class CsvFormulaGuard
{
    public static function sanitize(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
