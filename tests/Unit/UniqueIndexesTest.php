<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\UniqueIndexes;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UniqueIndexesTest extends TestCase
{
    public function test_it_lists_the_primary_key_and_unique_indexes_but_not_plain_ones(): void
    {
        Schema::table('posts', function ($table) {
            $table->unique(['slug', 'title']);
            $table->index('is_admin');
        });

        $indexes = UniqueIndexes::for(new Post);

        $this->assertEqualsCanonicalizing([['id'], ['slug', 'title']], $indexes->columns());
        $this->assertFalse($indexes->hasExpressionIndex());
    }

    public function test_a_partial_unique_index_is_left_out(): void
    {
        DB::statement('create unique index posts_slug_unique on posts (slug) where slug is not null');

        $this->assertSame([['id']], UniqueIndexes::for(new Post)->columns());
    }

    public function test_a_unique_index_on_an_expression_is_only_flagged(): void
    {
        DB::statement('create unique index posts_title_lower_unique on posts (lower(title))');

        $indexes = UniqueIndexes::for(new Post);

        $this->assertSame([['id']], $indexes->columns());
        $this->assertTrue($indexes->hasExpressionIndex());
    }

    public function test_on_postgres_partial_and_expression_indexes_are_read_from_pg_index(): void
    {
        Schema::table('posts', function ($table) {
            $table->unique('slug');
            $table->unique('title');
        });

        // Postgres' answers for the posts table: the slug's index has a where clause, the title's is on lower(title).
        $connection = new class(DB::connection()->getPdo(), ':memory:', '', ['driver' => 'pgsql', 'name' => 'pgsql_like']) extends SQLiteConnection
        {
            /** @var array<int, array{0: string, 1: array}> */
            public array $asked = [];

            public function scalar($query, $bindings = [], $useReadPdo = true)
            {
                $this->asked[] = [$query, $bindings];

                return str_contains($query, 'indpred') ? $bindings[0] === 'posts_slug_unique' : $bindings[0] === 'posts_title_unique';
            }
        };

        $indexes = UniqueIndexes::for($this->postOn('pgsql_like', $connection));

        $this->assertSame([['id']], $indexes->columns());
        $this->assertTrue($indexes->hasExpressionIndex());

        foreach ($connection->asked as [$query, $bindings]) {
            $this->assertStringContainsString('from pg_index i', $query);
            $this->assertSame('posts', $bindings[1]);
        }

        $this->assertEqualsCanonicalizing(
            ['indpred:primary', 'indpred:posts_slug_unique', 'indpred:posts_title_unique', 'indexprs:primary', 'indexprs:posts_title_unique'],
            array_map(fn (array $asked) => (str_contains($asked[0], 'indpred') ? 'indpred:' : 'indexprs:').$asked[1][0], $connection->asked),
        );
    }

    public function test_on_mysql_an_expression_lookup_that_fails_counts_as_none(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        // MariaDB has no expression column in information_schema.statistics: here, SQLite has no such table at all.
        $connection = new SQLiteConnection(DB::connection()->getPdo(), ':memory:', '', ['driver' => 'mysql', 'name' => 'mysql_like']);

        $indexes = UniqueIndexes::for($this->postOn('mysql_like', $connection));

        $this->assertEqualsCanonicalizing([['id'], ['slug']], $indexes->columns());
        $this->assertFalse($indexes->hasExpressionIndex());
    }

    /**
     * A post read through $connection, registered as $name: the test's SQLite database, under another driver.
     */
    protected function postOn(string $name, SQLiteConnection $connection): Post
    {
        config(["database.connections.{$name}" => ['driver' => $connection->getDriverName(), 'database' => ':memory:', 'prefix' => '']]);
        DB::extend($name, fn () => $connection);

        return (new Post)->setConnection($name);
    }
}
