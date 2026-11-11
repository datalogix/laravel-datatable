<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Number;
use NumberFormatter;

enum NumberColumnTestPriority: int
{
    case High = 3;
}

class NumberColumnTest extends TestCase
{
    public function test_build_renders_an_empty_string_for_a_blank_value(): void
    {
        $column = NumberColumn::make('amount');

        $this->assertSame('', $column->build(['amount' => null]));
        $this->assertSame('', $column->build(['amount' => '']));
    }

    public function test_build_formats_a_plain_number_by_default(): void
    {
        $column = NumberColumn::make('amount');

        $this->assertSame(Number::format(1234.5), $column->build(['amount' => 1234.5]));
    }

    public function test_decimals_controls_the_number_of_decimal_places(): void
    {
        $column = NumberColumn::make('amount')->decimals(2);

        $this->assertSame(Number::format(1234.5, 2), $column->build(['amount' => 1234.5]));
    }

    public function test_currency_formats_the_value_as_currency(): void
    {
        $column = NumberColumn::make('amount')->currency('EUR')->decimals(2);

        $this->assertSame(Number::currency(1234.5, 'EUR', precision: 2), $column->build(['amount' => 1234.5]));
    }

    public function test_currency_defaults_to_usd_when_called_without_arguments(): void
    {
        $column = NumberColumn::make('amount')->currency();

        $this->assertSame(Number::currency(1234.0, 'USD', precision: null), $column->build(['amount' => 1234]));
    }

    public function test_prefix_and_suffix_wrap_the_formatted_number(): void
    {
        $column = NumberColumn::make('amount')->prefix('~')->suffix(' items');

        $this->assertSame('~'.Number::format(5).' items', $column->build(['amount' => 5]));
    }

    public function test_build_html_escapes_the_final_string(): void
    {
        $column = NumberColumn::make('amount')->prefix('<b>')->suffix('</b>');

        $this->assertSame('&lt;b&gt;'.Number::format(5).'&lt;/b&gt;', $column->build(['amount' => 5]));
    }

    public function test_without_intl_a_number_keeps_up_to_three_decimals_of_its_own(): void
    {
        $this->withoutIntl(function () {
            $column = NumberColumn::make('amount');

            $this->assertSame('1,234', $column->build(['amount' => 1234]));
            $this->assertSame('1,234.5', $column->build(['amount' => 1234.5]));
            $this->assertSame('0.125', $column->build(['amount' => 0.12549]));
            $this->assertSame('-1,234.25', $column->build(['amount' => -1234.25]));
        });
    }

    public function test_a_tiny_negative_number_shows_as_zero_without_a_sign(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

        $this->assertSame('0', NumberColumn::make('amount')->build(['amount' => -0.0004]));
        $this->assertSame('0,00', NumberColumn::make('amount')->decimals(2)->build(['amount' => -0.001]));

        $this->withoutIntl(function () {
            $this->assertSame('0', NumberColumn::make('amount')->build(['amount' => -0.0004]));
            $this->assertSame('0,00', NumberColumn::make('amount')->decimals(2)->build(['amount' => -0.001]));
        });
    }

    public function test_a_number_longer_than_a_float_holds_shows_every_digit(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

        $this->assertSame('12.345.678.901.234.567.890', NumberColumn::make('id')->build(['id' => '12345678901234567890']));
        $this->assertSame('-1.234.567.890.123.456,789', NumberColumn::make('n')->build(['n' => '-1234567890123456.7890']));
        $this->assertSame('1.234.567.890.123.456,79', NumberColumn::make('n')->decimals(2)->build(['n' => '1234567890123456.789']));

        $this->withoutIntl(function () {
            $this->assertSame('12.345.678.901.234.567.890', NumberColumn::make('id')->build(['id' => '12345678901234567890']));
        });
    }

    public function test_without_intl_decimals_still_applies(): void
    {
        $this->withoutIntl(function () {
            $this->assertSame('1,234.50', NumberColumn::make('amount')->decimals(2)->build(['amount' => 1234.5]));
        });
    }

    public function test_without_intl_a_currency_is_shown_by_its_code_with_two_decimals(): void
    {
        $this->withoutIntl(function () {
            $this->assertSame('BRL 1,234.50', NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]));
            $this->assertSame('BRL 1,235', NumberColumn::make('amount')->currency('BRL')->decimals(0)->build(['amount' => 1234.5]));
        });
    }

    public function test_without_intl_the_separators_come_from_the_config(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

        $this->withoutIntl(function () {
            $column = NumberColumn::make('amount')->prefix('~')->suffix(' un');

            $this->assertSame('~1.234,5 un', $column->build(['amount' => 1234.5]));
            $this->assertSame('BRL 1.234,50', NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]));
        });
    }

    protected function withoutIntl(\Closure $callback): void
    {
        OverrideFlags::$unavailableClasses = [NumberFormatter::class];

        try {
            $callback();
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }

    public function test_a_number_follows_the_app_locale_like_a_date_does(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('1.234,5', NumberColumn::make('amount')->build(['amount' => 1234.5]));
        $this->assertSame(e(Number::currency(1234.5, 'BRL', 'pt_BR')), NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]));
    }

    public function test_configured_separators_win_over_the_locale_with_intl_too(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => ' ']]);

        $this->assertSame('1 234,50', NumberColumn::make('amount')->decimals(2)->build(['amount' => 1234.5]));
        $this->assertStringContainsString('1 234,50', html_entity_decode(NumberColumn::make('amount')->currency('USD')->build(['amount' => 1234.5])));
    }

    public function test_export_turns_a_decimal_string_into_a_number(): void
    {
        $column = NumberColumn::make('total');

        $this->assertSame(-12.5, $column->exportValue(['total' => '-12.50']));
        $this->assertSame(42, $column->exportValue(['total' => '42']));
        $this->assertSame(0.5, $column->exportValue(['total' => '0.5']));
        // A leading zero makes it a code (a zip code, "007"), kept as written.
        $this->assertSame('007', $column->exportValue(['total' => '007']));
        $this->assertSame('01310', $column->exportValue(['total' => '01310']));
    }

    public function test_export_keeps_a_string_a_float_cannot_hold_exactly(): void
    {
        $column = NumberColumn::make('total');

        $this->assertSame('12345678901234567.89', $column->exportValue(['total' => '12345678901234567.89']));
        $this->assertSame('99999999999999.999', $column->exportValue(['total' => '99999999999999.999']));
        $this->assertSame('123456789012345678901', $column->exportValue(['total' => '123456789012345678901']));
        $this->assertSame('1e999', $column->exportValue(['total' => '1e999']));
        $this->assertSame('N/A', $column->exportValue(['total' => 'N/A']));
    }

    public function test_export_leaves_an_exporter_result_alone(): void
    {
        $column = NumberColumn::make('total')->exportUsing(fn ($value) => '10.00');

        $this->assertSame('10.00', $column->exportValue(['total' => 3]));
    }

    public function test_text_from_format_using_or_a_value_that_is_no_number_is_shown_as_it_is(): void
    {
        $this->assertSame('R$ 10', NumberColumn::make('total')->formatUsing(fn ($value) => 'R$ '.$value)->build(['total' => 10]));
        $this->assertSame('N/A', NumberColumn::make('total')->build(['total' => 'N/A']));
        $this->assertSame('&lt;b&gt;', NumberColumn::make('total')->build(['total' => '<b>']));
    }

    public function test_an_integer_with_more_digits_than_a_spreadsheet_holds_stays_text(): void
    {
        $this->assertSame('123456789012345678', NumberColumn::make('id')->exportValue(['id' => '123456789012345678']));
        $this->assertSame(123456789012345, NumberColumn::make('id')->exportValue(['id' => '123456789012345']));
    }

    public function test_a_number_rounds_half_up_with_intl_and_without_it(): void
    {
        $assertHalfUp = function (): void {
            $this->assertSame('3', NumberColumn::make('n')->decimals(0)->build(['n' => 2.5]));
            $this->assertSame('0.3', NumberColumn::make('n')->decimals(1)->build(['n' => 0.25]));
        };

        $assertHalfUp();
        $this->withoutIntl($assertHalfUp);
    }

    public function test_a_number_longer_than_a_float_holds_rounds_half_up_and_carries(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

        $this->assertSame('10.000.000.000.000.000,00', NumberColumn::make('n')->decimals(2)->build(['n' => '9999999999999999.995']));
        $this->assertSame('1.234.567.890.123.457', NumberColumn::make('n')->decimals(0)->build(['n' => '1234567890123456.5']));
        $this->assertSame('1.234.567.890.123.456,40', NumberColumn::make('n')->decimals(2)->build(['n' => '1234567890123456.404']));
    }

    public function test_a_currency_longer_than_a_float_holds_is_shown_like_a_short_one(): void
    {
        app()->setLocale('pt_BR');

        $column = NumberColumn::make('amount')->currency('BRL');

        $this->assertSame(e(Number::currency(12.5, 'BRL', 'pt_BR')), $column->build(['amount' => '12.50']));
        $this->assertSame(e('R$'."\u{A0}".'1.234.567.890.123.456,50'), $column->build(['amount' => '1234567890123456.50']));
        $this->assertSame(e('-R$'."\u{A0}".'1.234.567.890.123.456,51'), $column->build(['amount' => '-1234567890123456.505']));

        $this->withoutIntl(function () use ($column) {
            $this->assertSame('BRL 1,234,567,890,123,456.50', $column->build(['amount' => '1234567890123456.5']));
        });
    }

    public function test_decimals_below_zero_count_as_none(): void
    {
        $this->assertSame('13', NumberColumn::make('n')->decimals(-1)->build(['n' => 12.5]));
    }

    public function test_an_int_backed_enum_is_shown_as_its_number(): void
    {
        $this->assertSame('3', NumberColumn::make('priority')->build(['priority' => NumberColumnTestPriority::High]));
    }
}
