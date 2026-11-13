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
use PHPUnit\Framework\Attributes\DataProvider;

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

    #[DataProvider('valuesTheColumnCantHold')]
    public function test_a_value_the_column_cant_hold_matches_nothing(string $column, string $value): void
    {
        $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match($column, $value));
    }

    public static function valuesTheColumnCantHold(): array
    {
        return [
            'a word for an integer' => ['id', 'abc'],
            'a number followed by text' => ['id', '12abc'],
            'a fraction for an integer' => ['id', '10.5'],
            'a number too big for an integer' => ['id', '1e30'],
            'a word for a decimal' => ['price', 'abc'],
            'a relative date' => ['day', 'now'],
            'a day the month does not have' => ['day', '2026-02-31'],
            'a word for a boolean' => ['active', 'maybe'],
        ];
    }

    public function test_true_and_false_in_any_case_match_where_booleans_are_integers(): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertSame(1, $valueFor('integer', 'TRUE'));
        $this->assertSame(0, $valueFor('integer', 'False'));
    }

    public function test_a_date_time_keeps_its_fraction_of_a_second(): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertSame('2026-01-02 10:00:00.5', $valueFor('date', '2026-01-02 10:00:00.5'));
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

    #[DataProvider('typesWithoutCategory')]
    public function test_a_type_not_known_to_be_one_of_the_categories_has_none(string $type): void
    {
        $this->assertNull(ColumnType::category($type));
    }

    public static function typesWithoutCategory(): array
    {
        return array_combine($types = ['jsonb', 'inet', 'interval', 'xml', 'ntext', 'mood'], array_map(fn (string $type): array => [$type], $types));
    }

    #[DataProvider('textTypes')]
    public function test_a_text_type_is_in_the_text_category(string $type): void
    {
        $this->assertSame('text', ColumnType::category($type));
    }

    public static function textTypes(): array
    {
        return array_combine($types = ['varchar', 'text', 'nvarchar', 'bpchar', 'citext', 'enum'], array_map(fn (string $type): array => [$type], $types));
    }

    public function test_only_true_false_one_and_zero_match_a_boolean_on_every_database(): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertTrue($valueFor('boolean', 'TRUE'));
        $this->assertFalse($valueFor('boolean', '0'));
    }

    /**
     * Postgres and SQL Server have a boolean type, MySQL and SQLite a tinyint: "yes" finds nothing on either.
     */
    #[DataProvider('otherBooleanWords')]
    public function test_other_boolean_words_match_neither_a_boolean_nor_an_integer(string $word): void
    {
        $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

        $this->assertNull($valueFor('boolean', $word));
        $this->assertNull($valueFor('integer', $word));
    }

    public static function otherBooleanWords(): array
    {
        return array_combine($words = ['yes', 'no', 'on', 'off'], array_map(fn (string $word): array => [$word], $words));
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

    public function test_a_boolean_for_a_column_whose_type_cant_be_read_is_compared_as_it_is_on_postgres(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $this->assertSame(['select * from "exact_matches" where "meta" = ?', [true]], $this->match('meta', true));
        });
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
        $this->assertNull(ColumnType::of($this->matchesQuery(), 'exact_matches_created_later.day'));

        Schema::create('exact_matches_created_later', fn ($table) => $table->date('day'));

        $this->assertSame('date', ColumnType::of($this->matchesQuery(), 'exact_matches_created_later.day'));
    }

    public function test_a_date_or_time_out_of_range_matches_nothing(): void
    {
        Schema::table('exact_matches', fn ($table) => $table->time('opens_at')->nullable());

        $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match('day', '2026-13-01'));
        $this->assertSame(['select * from "exact_matches" where 1 = 0', []], $this->match('opens_at', '25:00'));
    }

    #[DataProvider('columnsWithoutType')]
    public function test_a_json_path_an_expression_or_an_alias_has_no_type(string $column): void
    {
        $this->assertNull(ColumnType::of($this->matchesQuery(), $column));
    }

    public static function columnsWithoutType(): array
    {
        return [
            'a json path' => ['meta->price'],
            'an expression' => ['lower(code)'],
            'an alias' => ['code as c'],
        ];
    }
}
