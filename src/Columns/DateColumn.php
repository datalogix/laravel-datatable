<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithTextColor;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\Filter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Stringable;
use Throwable;

class DateColumn extends Column
{
    use InteractsWithTextColor;

    protected ?string $format = null;

    protected ?string $timezone = null;

    protected bool $since = false;

    /**
     * Whether the value is a date without a time: set by date()/dateTime(), or else worked out per row.
     */
    protected ?bool $dateOnly = null;

    /**
     * The row being rendered, so the model's casts can say whether the value is a date or a date-time.
     */
    protected mixed $currentRow = null;

    /**
     * Whether the value being rendered is what formatUsing() made of the row's: text it gives is shown as it is.
     */
    protected bool $formatted = false;

    /**
     * Without format(), the `date.format`/`date.datetime_format` config, or else the app locale's own
     * short format: 02/01/2026 in pt_BR, 01/02/2026 in en.
     */
    public function format(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    /**
     * A date without a time: shown with the date format, never moved to another timezone (that could change
     * its day). Without date()/dateTime(), the model's cast decides ("date" or "datetime"), or else the value
     * itself ("2026-01-01" is a date, "2026-01-01 00:00:00" a date-time).
     */
    public function date(): static
    {
        return $this->setDateOnly(true);
    }

    /**
     * A date with a time, even at midnight: moved to the display timezone and shown with its time.
     */
    public function dateTime(): static
    {
        return $this->setDateOnly(false);
    }

    protected function setDateOnly(bool $dateOnly): static
    {
        $this->dateOnly = $dateOnly;

        if ($this->filter instanceof DateRangeFilter) {
            $dateOnly ? $this->filter->date() : $this->filter->dateTime();
        }

        return $this;
    }

    /**
     * Shows date-times in this timezone (the user's own, say) instead of the one they are stored in; the
     * `date.timezone` config sets it for every DateColumn. A date (see date()) is left alone: shifting it
     * would move it to another day.
     */
    public function timezone(?string $timezone): static
    {
        $this->timezone = $timezone;

        if ($this->filter instanceof DateRangeFilter) {
            $this->filter->timezone($timezone);
        }

        return $this;
    }

    /**
     * Relative time ("5 minutes ago", "in 2 days") through tallkit's tk:time, the exact date in its tooltip.
     * Exports keep the date itself.
     */
    public function since(bool $since = true): static
    {
        $this->since = $since;

        return $this;
    }

    public function isSince(): bool
    {
        return $this->since;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone ?? config('datatable.date.timezone');
    }

    /**
     * Days as the column shows them: in its timezone, and a date() matched as it is stored.
     */
    protected function defaultFilter(string $name): ?Filter
    {
        $filter = DateRangeFilter::make(name: $name)->timezone($this->timezone);

        return match ($this->dateOnly) {
            true => $filter->date(),
            false => $filter->dateTime(),
            null => $filter,
        };
    }

    /**
     * Only the earliest and the latest date (and the count) make sense under a date column.
     */
    protected function allowedSummaries(): array
    {
        return ['min', 'max', 'count'];
    }

    public function formatSummary(string $function, mixed $value, mixed $row = null): string
    {
        $this->currentRow = $row;

        try {
            return parent::formatSummary($function, $value, $row);
        } finally {
            $this->currentRow = null;
        }
    }

    public function build(mixed $row, array $data = []): string
    {
        $this->currentRow = $row;
        $this->formatted = $this->formatter instanceof \Closure;

        try {
            return parent::build($row, $data);
        } finally {
            $this->currentRow = null;
            $this->formatted = false;
        }
    }

    protected function render(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        // Text from formatUsing() ("02/01/2026", "2 days ago") is shown as it is, like a NumberColumn does:
        // parsed again, it could swap day and month, or become a date. Only a date it gives is formatted here.
        if ($this->formatted && ! $value instanceof DateTimeInterface) {
            return is_scalar($value) || $value instanceof Stringable ? e((string) $value) : '';
        }

        if (static::isZeroDate($value)) {
            return '';
        }

        if (($date = $this->localDate($value, $this->currentRow)) === null) {
            return is_scalar($value) ? e($value) : '';
        }

        [$date, $dateOnly] = $date;

        if ($this->since) {
            return view('datatable::columns.since', [
                'date' => $date->locale(app()->getLocale()),
                'format' => $dateOnly ? 'LL' : 'LLL',
            ])->render();
        }

        $format = $this->format ?? config($dateOnly ? 'datatable.date.format' : 'datatable.date.datetime_format');

        $date = $date->locale(app()->getLocale());

        // translatedFormat(): "d M Y" names the month in the app's language, as the default format does.
        return e($format !== null ? $date->translatedFormat($format) : $date->isoFormat($dateOnly ? 'L' : 'L LTS'));
    }

    /**
     * The same date and timezone as on screen, in a format a spreadsheet reads: Y-m-d, or Y-m-d H:i:s.
     */
    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = $this->value($row);

        if (! $this->exporter instanceof \Closure && static::isZeroDate($value)) {
            return null;
        }

        if ($this->exporter instanceof \Closure || blank($value) || ($date = $this->localDate($value, $row)) === null) {
            return parent::exportValue($row);
        }

        [$date, $dateOnly] = $date;

        return $date->format($dateOnly ? 'Y-m-d' : 'Y-m-d H:i:s');
    }

    /**
     * A value of this column's export read back by an import: a date-time goes from the display timezone back to
     * the app's, the one it is stored in, so a file exported and imported again doesn't move it. A date, or
     * anything that isn't a date-time, is left as it is.
     */
    public function importValue(mixed $value): mixed
    {
        $timezone = $this->getTimezone();

        if ($timezone === null || $this->dateOnly === true || ! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', trim($value))) {
            return $value;
        }

        try {
            return Carbon::parse(trim($value), $timezone)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return $value;
        }
    }

    /**
     * Whether $value, read from $row, is a date without a time.
     */
    protected function isDateOnly(mixed $value, mixed $row): bool
    {
        if ($this->dateOnly !== null) {
            return $this->dateOnly;
        }

        // The cast of the column on its own model: "author.born_on" is the author's cast.
        $model = $row;
        $attribute = $this->getName();

        while ($model instanceof Model && str_contains($attribute, '.')) {
            [$relation, $attribute] = explode('.', $attribute, 2);
            $model = $model->getRelationValue($relation);
        }

        if ($model instanceof Model && ($cast = $model->getCasts()[$attribute] ?? null) !== null) {
            $cast = strtolower(Str::before((string) $cast, ':'));

            if (in_array($cast, ['date', 'immutable_date'], true)) {
                return true;
            }

            if (in_array($cast, ['datetime', 'immutable_datetime', 'timestamp', 'custom_datetime'], true)) {
                return false;
            }
        }

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }

    /**
     * @return array{0: Carbon, 1: bool}|null The date, moved to the display timezone unless it is date-only, and whether it is.
     */
    protected function localDate(mixed $value, mixed $row = null): ?array
    {
        if (static::isZeroDate($value)) {
            return null;
        }

        try {
            $date = match (true) {
                $value instanceof DateTimeInterface => Carbon::instance($value),
                // A Unix timestamp, whether the driver hands it over as a number or as digits.
                is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', trim($value))) => Carbon::createFromTimestamp((int) $value, config('app.timezone')),
                default => Carbon::parse($value),
            };
        } catch (Throwable) {
            return null;
        }

        $dateOnly = $this->isDateOnly($value, $row);

        if (! $dateOnly && ($timezone = $this->getTimezone()) !== null) {
            $date = $date->copy()->setTimezone($timezone);
        }

        return [$date, $dateOnly];
    }

    /**
     * MySQL's zero date, which is no date at all.
     */
    protected static function isZeroDate(mixed $value): bool
    {
        return is_string($value) && str_starts_with(trim($value), '0000-00-00');
    }
}
