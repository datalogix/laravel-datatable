<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;

class BooleanColumnTest extends TestCase
{
    public function test_cells_render_with_the_boolean_view(): void
    {
        $rendered = false;
        View::composer('datatable::columns.boolean', function () use (&$rendered) {
            $rendered = true;
        });

        BooleanColumn::make('is_admin')->build(['is_admin' => true]);

        $this->assertTrue($rendered);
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

    /**
     * @return array<string, array{0: class-string<Grammar>, 1: string, 2: string}>
     */
    public static function summaryGrammars(): array
    {
        return [
            'Postgres casts to int' => [PostgresGrammar::class, '"is_admin"', '"is_admin"::int'],
            'SQL Server casts to int' => [SqlServerGrammar::class, '[is_admin]', 'cast([is_admin] as int)'],
            'SQLite reads it as it is' => [SQLiteGrammar::class, '"is_admin"', '"is_admin"'],
            'MySQL reads it as it is' => [MySqlGrammar::class, '`is_admin`', '`is_admin`'],
        ];
    }

    /**
     * @param  class-string<Grammar>  $grammar
     */
    #[DataProvider('summaryGrammars')]
    public function test_a_boolean_summary_reads_the_column_as_an_integer_where_the_database_needs_it(string $grammar, string $column, string $expected): void
    {
        $this->assertSame($expected, BooleanColumn::make('is_admin')->summaryExpression($column, new $grammar(DB::connection())));
    }

    public function test_a_boolean_sum_counts_the_true_ones_and_its_average_is_their_share(): void
    {
        $column = BooleanColumn::make('is_admin');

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
