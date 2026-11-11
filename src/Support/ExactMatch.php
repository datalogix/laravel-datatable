<?php

namespace Datalogix\DataTable\Support;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Str;
use Throwable;

class ExactMatch
{
    /**
     * Adds "$column equals $value" to $query, for a value the user typed, read for the column's type: "10" finds
     * 10.00, "1" or "true" finds a true boolean, and a value the column can't hold ("abc" for a number, a date or
     * a uuid) matches nothing, instead of being an error (Postgres, SQL Server) or matching 0 (MySQL). The column is
     * compared as it is, so its index is used. When its type can't be read, Postgres and SQL Server compare it as
     * text, the one comparison that can't fail there.
     */
    public static function apply(Builder $query, string $column, string|int|float|bool $value): void
    {
        $category = ColumnType::category(ColumnType::of($query, $column));

        if ($category === null) {
            static::applyAsText($query, $column, $value);

            return;
        }

        $value = static::valueFor($category, $value);

        if ($value === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where($column, $value);
    }

    /**
     * $value as the column holds it, or null when the column can't hold it.
     */
    protected static function valueFor(string $category, string|int|float|bool $value): string|int|float|bool|null
    {
        $text = is_bool($value) ? (string) (int) $value : trim((string) $value);
        // Only true/false and 1/0, the words a boolean column takes on every database: "yes" or "on" would find
        // rows on Postgres and SQL Server, and none where booleans are tinyint (MySQL, SQLite).
        $boolean = match (strtolower($text)) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };

        return match ($category) {
            'integer' => match (true) {
                filter_var($text, FILTER_VALIDATE_INT) !== false => (int) $text,
                // A whole number written as one ("10.0"), and true/false where booleans are tinyint (MySQL, SQLite).
                is_numeric($text) && abs((float) $text) < PHP_INT_MAX && (float) $text === floor((float) $text) => (int) $text,
                in_array(strtolower($text), ['true', 'false'], true) => (int) $boolean,
                default => null,
            },
            'decimal' => is_numeric($decimal = CsvDialect::normalizeDecimal($text)) ? $decimal : null,
            'boolean' => $boolean,
            'uuid' => Str::isUuid($text) ? strtolower($text) : null,
            'date' => static::isDateOrTime($text) && Str::contains($text, '-') ? static::dateAsStored($text) : null,
            'time' => static::isDateOrTime($text) && ! Str::contains($text, '-') ? $text : null,
            default => is_bool($value) ? $value : (string) $value,
        };
    }

    /**
     * A date, a date-time or a time written the way every database reads it (a date column takes the first two, a
     * time column the last: Postgres refuses the others) ("2026-01-02", "2026-01-02 10:00:00",
     * "10:00"), and a real one: not "now", nor a 31st of February.
     */
    protected static function isDateOrTime(string $value): bool
    {
        if (! preg_match('/^(\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?|\d{2}:\d{2}(:\d{2})?)$/', $value)) {
            return false;
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            return false;
        }

        return ! Str::contains($value, '-') || $date->format('Y-m-d') === substr($value, 0, 10);
    }

    /**
     * "2026-01-02T10:00" as "2026-01-02 10:00:00", the way Eloquent writes a date-time: SQLite compares dates as
     * text, so only that form finds it there.
     */
    protected static function dateAsStored(string $value): string
    {
        $value = str_replace('T', ' ', $value);

        return strlen($value) === 16 ? $value.':00' : $value;
    }

    protected static function applyAsText(Builder $query, string $column, string|int|float|bool $value): void
    {
        $grammar = $query->getQuery()->getGrammar();

        match (true) {
            is_bool($value) => $query->where($column, $value),
            $grammar instanceof PostgresGrammar => $query->whereRaw($grammar->wrap($column).'::text = ?', [(string) $value]),
            $grammar instanceof SqlServerGrammar => $query->whereRaw('cast('.$grammar->wrap($column).' as nvarchar(max)) = ?', [(string) $value]),
            default => $query->where($column, $value),
        };
    }
}
