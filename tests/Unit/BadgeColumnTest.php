<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\View\ViewException;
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

enum FakePureStatus
{
    case Pending;

    public function color(): string
    {
        return 'yellow';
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

    public function test_color_uses_a_pure_enums_own_color_method(): void
    {
        $column = BadgeColumn::make('status');

        $this->assertSame('yellow', $column->color(FakePureStatus::Pending, []));
        $this->assertStringContainsString('Pending', $column->build(['status' => FakePureStatus::Pending]));
    }

    public function test_build_refuses_a_model_as_the_export_does(): void
    {
        $column = BadgeColumn::make('author');

        // Thrown inside the view, so wrapped in a ViewException.
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('The data table column [author] reads a ['.Post::class.'] model');

        $column->build(['author' => new Post(['title' => 'Hello'])]);
    }

    public function test_build_shows_false_as_the_text_it_exports(): void
    {
        $column = BadgeColumn::make('active');

        $this->assertStringContainsString('>0</tk:badge>', $column->build(['active' => false]));
        $this->assertStringContainsString('>a, b</tk:badge>', $column->build(['active' => [['a'], 'b']]));
    }

    public function test_a_subclass_overriding_configure_keeps_the_badge_view(): void
    {
        $column = StatusBadgeColumn::make('status');

        $this->assertSame('datatable::columns.badge', (new ReflectionProperty($column, 'view'))->getValue($column));
        $this->assertSame('green', $column->color('open', []));
    }
}

class StatusBadgeColumn extends BadgeColumn
{
    protected function configure(): static
    {
        return $this->colors(['open' => 'green']);
    }
}
