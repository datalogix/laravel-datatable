<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionProperty;

enum FakeStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function color(): string
    {
        return match ($this) {
            self::Open => 'green',
            self::Closed => 'red',
        };
    }
}

class BadgeColumnTest extends TestCase
{
    public function test_configure_sets_the_badge_view(): void
    {
        $column = BadgeColumn::make('status');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.badge', $property->getValue($column));
    }

    public function test_color_uses_a_closure_when_configured(): void
    {
        $column = BadgeColumn::make('status')->colors(function ($value, $row) {
            return 'closure-color-'.$value.'-'.$row['id'];
        });

        $this->assertSame('closure-color-open-1', $column->color('open', ['id' => 1]));
    }

    public function test_color_looks_up_a_scalar_key_in_the_colors_array(): void
    {
        $column = BadgeColumn::make('status')->colors(['open' => 'green', 'closed' => 'red']);

        $this->assertSame('green', $column->color('open', []));
        $this->assertSame('red', $column->color('closed', []));
    }

    public function test_color_returns_null_when_the_array_key_is_missing(): void
    {
        $column = BadgeColumn::make('status')->colors(['open' => 'green']);

        $this->assertNull($column->color('unknown', []));
    }

    public function test_color_uses_a_backed_enums_own_color_method_when_no_colors_array_matches(): void
    {
        $column = BadgeColumn::make('status');

        $this->assertSame('green', $column->color(FakeStatus::Open, []));
        $this->assertSame('red', $column->color(FakeStatus::Closed, []));
    }

    public function test_color_prefers_the_colors_array_over_a_backed_enums_color_method_via_enum_value(): void
    {
        $column = BadgeColumn::make('status')->colors(['open' => 'purple']);

        $this->assertSame('purple', $column->color(FakeStatus::Open, []));
    }

    public function test_color_returns_null_when_nothing_matches(): void
    {
        $column = BadgeColumn::make('status');

        $this->assertNull($column->color('anything', []));
        $this->assertNull($column->color(null, []));
    }

    public function test_build_renders_without_throwing(): void
    {
        $column = BadgeColumn::make('status')->colors(['open' => 'green']);

        $html = $column->build(['status' => 'open']);

        $this->assertStringContainsString('tk:badge', $html);
    }
}
