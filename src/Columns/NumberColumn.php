<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Support\CsvDialect;
use InvalidArgumentException;
use NumberFormatter;
use TALLKit\TALLKit;

use function Illuminate\Support\enum_value;

class NumberColumn extends Column
{
    protected ?int $decimals = null;

    protected ?string $currency = null;

    protected string $prefix = '';

    protected string $suffix = '';

    protected ?int $cents = null;

    /**
     * Numbers line up on the right, so their digits do.
     */
    protected function defaultAlign(): ?string
    {
        return 'right';
    }

    public function decimals(int $decimals): static
    {
        $this->decimals = max(0, $decimals);

        return $this;
    }

    public function currency(string $currency = 'USD'): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * For amounts stored as integers in the currency's minor unit ("amount_cents" = 1050 for 10.50): the cells,
     * summaries, export, import and range filter go by the amount (10.50), the queries and sorting by what is
     * stored. A number of minor units per unit, a power of 10, for a currency whose minor unit isn't a
     * hundredth: cents(1000) for BHD.
     */
    public function cents(bool|int $cents = true): static
    {
        $this->cents = static::resolveCents($cents);

        if ($this->filter instanceof NumberRangeFilter) {
            $this->filter->cents($this->cents ?? false);
        }

        return $this;
    }

    /**
     * cents()'s argument as minor units per unit: true as 100, false as null.
     *
     * @internal Used by NumberColumn and NumberRangeFilter.
     */
    public static function resolveCents(bool|int $cents): ?int
    {
        if (is_int($cents) && ! preg_match('/^10+$/', (string) $cents)) {
            throw new InvalidArgumentException("The cents [{$cents}] must be a power of 10, like 100 or 1000.");
        }

        return match ($cents) {
            true => 100,
            false => null,
            default => $cents,
        };
    }

    /**
     * How many stored units make one of the amount shown (100), null when the column shows what is stored.
     */
    public function getCents(): ?int
    {
        return $this->cents;
    }

    protected function defaultFilter(string $name): ?Filter
    {
        return NumberRangeFilter::make(name: $name)->cents($this->cents ?? false);
    }

    /**
     * The amount, with cents(): the stored minor units divided by them, "10.50" for 1050.
     */
    public function value(mixed $row): mixed
    {
        return $this->fromCents(parent::value($row));
    }

    public function formatSummary(string $function, mixed $value, mixed $row = null): string
    {
        return parent::formatSummary($function, $function === 'count' ? $value : $this->fromCents($value), $row);
    }

    /**
     * A value of this column's export read back by an import: a decimal comma becomes a point and, with cents(),
     * the amount goes back to the minor units it is stored in ("10.5" as "1050").
     *
     * @internal Used by ImportConfiguration.
     */
    public function importValue(mixed $value): mixed
    {
        return static::toMinorUnits(CsvDialect::normalizeDecimal($value), $this->cents);
    }

    /**
     * Stored minor units as the amount. Digits are moved past the decimal point as text, so no float rounds
     * them ("1050" as "10.50"); a float (an average) is divided.
     */
    protected function fromCents(mixed $value): mixed
    {
        if ($this->cents === null || ! is_numeric($value)) {
            return $value;
        }

        if (! is_float($value) && preg_match('/^\s*([+-]?)(\d+)(?:\.(\d*))?\s*$/', (string) $value, $matches)) {
            $digits = strlen((string) $this->cents) - 1;
            $integer = str_pad($matches[2], $digits + 1, '0', STR_PAD_LEFT);

            return $matches[1].substr($integer, 0, -$digits).'.'.substr($integer, -$digits).($matches[3] ?? '');
        }

        return (float) $value / $this->cents;
    }

    /**
     * An amount as the minor units it is stored in ("10.5" as "1050"), as text for digits, so no float rounds
     * them; anything that isn't a number is left as it is.
     *
     * @internal Used by NumberColumn and NumberRangeFilter.
     */
    public static function toMinorUnits(mixed $value, ?int $cents): mixed
    {
        if ($cents === null || ! is_numeric($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*([+-]?)(\d+)(?:\.(\d*))?\s*$/', $value, $matches)) {
            $digits = strlen((string) $cents) - 1;
            $fraction = str_pad($matches[3] ?? '', $digits, '0');
            $integer = ltrim($matches[2].substr($fraction, 0, $digits), '0') ?: '0';
            $rest = rtrim(substr($fraction, $digits), '0');

            return $matches[1].$integer.($rest !== '' ? '.'.$rest : '');
        }

        $scaled = round((float) $value * $cents, 6);

        return floor($scaled) === $scaled && abs($scaled) < PHP_INT_MAX ? (int) $scaled : $scaled;
    }

    protected function render(mixed $value): string
    {
        $value = enum_value($value);

        if (blank($value)) {
            return '';
        }

        // Text from formatUsing() ("R$ 10") or a value that isn't a number ("N/A") is shown as it is, like a
        // DateColumn does with what isn't a date: (float) would turn it into 0.
        if (! is_numeric($value)) {
            return is_scalar($value) ? e($value) : '';
        }

        // A number longer than a float holds (an 18-digit id, a NUMERIC(30, 10)) is shown from its own digits.
        if (is_string($value) && preg_match('/^[+-]?\d+(\.\d*)?$/', trim($value)) && strlen(trim(str_replace(['+', '-', '.'], '', trim($value)), '0')) > 15) {
            return e($this->prefix.$this->formatDigits(trim($value)).$this->suffix);
        }

        return e($this->prefix.$this->formatNumber((float) $value).$this->suffix);
    }

    protected function renderSummary(mixed $value): string
    {
        return $this->render($value);
    }

    /**
     * A number written in digits, separated like formatNumber() would without losing any of them: its decimals
     * rounded half up to decimals() (a currency's own, for a currency) when set.
     */
    protected function formatDigits(string $value): string
    {
        preg_match('/^([+-]?)(\d+)(?:\.(\d*))?$/', $value, $matches);

        [$decimalSeparator, $thousandsSeparator] = app(TALLKit::class)->numberSeparators();
        $formatter = $this->currency !== null ? app(TALLKit::class)->numberFormatter(NumberFormatter::CURRENCY, currency: $this->currency) : null;
        $decimals = $this->decimals ?? match (true) {
            $formatter instanceof NumberFormatter => (int) $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS),
            $this->currency !== null => 2,
            default => null,
        };
        [$integer, $fraction] = static::roundDigits(ltrim($matches[2], '0') ?: '0', $matches[3] ?? '', $decimals);
        $sign = $matches[1] === '-' && trim($integer.$fraction, '0') !== '' ? '-' : '';
        $number = strrev(implode($thousandsSeparator, str_split(strrev($integer), 3)))
            .($fraction !== '' ? $decimalSeparator.$fraction : '');

        if ($this->currency === null) {
            return $sign.$number;
        }

        if (! $formatter instanceof NumberFormatter) {
            return $sign."{$this->currency} {$number}";
        }

        // The currency's symbol where the locale puts it: the digits of a formatted zero replaced by these.
        $sample = (string) $formatter->formatCurrency(0, $this->currency);
        preg_match('/\d(?:.*\d)?/u', $sample, $digits, PREG_OFFSET_CAPTURE);

        return $sign.substr_replace($sample, $number, $digits[0][1], strlen($digits[0][0]));
    }

    /**
     * The digits rounded half up to $decimals, as text: no float could hold them. Null keeps every decimal but
     * the trailing zeros.
     *
     * @return array{0: string, 1: string} The integer digits and the decimal ones.
     */
    protected static function roundDigits(string $integer, string $fraction, ?int $decimals): array
    {
        if ($decimals === null) {
            return [$integer, rtrim($fraction, '0')];
        }

        if (strlen($fraction) <= $decimals) {
            return [$integer, str_pad($fraction, $decimals, '0')];
        }

        $digits = $integer.substr($fraction, 0, $decimals);

        if ($fraction[$decimals] >= '5') {
            $position = strlen($digits) - 1;

            while ($position >= 0 && $digits[$position] === '9') {
                $digits[$position--] = '0';
            }

            $digits = $position < 0 ? '1'.$digits : substr_replace($digits, (string) ((int) $digits[$position] + 1), $position, 1);
        }

        return [substr($digits, 0, strlen($digits) - $decimals), substr($digits, strlen($digits) - $decimals)];
    }

    /**
     * In the app's locale, like a DateColumn: "1.234,5" in pt_BR, "1,234.5" in en. The `tallkit.number.*_separator`
     * config, when set, wins over the locale's separators, with intl or without it.
     */
    protected function formatNumber(float $value): string
    {
        if ($this->decimals === null && $this->currency === null) {
            return app(TALLKit::class)->formatNumber($value, 3);
        }

        // A tiny negative number rounds to zero, which would show as "-0" or "-0,00".
        if (round($value, $this->decimals ?? 2) == 0) {
            $value = 0.0;
        }

        if (($formatter = app(TALLKit::class)->numberFormatter($this->currency !== null ? NumberFormatter::CURRENCY : NumberFormatter::DECIMAL, fractionDigits: $this->decimals)) instanceof NumberFormatter) {
            return (string) ($this->currency !== null ? $formatter->formatCurrency($value, $this->currency) : $formatter->format($value));
        }

        [$decimalSeparator, $thousandsSeparator] = app(TALLKit::class)->numberSeparators();

        // Without intl: number_format(), a currency with 2 decimals unless told otherwise.
        $number = number_format($value, $this->decimals ?? 2, $decimalSeparator, $thousandsSeparator);

        return $this->currency !== null ? "{$this->currency} {$number}" : $number;
    }

    /**
     * A number, so a spreadsheet can add it up: databases hand DECIMAL columns over as strings ("-12.50").
     * Only when nothing is lost: a value with more digits than a float holds stays the exact string.
     */
    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = parent::exportValue($row);

        return is_string($value) && ! $this->exporter instanceof \Closure ? static::exactNumber($value) : $value;
    }

    /**
     * "42" as 42 and "-12.50" as -12.5; "12345678901234567.89", "1e3", "abc", or a code with a leading zero
     * ("007", "01310"), are returned untouched.
     */
    protected static function exactNumber(string $value): string|int|float
    {
        if (! preg_match('/^([+-]?)(0|[1-9]\d*)(?:\.(\d*))?$/', $value, $matches)) {
            return $value;
        }

        $fraction = rtrim($matches[3] ?? '', '0');

        // A spreadsheet holds 15 significant digits: a longer number (an 18-digit id) stays exact as text.
        if (strlen(ltrim($matches[2].$fraction, '0')) > 15) {
            return $value;
        }

        return $fraction === '' ? (int) ($matches[1].$matches[2]) : (float) $value;
    }
}
