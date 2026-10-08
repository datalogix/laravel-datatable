<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Rows from one day to another, both included: on a date-time column, the whole of the last day counts.
 */
class DateRangeFilter extends RangeFilter
{
    protected ?string $timezone = null;

    protected ?bool $dateOnly = null;

    /**
     * @var array<string, bool>
     */
    protected static array $columnIsDate = [];

    /**
     * The days are the user's, in this timezone (the `date.timezone` config by default, like a DateColumn shows
     * them): a date-time is matched by the day it falls on there. A date (the model's "date" cast, or a DATE column)
     * is matched as it is stored.
     */
    public function timezone(?string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    /**
     * Whether the column holds dates without a time (true) or date-times (false); left unset, the model's cast says,
     * or else the column's type in the database.
     */
    public function dateOnly(?bool $dateOnly = true): static
    {
        $this->dateOnly = $dateOnly;

        return $this;
    }

    protected function configure(): static
    {
        return $this->view('datatable::filters.range');
    }

    protected function isValidBound(string $bound): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $bound);

        return $date !== false && $date->format('Y-m-d') === $bound;
    }

    protected function whereBound(Builder $query, string $column, string $operator, string $bound): void
    {
        $timezone = $this->timezone ?? config('datatable.date.timezone');

        if ($timezone === null || $this->isDateOnly($query, $column)) {
            $query->whereDate($column, $operator, $bound);

            return;
        }

        // Up to the start of the next day, not 23:59:59: a column with fractions of a second has 23:59:59.5 too.
        [$operator, $day] = $operator === '>='
            ? ['>=', Carbon::createFromFormat('!Y-m-d', $bound, $timezone)]
            : ['<', Carbon::createFromFormat('!Y-m-d', $bound, $timezone)->addDay()];

        $query->where($column, $operator, $day->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'));
    }

    protected function isDateOnly(Builder $query, string $column): bool
    {
        if ($this->dateOnly !== null) {
            return $this->dateOnly;
        }

        $model = $query->getModel();
        $cast = $model->getCasts()[Str::afterLast($column, '.')] ?? null;

        if ($cast !== null) {
            return in_array(strtolower(Str::before((string) $cast, ':')), ['date', 'immutable_date'], true);
        }

        // Without a cast, the column's own type: a DATE column matched as a date-time would lose the first day.
        $table = Str::contains($column, '.') ? Str::beforeLast($column, '.') : $model->getTable();
        $key = $model->getConnectionName().'|'.$table.'|'.Str::afterLast($column, '.');

        try {
            return static::$columnIsDate[$key] ??= strtolower($model->getConnection()->getSchemaBuilder()->getColumnType($table, Str::afterLast($column, '.'))) === 'date';
        } catch (Throwable) {
            return static::$columnIsDate[$key] = false;
        }
    }

    public function inputType(): string
    {
        return 'date';
    }
}
