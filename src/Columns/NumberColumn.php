<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Support\OptionalDependency;
use NumberFormatter;

class NumberColumn extends Column
{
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

        return e($this->prefix.$this->formatNumber((float) $value).$this->suffix);
    }

    /**
     * In the app's locale, like a DateColumn: "1.234,5" in pt_BR, "1,234.5" in en. The `number.*_separator`
     * config, when set, wins over the locale's separators, with intl or without it.
     */
    protected function formatNumber(float $value): string
    {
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

    protected static function fractionDigits(float $value): int
    {
        $fraction = explode('.', number_format(abs($value), 3, '.', ''))[1];

        return strlen(rtrim($fraction, '0'));
    }
}
