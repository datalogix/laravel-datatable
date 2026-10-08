<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

class ExactMatch
{
    /**
     * Adds "$column equals $value" to $query, for a value the user typed. Postgres and SQL Server refuse to compare a
     * number, a date or a uuid with text they can't read as one ("abc" against an integer is an error, not a miss),
     * so there the column is read as text. On Postgres a number also matches a numeric column by value ("10" finds
     * 10.00) and yes/no words a boolean one ("1" finds true), as they would anywhere else.
     */
    public static function apply(Builder $query, string $column, string|int|float|bool $value): void
    {
        $grammar = $query->getQuery()->getGrammar();

        if (is_bool($value) || ! ($grammar instanceof PostgresGrammar || $grammar instanceof SqlServerGrammar)) {
            $query->where($column, $value);

            return;
        }

        $wrapped = $grammar->wrap($column);

        if ($grammar instanceof SqlServerGrammar) {
            $query->whereRaw("cast({$wrapped} as nvarchar(max)) = ?", [(string) $value]);

            return;
        }

        $sql = ["{$wrapped}::text = ?"];
        $bindings = [(string) $value];

        // Guarded by the column's type, so a code like "007" in a text column is still only matched as written.
        if (is_numeric($value)) {
            $sql[] = "case when pg_typeof({$wrapped}) in ('smallint'::regtype, 'integer'::regtype, 'bigint'::regtype, 'numeric'::regtype, 'real'::regtype, 'double precision'::regtype) then {$wrapped}::text::numeric = ?::numeric else false end";
            $bindings[] = (string) $value;
        }

        if (($boolean = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)) !== null) {
            $sql[] = "case when pg_typeof({$wrapped}) = 'boolean'::regtype then {$wrapped}::text = ? else false end";
            $bindings[] = $boolean ? 'true' : 'false';
        }

        $query->whereRaw(count($sql) === 1 ? $sql[0] : '('.implode(' or ', $sql).')', $bindings);
    }
}
