<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\IconColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionProperty;

enum FakeIconStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function icon(): string
    {
        return match ($this) {
            self::Open => 'lock-open',
            self::Closed => 'lock',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'text-green-500',
            self::Closed => 'text-red-500',
        };
    }
}

enum FakePureIconStatus
{
    case Pending;

    public function icon(): string
    {
        return 'clock';
    }

    public function color(): string
    {
        return 'text-yellow-500';
    }
}

class IconColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_configure_sets_the_icon_view(): void
    {
        $column = IconColumn::make('status');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.icon', $property->getValue($column));
    }

    public function test_icon_uses_a_closure_when_configured(): void
    {
        $column = IconColumn::make('status')->icons(fn ($value, $row) => 'icon-'.$value.'-'.$row['id']);

        $this->assertSame('icon-open-1', $column->icon('open', ['id' => 1]));
    }

    public function test_icon_looks_up_a_scalar_key_in_the_icons_array(): void
    {
        $column = IconColumn::make('status')->icons(['open' => 'lock-open', 'closed' => 'lock']);

        $this->assertSame('lock-open', $column->icon('open', []));
        $this->assertSame('lock', $column->icon('closed', []));
    }

    public function test_icon_returns_null_when_nothing_matches(): void
    {
        $column = IconColumn::make('status');

        $this->assertNull($column->icon('anything', []));
    }

    public function test_icon_uses_a_backed_enums_own_icon_method_when_no_icons_array_matches(): void
    {
        $column = IconColumn::make('status');

        $this->assertSame('lock-open', $column->icon(FakeIconStatus::Open, []));
        $this->assertSame('lock', $column->icon(FakeIconStatus::Closed, []));
    }

    public function test_color_uses_a_closure_when_configured(): void
    {
        $column = IconColumn::make('status')->colors(function ($value, $row) {
            return 'color-'.$value.'-'.$row['id'];
        });

        $this->assertSame('color-open-1', $column->color('open', ['id' => 1]));
    }

    public function test_color_follows_the_same_resolution_rules_as_icon(): void
    {
        $column = IconColumn::make('status')->colors(['open' => 'text-emerald-500']);

        $this->assertSame('text-emerald-500', $column->color('open', []));
        $this->assertSame('text-red-500', $column->color(FakeIconStatus::Closed, []));
        $this->assertNull($column->color('unknown', []));
    }

    public function test_build_renders_without_throwing(): void
    {
        $column = IconColumn::make('status')->icons(['open' => 'lock-open'])->colors(['open' => 'text-green-500']);

        $html = $column->build(['status' => 'open']);

        $this->assertStringContainsString('name="lock-open"', $html);
        $this->assertStringContainsString('text-green-500', $html);
    }

    public function test_build_renders_nothing_when_no_icon_resolves(): void
    {
        $column = IconColumn::make('status');

        $this->assertSame('', trim($column->build(['status' => 'unknown'])));
    }

    public function test_icon_and_color_use_a_pure_enums_own_methods(): void
    {
        $column = IconColumn::make('status');

        $this->assertSame('clock', $column->icon(FakePureIconStatus::Pending, []));
        $this->assertSame('text-yellow-500', $column->color(FakePureIconStatus::Pending, []));
    }

    public function test_build_names_the_icon_after_the_value_for_screen_readers(): void
    {
        $column = IconColumn::make('status')->icons(['open' => 'lock-open']);

        $this->assertStringContainsString('aria-label="open"', $column->build(['status' => 'open']));
        $this->assertStringContainsString('aria-label="closed"', $column->build(['status' => FakeIconStatus::Closed]));
    }
}
