<?php

namespace Datalogix\DataTable\Filters;

use Datalogix\DataTable\Support\ColumnType;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Rows from one day to another, both included: on a date-time column, the whole of the last day counts.
 */
class DateRangeFilter extends RangeFilter
{
    protected ?string $timezone = null;

    protected ?bool $dateOnly = null;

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
     * The column holds dates without a time, matched as they are stored. Without date()/dateTime(), the model's
     * cast says, or else the column's type in the database.
     */
    public function date(): static
    {
        $this->dateOnly = true;

        return $this;
    }

    /**
     * The column holds date-times: each day is the whole day in the filter's timezone.
     */
    public function dateTime(): static
    {
        $this->dateOnly = false;

        return $this;
    }

    /**
     * tallkit's date picker, picking the range on a calendar, with presets (Today, Last 7 days...).
     */
    protected function defaultView(): ?string
    {
        return 'datatable::filters.date-range';
    }

    /**
     * Also the "2026-01-01/2026-01-31" the date picker sends, besides ['from' => ..., 'to' => ...].
     */
    protected function acceptedValue(mixed $value): mixed
    {
        if (is_string($value) && ! $this->query instanceof \Closure) {
            [$from, $to] = array_pad(explode('/', $value, 2), 2, '');
            $value = ['from' => $from, 'to' => $to];
        }

        return parent::acceptedValue($value);
    }

    /**
     * The range as the date picker takes it: "from/to", either end possibly empty.
     *
     * @internal Used by the package's views.
     */
    public function getPickerValue(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value === '' ? null : $value;
        }

        if (! is_array($value) || ($value['from'] ?? $value['to'] ?? null) === null) {
            return null;
        }

        return ($value['from'] ?? '').'/'.($value['to'] ?? '');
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
        $name = $column;

        // "author.birthday" is read on the author's model; "authors.birthday" of a join only has its column's type.
        if (str_contains($column, '.')) {
            if (($path = RelationPath::resolve($model, $column)) instanceof RelationPath) {
                $model = $path->relations[array_key_last($path->relations)]->getRelated();
                [$query, $name] = [$model->newQuery(), $path->column];
            } elseif (Str::beforeLast($column, '.') === $model->getTable()) {
                $name = Str::afterLast($column, '.');
            } else {
                $model = null;
            }
        }

        $cast = $model?->getCasts()[$name] ?? null;

        if ($cast !== null) {
            return in_array(strtolower(Str::before((string) $cast, ':')), ['date', 'immutable_date'], true);
        }

        // Without a cast, the column's own type: a DATE column matched as a date-time would lose the first day.
        return ColumnType::of($query, $name) === 'date';
    }

    public function getInputType(): string
    {
        return 'date';
    }
}
