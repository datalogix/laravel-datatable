<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Support\OptionalDependency;
use NumberFormatter;

class NumberColumn extends Column
{
    protected function defaultFilter(string $name): ?Filter
    {
        return NumberRangeFilter::make(name: $name);
    }

    protected ?int $decimals = null;

    protected ?string $currency = null;

    protected string $prefix = '';

    protected string $suffix = '';

    public function decimals(int $decimals): static
    {
        $this->decimals = $decimals;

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

    protected function render(mixed $value): string
    {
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
     * cut to decimals() when set.
     */
    protected function formatDigits(string $value): string
    {
        preg_match('/^([+-]?)(\d+)(?:\.(\d*))?$/', $value, $matches);

        [$decimalSeparator, $thousandsSeparator] = $this->separators();
        $fraction = $this->decimals === null
            ? rtrim($matches[3] ?? '', '0')
            : substr(str_pad($matches[3] ?? '', $this->decimals, '0'), 0, $this->decimals);
        $number = ($matches[1] === '-' ? '-' : '')
            .strrev(implode($thousandsSeparator, str_split(strrev(ltrim($matches[2], '0') ?: '0'), 3)))
            .($fraction !== '' ? $decimalSeparator.$fraction : '');

        return $this->currency !== null ? "{$this->currency} {$number}" : $number;
    }

    /**
     * @return array{0: string, 1: string} The decimal and the thousands separator.
     */
    protected function separators(): array
    {
        $decimalSeparator = config('datatable.number.decimal_separator');
        $thousandsSeparator = config('datatable.number.thousands_separator');

        if (OptionalDependency::isAvailable(NumberFormatter::class)) {
            $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
            $decimalSeparator ??= $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
            $thousandsSeparator ??= $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL);
        }

        return [(string) ($decimalSeparator ?? '.'), (string) ($thousandsSeparator ?? ',')];
    }

    /**
     * In the app's locale, like a DateColumn: "1.234,5" in pt_BR, "1,234.5" in en. The `number.*_separator`
     * config, when set, wins over the locale's separators, with intl or without it.
     */
    protected function formatNumber(float $value): string
    {
        // A tiny negative number rounds to zero, which would show as "-0" or "-0,00".
        if (round($value, $this->decimals ?? ($this->currency !== null ? 2 : 3)) == 0) {
            $value = 0.0;
        }

        $decimalSeparator = config('datatable.number.decimal_separator');
        $thousandsSeparator = config('datatable.number.thousands_separator');

        if (OptionalDependency::isAvailable(NumberFormatter::class)) {
            $formatter = new NumberFormatter(app()->getLocale(), $this->currency !== null ? NumberFormatter::CURRENCY : NumberFormatter::DECIMAL);

            if ($this->decimals !== null) {
                $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $this->decimals);
            }

            if ($decimalSeparator !== null) {
                $formatter->setSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL, (string) $decimalSeparator);
                $formatter->setSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL, (string) $decimalSeparator);
            }

            if ($thousandsSeparator !== null) {
                $formatter->setSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL, (string) $thousandsSeparator);
                $formatter->setSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL, (string) $thousandsSeparator);
            }

            return (string) ($this->currency !== null ? $formatter->formatCurrency($value, $this->currency) : $formatter->format($value));
        }

        // Without intl: number_format(), keeping up to 3 decimals like intl does when none are set.
        $number = number_format(
            $value,
            $this->decimals ?? ($this->currency !== null ? 2 : self::fractionDigits($value)),
            (string) ($decimalSeparator ?? '.'),
            (string) ($thousandsSeparator ?? ','),
        );

        return $this->currency !== null ? "{$this->currency} {$number}" : $number;
    }

    /**
     * A number, so a spreadsheet can add it up: databases hand DECIMAL columns over as strings ("-12.50").
     * Only when nothing is lost: a value with more digits than a float holds stays the exact string.
     */
    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = parent::exportValue($row);

        return is_string($value) && $this->exporter === null ? self::exactNumber($value) : $value;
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

    protected static function fractionDigits(float $value): int
    {
        $fraction = explode('.', number_format(abs($value), 3, '.', ''))[1];

        return strlen(rtrim($fraction, '0'));
    }
}
