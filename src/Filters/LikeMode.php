<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;

enum LikeMode: string
{
    case Any = 'any';
    case StartsWith = 'startsWith';
    case EndsWith = 'endsWith';

    public function pattern(string $value): string
    {
        $value = self::escape($value);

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
     * whereLike macro when it's there, else Laravel's own whereLike() (11.17+), which Postgres runs as ILIKE.
     * A plain LIKE is the last resort, and on Postgres it tells "Ada" from "ada".
     */
    public function apply(Builder $query, string $column, string $value): void
    {
        if (self::whereLikeMacroAvailable()) {
            $query->whereLike($column, self::escape($value), ...$this->wildcards());

            return;
        }

        // escape() marks a literal % or _ with a backslash, which MySQL and Postgres read as the escape by default.
        // SQLite has no default escape: without ESCAPE it looks for the backslash itself, and "100%" finds nothing.
        if ($query->getQuery()->getGrammar() instanceof SQLiteGrammar) {
            $query->whereRaw($query->getQuery()->getGrammar()->wrap($column).' like ? escape ?', [$this->pattern($value), '\\']);

            return;
        }

        if (self::nativeWhereLikeAvailable()) {
            $query->getQuery()->whereLike($column, $this->pattern($value));

            return;
        }

        $query->where($column, 'like', $this->pattern($value));
    }

    public static function nativeWhereLikeAvailable(): bool
    {
        return method_exists(QueryBuilder::class, 'whereLike');
    }
}
