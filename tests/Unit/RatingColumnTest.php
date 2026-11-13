<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\HtmlString;
use ReflectionProperty;

class RatingColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_configure_sets_the_rating_view(): void
    {
        $column = RatingColumn::make('score');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.rating', $property->getValue($column));
    }

    public function test_max_defaults_to_five(): void
    {
        $column = RatingColumn::make('score');

        $this->assertSame(5, $column->getMax());
    }

    public function test_stars_marks_the_first_n_stars_filled(): void
    {
        $column = RatingColumn::make('score');

        $this->assertSame([true, true, true, false, false], $column->stars(3));
    }

    public function test_stars_rounds_a_fractional_value(): void
    {
        $column = RatingColumn::make('score');

        $this->assertSame([true, true, true, true, false], $column->stars(3.6));
        $this->assertSame([true, true, true, false, false], $column->stars(3.4));
    }

    public function test_stars_clamps_below_zero_and_above_max(): void
    {
        $column = RatingColumn::make('score');

        $this->assertSame([false, false, false, false, false], $column->stars(-2));
        $this->assertSame([true, true, true, true, true], $column->stars(20));
    }

    public function test_stars_honors_a_custom_max(): void
    {
        $column = RatingColumn::make('score')->max(3);

        $this->assertSame([true, true, false], $column->stars(2));
    }

    public function test_build_renders_one_icon_per_star_with_filled_and_empty_names(): void
    {
        $column = RatingColumn::make('score');

        $html = $column->build(['score' => 2]);

        $this->assertSame(2, substr_count($html, 'name="star"'));
        $this->assertSame(3, substr_count($html, 'name="star-outline"'));
    }

    public function test_a_max_below_one_is_one_star(): void
    {
        $column = RatingColumn::make('rating')->max(0);

        $this->assertSame(1, $column->getMax());
        $this->assertSame([true], $column->stars(3));
    }

    public function test_build_renders_nothing_for_a_blank_value_but_empty_stars_for_zero(): void
    {
        $column = RatingColumn::make('score');

        $this->assertSame('', trim($column->build(['score' => null])));
        $this->assertSame('', trim($column->build(['score' => ''])));
        $this->assertSame(5, substr_count($column->build(['score' => 0]), 'name="star-outline"'));
    }

    public function test_build_labels_the_stars_for_screen_readers(): void
    {
        $column = RatingColumn::make('score');

        $this->assertStringContainsString('role="img"', $column->build(['score' => 2]));
        $this->assertStringContainsString('aria-label="2 of 5"', $column->build(['score' => 2]));

        app()->setLocale('pt_BR');

        $this->assertStringContainsString('aria-label="2 de 5"', $column->build(['score' => 2]));
    }

    public function test_build_reads_the_number_out_of_markup_format_using_gives(): void
    {
        $column = RatingColumn::make('score')->formatUsing(fn ($value) => new HtmlString("<b>{$value}</b>"));

        $this->assertSame([true, true, true, false, false], $column->stars(new HtmlString('<b>3</b>')));
        $this->assertStringContainsString('aria-label="3 of 5"', $column->build(['score' => 3]));
    }
}
