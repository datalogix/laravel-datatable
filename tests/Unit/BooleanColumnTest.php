<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionProperty;

class BooleanColumnTest extends TestCase
{
    public function test_configure_sets_the_boolean_view(): void
    {
        $column = BooleanColumn::make('is_admin');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.boolean', $property->getValue($column));
    }

    public function test_build_renders_the_check_icon_for_true(): void
    {
        $column = BooleanColumn::make('is_admin');

        $html = $column->build(['is_admin' => true]);

        $this->assertStringContainsString('name="check"', $html);
        $this->assertStringContainsString('text-green-500', $html);
    }

    public function test_build_renders_the_close_icon_for_false(): void
    {
        $column = BooleanColumn::make('is_admin');

        $html = $column->build(['is_admin' => false]);

        $this->assertStringContainsString('name="close"', $html);
        $this->assertStringContainsString('text-red-500', $html);
    }

    public function test_build_renders_the_minus_icon_for_null(): void
    {
        $column = BooleanColumn::make('is_admin');

        $html = $column->build(['is_admin' => null]);

        $this->assertStringContainsString('name="minus"', $html);
        $this->assertStringContainsString('text-zinc-400', $html);
    }

    public function test_export_value_writes_true_and_false_as_one_and_zero(): void
    {
        $column = BooleanColumn::make('is_admin');

        $this->assertSame(1, $column->exportValue(['is_admin' => true]));
        $this->assertSame(0, $column->exportValue(['is_admin' => false]));
        $this->assertNull($column->exportValue(['is_admin' => null]));
    }

    public function test_build_labels_the_icon_for_screen_readers(): void
    {
        $column = BooleanColumn::make('is_admin');

        $this->assertStringContainsString('aria-label="Yes"', $column->build(['is_admin' => true]));
        $this->assertStringContainsString('aria-label="No"', $column->build(['is_admin' => false]));
        $this->assertStringNotContainsString('aria-label', $column->build(['is_admin' => null]));

        app()->setLocale('pt_BR');

        $this->assertStringContainsString('aria-label="Sim"', $column->build(['is_admin' => true]));
    }
}
