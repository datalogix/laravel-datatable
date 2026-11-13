<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ProgressColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\HtmlString;
use ReflectionProperty;

class ProgressColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_configure_sets_the_progress_view(): void
    {
        $column = ProgressColumn::make('completion');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.progress', $property->getValue($column));
    }

    public function test_percent_returns_zero_for_a_blank_value(): void
    {
        $column = ProgressColumn::make('completion');

        $this->assertSame(0.0, $column->percent(null));
        $this->assertSame(0.0, $column->percent(''));
    }

    public function test_percent_computes_the_share_of_the_default_max_of_100(): void
    {
        $column = ProgressColumn::make('completion');

        $this->assertSame(42.0, $column->percent(42));
    }

    public function test_percent_uses_a_custom_max(): void
    {
        $column = ProgressColumn::make('completion')->max(50);

        $this->assertSame(40.0, $column->percent(20));
    }

    public function test_percent_clamps_between_zero_and_a_hundred(): void
    {
        $column = ProgressColumn::make('completion');

        $this->assertSame(100.0, $column->percent(150));
        $this->assertSame(0.0, $column->percent(-10));
    }

    public function test_variant_round_trips(): void
    {
        $column = ProgressColumn::make('completion');

        $this->assertNull($column->getVariant());

        $column->variant('accent');

        $this->assertSame('accent', $column->getVariant());
    }

    public function test_build_renders_the_computed_percent(): void
    {
        $column = ProgressColumn::make('completion')->variant('accent');

        $html = $column->build(['completion' => 25]);

        $this->assertStringContainsString('tk:progress', $html);
        $this->assertStringContainsString('value="25"', $html);
        $this->assertStringContainsString('variant="accent"', $html);
        $this->assertStringContainsString('label="Completion"', $html);
    }

    public function test_build_renders_nothing_for_a_blank_value_but_an_empty_bar_for_zero(): void
    {
        $column = ProgressColumn::make('completion');

        $this->assertSame('', trim($column->build(['completion' => null])));
        $this->assertSame('', trim($column->build(['completion' => ''])));
        $this->assertStringContainsString('value="0"', $column->build(['completion' => 0]));
    }

    public function test_build_reads_the_number_out_of_markup_format_using_gives(): void
    {
        $column = ProgressColumn::make('completion')->formatUsing(fn ($value) => new HtmlString("<b>{$value}</b>"));

        $this->assertSame(40.0, $column->percent(new HtmlString('<b>40</b>')));
        $this->assertStringContainsString('value="40"', $column->build(['completion' => 40]));
    }
}
