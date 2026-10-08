<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Carbon;

class DateColumnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The default format follows the locale; these pin the Brazilian one.
        app()->setLocale('pt_BR');
    }

    public function test_null_renders_as_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => null]));
    }

    public function test_empty_string_renders_as_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => '']));
    }

    public function test_a_date_only_string_renders_using_the_date_only_format(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('02/01/2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_a_datetime_string_with_a_time_component_renders_using_the_datetime_format(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('02/01/2024 03:04:05', $column->build(['created_at' => '2024-01-02 03:04:05']));
    }

    public function test_a_carbon_instance_at_start_of_day_uses_the_date_only_format(): void
    {
        $column = DateColumn::make('created_at');
        $value = Carbon::create(2024, 1, 2, 0, 0, 0);

        $this->assertSame('02/01/2024', $column->build(['created_at' => $value]));
    }

    public function test_a_carbon_instance_not_at_start_of_day_uses_the_datetime_format(): void
    {
        $column = DateColumn::make('created_at');
        $value = Carbon::create(2024, 1, 2, 3, 4, 5);

        $this->assertSame('02/01/2024 03:04:05', $column->build(['created_at' => $value]));
    }

    public function test_an_unparseable_scalar_value_falls_back_to_the_escaped_raw_value(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('not-a-date', $column->build(['created_at' => 'not-a-date']));
    }

    public function test_an_unparseable_scalar_value_is_html_escaped_when_falling_back(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('&lt;script&gt;', $column->build(['created_at' => '<script>']));
    }

    public function test_an_unparseable_non_scalar_value_falls_back_to_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => ['not', 'a', 'date']]));
    }

    public function test_format_overrides_the_default_format_for_the_date_only_branch(): void
    {
        $column = DateColumn::make('created_at')->format('Y');

        $this->assertSame('2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_format_overrides_the_default_format_for_the_datetime_branch(): void
    {
        $column = DateColumn::make('created_at')->format('Y-m-d');

        $this->assertSame('2024-01-02', $column->build(['created_at' => '2024-01-02 03:04:05']));
    }

    public function test_the_default_format_follows_the_app_locale(): void
    {
        $column = DateColumn::make('created_at');

        app()->setLocale('en');
        $this->assertSame('01/02/2024', $column->build(['created_at' => '2024-01-02']));
        $this->assertSame('01/02/2024 3:04:05 AM', $column->build(['created_at' => '2024-01-02 03:04:05']));

        app()->setLocale('de');
        $this->assertSame('02.01.2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_the_default_formats_can_be_set_in_the_config(): void
    {
        config(['datatable.date' => ['format' => 'd M Y', 'datetime_format' => 'd M Y, H:i', 'timezone' => null]]);

        $column = DateColumn::make('created_at');

        $this->assertSame('02 Jan 2024', $column->build(['created_at' => '2024-01-02']));
        $this->assertSame('02 Jan 2024, 03:04', $column->build(['created_at' => '2024-01-02 03:04:05']));
        $this->assertSame('2024', DateColumn::make('created_at')->format('Y')->build(['created_at' => '2024-01-02']));
    }

    public function test_a_date_time_is_shown_in_the_column_timezone(): void
    {
        $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

        $this->assertSame('01/01/2024 22:30:00', $column->build(['created_at' => Carbon::parse('2024-01-02 01:30:00', 'UTC')]));
        $this->assertSame('America/Sao_Paulo', $column->getTimezone());
    }

    public function test_the_timezone_can_be_set_for_every_date_column_in_the_config(): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);

        $this->assertSame('01/01/2024 22:30:00', DateColumn::make('created_at')->build(['created_at' => '2024-01-02 01:30:00']));
        $this->assertSame('UTC', DateColumn::make('created_at')->timezone('UTC')->getTimezone());
    }

    public function test_a_date_without_a_time_is_never_moved_to_another_day(): void
    {
        $column = DateColumn::make('birthday')->timezone('America/Sao_Paulo');

        $this->assertSame('02/01/2024', $column->build(['birthday' => '2024-01-02']));
        $this->assertSame('2024-01-02', $column->exportValue(['birthday' => '2024-01-02']));
    }

    public function test_the_export_value_has_the_same_date_and_timezone_in_a_spreadsheet_format(): void
    {
        $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

        $this->assertSame('2024-01-01 22:30:00', $column->exportValue(['created_at' => '2024-01-02 01:30:00']));
        $this->assertSame('2024-01-02', DateColumn::make('created_at')->exportValue(['created_at' => new \DateTimeImmutable('2024-01-02')]));
    }

    public function test_the_export_value_leaves_what_is_not_a_date_to_the_column_defaults(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertNull($column->exportValue(['created_at' => null]));
        $this->assertSame('not-a-date', $column->exportValue(['created_at' => 'not-a-date']));
        $this->assertSame('custom', DateColumn::make('created_at')->exportUsing(fn () => 'custom')->exportValue(['created_at' => '2024-01-02']));
    }
}
