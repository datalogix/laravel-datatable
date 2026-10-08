<?php

namespace Datalogix\DataTable\Columns;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Throwable;

class DateColumn extends Column
{
    protected ?string $format = null;

    protected ?string $timezone = null;

    public function format(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    /**
     * Shows date-times in this timezone (the user's own, say) instead of the one they are stored in; the
     * `date.timezone` config sets it for every DateColumn. A date without a time (midnight) is left alone:
     * shifting it would move it to another day.
     */
    public function timezone(?string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone ?? config('datatable.date.timezone');
    }

    /**
     * Without format(), the `date.format`/`date.datetime_format` config, or else the app locale's own
     * short format: 02/01/2026 in pt_BR, 01/02/2026 in en.
     */
    protected function render(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        if (($date = $this->localDate($value)) === null) {
            return is_scalar($value) ? e($value) : '';
        }

        [$date, $dateOnly] = $date;
        $format = $this->format ?? config($dateOnly ? 'datatable.date.format' : 'datatable.date.datetime_format');

        return e($format !== null
            ? $date->format($format)
            : $date->locale(app()->getLocale())->isoFormat($dateOnly ? 'L' : 'L LTS'));
    }

    /**
     * The same date and timezone as on screen, in a format a spreadsheet reads: Y-m-d, or Y-m-d H:i:s.
     */
    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = $this->value($row);

        if ($this->exporter !== null || blank($value) || ($date = $this->localDate($value)) === null) {
            return parent::exportValue($row);
        }

        [$date, $dateOnly] = $date;

        return $date->format($dateOnly ? 'Y-m-d' : 'Y-m-d H:i:s');
    }

    /**
     * @return array{0: Carbon, 1: bool}|null The date, moved to the display timezone unless it is date-only, and whether it is.
     */
    protected function localDate(mixed $value): ?array
    {
        try {
            $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }

        $dateOnly = $date->isStartOfDay();

        if (! $dateOnly && ($timezone = $this->getTimezone()) !== null) {
            $date = $date->copy()->setTimezone($timezone);
        }

        return [$date, $dateOnly];
    }
}
