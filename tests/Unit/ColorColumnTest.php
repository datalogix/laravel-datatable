<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ColorColumn;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionProperty;

enum ColorName: string
{
    case Red = 'red';
}

class ColorColumnTest extends TestCase
{
    public function test_configure_sets_the_color_view(): void
    {
        $column = ColorColumn::make('color');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.color', $property->getValue($column));
    }

    public function test_with_text_defaults_to_false(): void
    {
        $column = ColorColumn::make('color');

        $this->assertFalse($column->hasText());
    }

    public function test_with_text_toggles_on_and_off(): void
    {
        $column = ColorColumn::make('color')->withText();

        $this->assertTrue($column->hasText());

        $column->withText(false);

        $this->assertFalse($column->hasText());
    }

    public function test_build_renders_a_swatch_for_the_value(): void
    {
        $column = ColorColumn::make('color');

        $html = $column->build(['color' => '#ff0000']);

        $this->assertStringContainsString('background-color: #ff0000', $html);
        $this->assertStringNotContainsString('#ff0000<', $html);
    }

    public function test_build_also_shows_the_raw_value_when_with_text_is_enabled(): void
    {
        $column = ColorColumn::make('color')->withText();

        $html = $column->build(['color' => '#ff0000']);

        $this->assertStringContainsString('background-color: #ff0000', $html);
        $this->assertStringContainsString('>#ff0000<', $html);
    }

    public function test_build_renders_nothing_for_a_blank_value(): void
    {
        $column = ColorColumn::make('color');

        $this->assertSame('', trim($column->build(['color' => null])));
        $this->assertSame('', trim($column->build(['color' => ''])));
    }

    public function test_css_color_accepts_plain_colors(): void
    {
        $column = ColorColumn::make('color');

        foreach (['#fff', '#FFAA00', '#ffaa0080', 'red', 'rebeccapurple', 'rgb(255, 0, 0)', 'rgba(255 0 0 / 50%)', 'hsl(120deg 50% 50%)', 'oklch(0.7 0.1 200)'] as $color) {
            $this->assertSame($color, $column->cssColor($color), $color);
        }

        $this->assertSame('#fff', $column->cssColor('  #fff  '));
    }

    public function test_css_color_rejects_anything_that_could_add_a_declaration(): void
    {
        $column = ColorColumn::make('color');

        foreach ([
            'red; background-image: url(https://example.com/track)',
            'url(https://example.com/x.png)',
            'rgb(0,0,0); position: fixed',
            'expression(alert(1))',
            'red!important',
            '#ggg',
            '',
            null,
            42,
        ] as $value) {
            $this->assertNull($column->cssColor($value), var_export($value, true));
        }
    }

    public function test_build_shows_no_swatch_for_an_unsafe_value_but_still_its_text(): void
    {
        $column = ColorColumn::make('color')->withText();

        $html = $column->build(['color' => 'red; background-image: url(https://example.com/track)']);

        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringContainsString('background-image: url(https://example.com/track)', $html);
    }

    public function test_the_text_of_an_enum_or_a_list_is_the_text_it_exports(): void
    {
        $column = ColorColumn::make('color')->withText();

        $this->assertStringContainsString('>red<', $column->build(['color' => ColorName::Red]));
        $this->assertStringContainsString('>red, blue<', $column->build(['color' => ['red', 'blue']]));
    }

    public function test_build_renders_a_swatch_for_an_enum_value(): void
    {
        $column = ColorColumn::make('color');

        $this->assertStringContainsString('background-color: red', $column->build(['color' => ColorName::Red]));
    }

    public function test_build_shows_the_text_of_a_value_without_a_swatch_even_without_with_text(): void
    {
        $column = ColorColumn::make('color');

        $html = $column->build(['color' => 'not a color']);

        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringContainsString('<span>not a color</span>', $html);
    }

    public function test_a_swatch_without_text_is_named_after_its_color(): void
    {
        $html = ColorColumn::make('color')->build(['color' => '#ff0000']);

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('aria-label="#ff0000"', $html);
    }

    public function test_a_swatch_next_to_its_text_has_no_name_of_its_own(): void
    {
        $html = ColorColumn::make('color')->withText()->build(['color' => '#ff0000']);

        $this->assertStringNotContainsString('role="img"', $html);
        $this->assertStringNotContainsString('aria-label=', $html);
    }
}
