<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class ColumnExportSanitizationTest extends TestCase
{
    public function test_it_neutralizes_formula_like_values_to_prevent_csv_injection(): void
    {
        $column = TextColumn::make('note');

        foreach (['=cmd', '+1+1', '-2+2', '@SUM(A1)'] as $dangerous) {
            $value = $column->exportValue(['note' => $dangerous]);

            $this->assertSame("'".$dangerous, $value);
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
}
