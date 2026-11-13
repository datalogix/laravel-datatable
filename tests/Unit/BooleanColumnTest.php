<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\DB;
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

    public function test_a_boolean_summary_reads_the_column_as_an_integer_on_postgres_and_sql_server(): void
    {
        $column = BooleanColumn::make('is_admin');
        $connection = DB::connection();

        $this->assertSame('"is_admin"::int', $column->summaryExpression('"is_admin"', new PostgresGrammar($connection)));
        $this->assertSame('cast([is_admin] as int)', $column->summaryExpression('[is_admin]', new SqlServerGrammar($connection)));
        $this->assertSame('"is_admin"', $column->summaryExpression('"is_admin"', new SQLiteGrammar($connection)));

        foreach ([true, true, false, false] as $isAdmin) {
            Post::forceCreate(['title' => 'x', 'is_admin' => $isAdmin]);
        }

        $summaries = DataTableBuilder::make(key: 'boolean-summary')
            ->for(Post::class)
            ->column($column->summarize('sum', 'avg'))
            ->summaries(DataTableState::fromArray([]));

        $this->assertEquals(['sum' => 2, 'avg' => 0.5], $summaries['is_admin']);
    }
}
