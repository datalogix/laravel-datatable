<?php

namespace Datalogix\DataTable\Support;

use NumberFormatter;

/**
 * Numbers in the app's locale: the `number.*_separator` config, when set, wins over the locale's separators,
 * with the intl extension or without it.
 */
class NumberFormat
{
    /**
     * A NumberFormatter for the app's locale with the configured separators, or null without the intl extension.
     */
    public static function formatter(int $style = NumberFormatter::DECIMAL): ?NumberFormatter
    {
        if (! OptionalDependency::isAvailable(NumberFormatter::class)) {
            return null;
        }

        $formatter = new NumberFormatter(app()->getLocale(), $style);
        // Half up, like round() and number_format() without intl: 2.5 is 3, not ICU's half-even 2.
        $formatter->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP);

        if (($decimalSeparator = config('datatable.number.decimal_separator')) !== null) {
            $formatter->setSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL, (string) $decimalSeparator);
            $formatter->setSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL, (string) $decimalSeparator);
        }

        if (($thousandsSeparator = config('datatable.number.thousands_separator')) !== null) {
            $formatter->setSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL, (string) $thousandsSeparator);
            $formatter->setSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL, (string) $thousandsSeparator);
        }

        return $formatter;
    }

    /**
     * @return array{0: string, 1: string} The decimal and the thousands separator.
     */
    public static function separators(): array
    {
        if ($formatter = static::formatter()) {
            return [
                $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
                $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL),
            ];
        }

        return [
            (string) (config('datatable.number.decimal_separator') ?? '.'),
            (string) (config('datatable.number.thousands_separator') ?? ','),
        ];
    }

    /**
     * $value with up to $decimals decimals.
     */
    public static function decimal(float $value, int $decimals): string
    {
        // round() keeps the sign of a tiny negative number: -0.001 would show as "-0".
        $value = round($value, $decimals) == 0 ? 0.0 : $value;

        if ($formatter = static::formatter()) {
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

            return (string) $formatter->format($value);
        }

        [$decimalSeparator, $thousandsSeparator] = static::separators();
        $fraction = rtrim(explode('.', number_format(abs($value), $decimals, '.', ''))[1] ?? '', '0');

        return number_format($value, strlen($fraction), $decimalSeparator, $thousandsSeparator);
    }

    /**
     * A count, its thousands separated (1.234 in pt_BR).
     */
    public static function count(int $count): string
    {
        // Without intl, a count keeps no separator unless the config gives one.
        if (($separator = config('datatable.number.thousands_separator')) !== null) {
            return number_format($count, 0, '', (string) $separator);
        }

        return ($formatter = static::formatter()) ? (string) $formatter->format($count) : (string) $count;
    }
}
