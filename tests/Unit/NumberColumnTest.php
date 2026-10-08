<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Number;
use NumberFormatter;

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
}
