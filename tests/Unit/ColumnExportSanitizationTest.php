<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use LogicException;
use PHPUnit\Framework\TestCase;

class ColumnExportSanitizationTest extends TestCase
{
    public function test_it_leaves_formula_like_values_to_the_writers_that_guard_them(): void
    {
        $column = TextColumn::make('note');

        foreach (['=cmd', '+1+1', '-2+2', '@SUM(A1)'] as $dangerous) {
            $this->assertSame($dangerous, $column->exportValue(['note' => $dangerous]));
        }
    }

    public function test_it_leaves_ordinary_values_untouched(): void
    {
        $column = TextColumn::make('note');

        $this->assertSame('Hello world', $column->exportValue(['note' => 'Hello world']));
    }

    public function test_it_formats_carbon_instances_without_crashing(): void
    {
        $column = TextColumn::make('created_at');

        $value = $column->exportValue(['created_at' => Carbon::create(2024, 1, 2, 3, 4, 5)]);

        $this->assertSame('2024-01-02 03:04:05', $value);
    }

    public function test_markup_is_exported_as_the_text_it_shows(): void
    {
        $column = TextColumn::make('note')->exportUsing(fn () => new HtmlString('<b>Fish &amp; chips</b> '));

        $this->assertSame('Fish & chips', $column->exportValue(['note' => 'x']));
    }

    public function test_a_column_reading_a_whole_model_asks_for_the_attribute_to_show(): void
    {
        $author = new class extends Model {};

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table column [author] reads a ['.$author::class.'] model: name the attribute to show, like [author.name], or use a RelationColumn.');

        TextColumn::make('author')->exportValue(['author' => $author]);
    }

    public function test_rendering_a_whole_model_asks_for_the_attribute_too(): void
    {
        $this->expectException(LogicException::class);

        TextColumn::make('author')->build(['author' => new class extends Model {}]);
    }
}
