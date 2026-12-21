<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithTextColor;
use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use NumberFormatter;
use TALLKit\TALLKit;

use function Illuminate\Support\enum_value;

class NumberColumn extends Column
{
    use InteractsWithTextColor;

    protected ?int $decimals = null;

    protected ?string $currency = null;

    protected string $prefix = '';

    protected string $suffix = '';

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

    protected function defaultFilter(string $name): ?Filter
    {
        return NumberRangeFilter::make(name: $name);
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
