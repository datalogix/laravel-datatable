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

    public function wildcards(): array
    {
        return match ($this) {
            self::Any => [true, true],
            self::StartsWith => [false, true],
            self::EndsWith => [true, false],
        };
    }

    public static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public static function whereLikeMacroAvailable(): bool
    {
        return Builder::hasGlobalMacro('whereLike');
    }

    /**
     * Adds "$column matches $value" to $query, without regard to case on every database: through the
     * whereLike macro when it's there, else Laravel's own whereLike(), which Postgres runs as ILIKE.
     */
    public function apply(Builder $query, string $column, string $value): void
    {
        if (self::whereLikeMacroAvailable()) {
            $query->whereLike($column, self::escape($value), ...$this->wildcards());

            return;
        }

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
