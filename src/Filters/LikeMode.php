<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

enum LikeMode: string
{
    case Any = 'any';
    case StartsWith = 'startsWith';
    case EndsWith = 'endsWith';

    /**
     * @param  bool  $brackets  SQL Server also reads [a-z] in a LIKE as a set of characters: escape "[" too.
     */
    public function pattern(string $value, bool $brackets = false): string
    {
        $value = $brackets ? addcslashes($value, '%_\\[') : self::escape($value);

        return match ($this) {
            self::StartsWith => "{$value}%",
            self::EndsWith => "%{$value}",
            self::Any => "%{$value}%",
        };
    }

    public static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /**
     * Adds "$column matches $value" to $query, without regard to case on every database: through Laravel's own
     * whereLike(), which Postgres runs as ILIKE.
     */
    public function apply(Builder $query, string $column, string $value): void
    {
        // escape() marks a literal % or _ with a backslash, which MySQL and Postgres read as the escape by default.
        // SQLite and SQL Server have no default escape: without ESCAPE they look for the backslash itself, and
        // "100%" finds nothing.
        $grammar = $query->getQuery()->getGrammar();

        if ($grammar instanceof SQLiteGrammar || $grammar instanceof SqlServerGrammar) {
            $query->whereRaw($grammar->wrap($column).' like ? escape ?', [$this->pattern($value, brackets: $grammar instanceof SqlServerGrammar), '\\']);

            return;
        }

        $query->getQuery()->whereLike($column, $this->pattern($value));
    }
}
