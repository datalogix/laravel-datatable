<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Support\ColumnType;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\Schema;

class ExactMatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('exact_matches', function ($table) {
            $table->id();
            $table->string('code')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->boolean('active')->default(false);
            $table->uuid('token')->nullable();
            $table->date('day')->nullable();
        });
    }

    protected function matchesQuery(): Builder
    {
        return (new class extends Model
        {
            protected $table = 'exact_matches';

            public $timestamps = false;

            protected $guarded = [];
        })->newQuery();
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected function match(string $column, string|int|float|bool $value): array
    {
        $query = $this->matchesQuery();

        ExactMatch::apply($query, $column, $value);

        return [$query->toSql(), $query->getBindings()];
    }

    public function test_a_value_the_column_holds_is_compared_as_it_is(): void
    {
        $this->assertSame(['select * from "exact_matches" where "code" = ?', ['007']], $this->match('code', '007'));
        $this->assertSame(['select * from "exact_matches" where "id" = ?', [10]], $this->match('id', ' 10 '));
        $this->assertSame(['select * from "exact_matches" where "id" = ?', [10]], $this->match('id', '10.0'));
        $this->assertSame(['select * from "exact_matches" where "price" = ?', ['10']], $this->match('price', '10'));
        $this->assertSame(['select * from "exact_matches" where "day" = ?', ['2026-01-02']], $this->match('day', '2026-01-02'));
    }

    public function test_a_uuid_column_takes_a_uuid_only(): void
    {
        // SQLite and MySQL keep a uuid as text: Postgres and SQL Server have a type of their own, which refuses "abc".
        $this->assertSame('uuid', ColumnType::category('uuid'));
        $this->assertSame('uuid', ColumnType::category('uniqueidentifier'));

        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertSame('8f14e45f-ceea-467a-9575-0a4d7a5f1c2b', $valueFor('uuid', '8F14E45F-CEEA-467A-9575-0A4D7A5F1C2B'));
        $this->assertNull($valueFor('uuid', 'abc'));
    }

    public function test_true_and_false_words_match_a_boolean_column(): void
    {
        // SQLite, like MySQL, keeps a boolean in a tinyint.
        $this->assertSame(['select * from "exact_matches" where "active" = ?', [1]], $this->match('active', 'true'));
        $this->assertSame(['select * from "exact_matches" where "active" = ?', [0]], $this->match('active', '0'));
    }

    public function test_a_value_the_column_cant_hold_matches_nothing(): void
    {
        foreach ([['id', 'abc'], ['id', '12abc'], ['id', '10.5'], ['price', 'abc'], ['day', 'now'], ['day', '2026-02-31'], ['active', 'maybe']] as [$column, $value]) {
            $this->assertSame('select * from "exact_matches" where 1 = 0', $this->match($column, $value)[0], "{$column} = {$value}");
        }
    }

    public function test_it_finds_rows_by_value(): void
    {
        $this->matchesQuery()->insert([
            ['code' => '10', 'price' => 10, 'active' => true],
            ['code' => 'abc', 'price' => 0, 'active' => false],
        ]);

        $count = function (string $column, string $value): int {
            $query = $this->matchesQuery();
            ExactMatch::apply($query, $column, $value);

            return $query->count();
        };

        $this->assertSame(1, $count('price', '10.00'));
        $this->assertSame(1, $count('active', 'true'));
        $this->assertSame(0, $count('price', 'abc'));
        $this->assertSame(0, $count('id', 'abc'));
    }

    public function test_a_decimal_comma_matches_a_decimal_column(): void
    {
        app()->setLocale('pt_BR');
        $this->matchesQuery()->insert(['code' => 'a', 'price' => 10.5]);

        $query = $this->matchesQuery();
        ExactMatch::apply($query, 'price', '10,50');

        $this->assertSame(['10.50'], $query->getBindings());
        $this->assertSame(1, $query->count());
    }

    public function test_the_type_is_read_for_the_grammar_in_use_without_casting_the_column(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $this->assertSame(['select * from "exact_matches" where "price" = ?', ['10']], $this->match('price', '10'));
        });

        $this->withQueryGrammar(SqlServerGrammar::class, function () {
            $this->assertSame(['select * from [exact_matches] where 1 = 0', []], $this->match('id', 'abc'));
            $this->assertSame(['select * from [exact_matches] where [day] = ?', ['2026-01-02 10:00:00']], $this->match('day', '2026-01-02 10:00:00'));
        });
    }

    public function test_a_date_column_takes_no_bare_time_and_a_time_column_no_date(): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertSame('date', ColumnType::category('timestamp'));
        $this->assertSame('time', ColumnType::category('time'));
        // Written as Eloquent stores a date-time, which SQLite compares as text.
        $this->assertSame('2026-01-02 10:00:00', $valueFor('date', '2026-01-02 10:00'));
        $this->assertSame('2026-01-02 10:00:00', $valueFor('date', '2026-01-02T10:00'));
        $this->assertSame('2026-01-02 10:00:30', $valueFor('date', '2026-01-02T10:00:30'));
        $this->assertNull($valueFor('date', '10:00'));
        $this->assertSame('10:00', $valueFor('time', '10:00'));
        $this->assertNull($valueFor('time', '2026-01-02'));

        // Postgres refuses "10:00" for a date: it matches nothing instead of failing the page.
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match('day', '10:00'));
        });
    }

    public function test_a_type_not_known_to_be_text_is_compared_as_text_on_postgres_and_sql_server(): void
    {
        foreach (['jsonb', 'inet', 'interval', 'xml', 'ntext', 'mood'] as $type) {
            $this->assertNull(ColumnType::category($type), $type);
        }

        foreach (['varchar', 'text', 'nvarchar', 'bpchar', 'citext', 'enum'] as $type) {
            $this->assertSame('text', ColumnType::category($type), $type);
        }
    }

    public function test_only_true_false_one_and_zero_match_a_boolean_on_every_database(): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertTrue($valueFor('boolean', 'TRUE'));
        $this->assertFalse($valueFor('boolean', '0'));

        // Postgres and SQL Server have a boolean type, MySQL and SQLite a tinyint: "yes" finds nothing on either.
        foreach (['yes', 'no', 'on', 'off'] as $word) {
            $this->assertNull($valueFor('boolean', $word), $word);
            $this->assertNull($valueFor('integer', $word), $word);
        }
    }

    public function test_a_column_whose_type_cant_be_read_is_compared_as_text_on_postgres_and_sql_server(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $this->assertSame(['select * from "exact_matches" where "meta"::text = ?', ['abc']], $this->match('meta', 'abc'));
        });

        $this->withQueryGrammar(SqlServerGrammar::class, function () {
            $this->assertSame(['select * from [exact_matches] where cast([meta] as nvarchar(max)) = ?', ['abc']], $this->match('meta', 'abc'));
        });

        $this->assertSame(['select * from "exact_matches" where "meta" = ?', ['abc']], $this->match('meta', 'abc'));
    }

    public function test_a_select_option_is_matched_as_the_column_value_one_or_several(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $filter = SelectFilter::make('is_admin')->options(['1' => 'Yes', '0' => 'No']);

            $single = Post::query();
            $filter->apply($single, DataTableState::fromArray(['filters' => ['is_admin' => '1']]));

            $this->assertStringEndsWith('where "is_admin" = ?', $single->toSql());

            $several = Post::query();
            $filter->multiple()->apply($several, DataTableState::fromArray(['filters' => ['is_admin' => ['1', '0']]]));

            $this->assertStringEndsWith('where "is_admin" in (?, ?)', $several->toSql());
        });
    }

    public function test_a_type_that_couldnt_be_read_is_read_again_later(): void
    {
        $this->assertNull(ColumnType::of($this->matchesQuery(), 'later_table.day'));

        Schema::create('later_table', fn ($table) => $table->date('day'));

        $this->assertSame('date', ColumnType::of($this->matchesQuery(), 'later_table.day'));
    }

    public function test_a_date_or_time_out_of_range_matches_nothing(): void
    {
        Schema::table('exact_matches', fn ($table) => $table->time('opens_at')->nullable());

        $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match('day', '2026-13-01'));
        $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match('opens_at', '25:00'));
    }

    public function test_a_json_path_an_expression_or_an_alias_has_no_type(): void
    {
        foreach (['meta->price', 'lower(code)', 'code as c'] as $column) {
            $this->assertNull(ColumnType::of($this->matchesQuery(), $column), $column);
        }
    }
}
