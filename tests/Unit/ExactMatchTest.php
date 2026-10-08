<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

class ExactMatchTest extends TestCase
{
    public function test_it_is_a_plain_where_on_other_databases(): void
    {
        $query = Post::query();

        ExactMatch::apply($query, 'title', 'abc');

        $this->assertSame('select * from "posts" where "title" = ?', $query->toSql());
        $this->assertSame(['abc'], $query->getBindings());
    }

    public function test_postgres_reads_the_column_as_text_for_a_word(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $query = Post::query();

            ExactMatch::apply($query, 'title', 'abc');

            $this->assertStringEndsWith('where "title"::text = ?', $query->toSql());
            $this->assertSame(['abc'], $query->getBindings());
        });
    }

    public function test_postgres_matches_a_number_by_value_on_a_numeric_column_only(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $query = Post::query();

            ExactMatch::apply($query, 'price', '10');

            $sql = $query->toSql();
            $this->assertStringContainsString('("price"::text = ? or case when pg_typeof("price") in (', $sql);
            $this->assertStringContainsString('then "price"::text::numeric = ?::numeric else false end', $sql);
            $this->assertSame(['10', '10'], $query->getBindings());
        });
    }

    public function test_postgres_matches_yes_no_words_on_a_boolean_column(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $query = Post::query();

            ExactMatch::apply($query, 'active', '1');

            $this->assertStringContainsString("case when pg_typeof(\"active\") = 'boolean'::regtype then \"active\"::text = ? else false end", $query->toSql());
            $this->assertSame(['1', '1', 'true'], $query->getBindings());
        });
    }

    public function test_sql_server_reads_the_column_as_text(): void
    {
        $this->withQueryGrammar(SqlServerGrammar::class, function () {
            $query = Post::query();

            ExactMatch::apply($query, 'id', 'abc');

            $this->assertStringEndsWith('where cast([id] as nvarchar(max)) = ?', $query->toSql());
            $this->assertSame(['abc'], $query->getBindings());
        });
    }

    public function test_a_select_option_is_matched_as_the_column_value_one_or_several(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $filter = SelectFilter::make('active')->options(['1' => 'Yes', '0' => 'No']);

            $single = Post::query();
            $filter->apply($single, DataTableState::fromArray(['filters' => ['active' => '1']]));

            $this->assertStringEndsWith('where "active" = ?', $single->toSql());

            $several = Post::query();
            $filter->multiple()->apply($several, DataTableState::fromArray(['filters' => ['active' => ['1', '0']]]));

            $this->assertStringEndsWith('where "active" in (?, ?)', $several->toSql());
        });
    }
}
