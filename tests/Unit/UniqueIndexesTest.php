<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\UniqueIndexes;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Schema\SQLiteBuilder;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

test('it lists the primary key and unique indexes but not plain ones', function () {
    Schema::table('posts', function ($table) {
        $table->unique(['slug', 'title']);
        $table->index('is_admin');
    });

    $indexes = UniqueIndexes::for(new Post);

    expect($indexes->getColumns())->toEqualCanonicalizing([['id'], ['slug', 'title']]);
    expect($indexes->hasExpressionIndex())->toBeFalse();
});

test('a partial unique index is left out', function () {
    DB::statement('create unique index posts_slug_unique on posts (slug) where slug is not null');

    expect(UniqueIndexes::for(new Post)->getColumns())->toBe([['id']]);
});

test('a partial unique index is left out whatever the case of its name', function () {
    DB::statement('create unique index Posts_Slug_Unique on posts (slug) where slug is not null');

    expect(UniqueIndexes::for(new Post)->getColumns())->toBe([['id']]);
});

test('a unique index on an expression is only flagged', function () {
    DB::statement('create unique index posts_title_lower_unique on posts (lower(title))');

    $indexes = UniqueIndexes::for(new Post);

    expect($indexes->getColumns())->toBe([['id']]);
    expect($indexes->hasExpressionIndex())->toBeTrue();
});

test('on postgres partial and expression indexes are read from pg index', function () {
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

    $indexes = UniqueIndexes::for(postOn('pgsql_like', $connection));

    expect($indexes->getColumns())->toBe([['id']]);
    expect($indexes->hasExpressionIndex())->toBeTrue();

    foreach ($connection->asked as [$query, $bindings]) {
        $this->assertStringContainsString('from pg_index i', $query);
        expect($bindings[1])->toBe('posts');
    }

    expect(array_map(fn (array $asked) => (str_contains($asked[0], 'indpred') ? 'indpred:' : 'indexprs:').$asked[1][0], $connection->asked))->toEqualCanonicalizing(['indpred:primary', 'indpred:posts_slug_unique', 'indpred:posts_title_unique', 'indexprs:primary', 'indexprs:posts_title_unique']);
});

test('on mysql an expression lookup that fails counts as none', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    // MariaDB has no expression column in information_schema.statistics: here, SQLite has no such table at all.
    $connection = new SQLiteConnection(DB::connection()->getPdo(), ':memory:', '', ['driver' => 'mysql', 'name' => 'mysql_like']);

    $indexes = UniqueIndexes::for(postOn('mysql_like', $connection));

    expect($indexes->getColumns())->toEqualCanonicalizing([['id'], ['slug']]);
    expect($indexes->hasExpressionIndex())->toBeFalse();
});

test('on postgres the table is looked up with the connection prefix', function () {
    Schema::create('x_posts', function ($table) {
        $table->id();
        $table->string('slug')->unique();
    });

    $connection = new class(DB::connection()->getPdo(), ':memory:', 'x_', ['driver' => 'pgsql', 'name' => 'pgsql_prefixed']) extends SQLiteConnection
    {
        /** @var array<int, array> */
        public array $bindings = [];

        public function scalar($query, $bindings = [], $useReadPdo = true)
        {
            $this->bindings[] = $bindings;

            return false;
        }
    };

    $indexes = UniqueIndexes::for(postOn('pgsql_prefixed', $connection));

    expect($indexes->getColumns())->toEqualCanonicalizing([['id'], ['slug']]);
    expect($connection->bindings)->not->toBeEmpty();

    foreach ($connection->bindings as $bindings) {
        expect($bindings[1])->toBe('x_posts');
    }
});

test('on mysql an expression index is read from information schema', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    $connection = new class(DB::connection()->getPdo(), ':memory:', '', ['driver' => 'mysql', 'name' => 'mysql_expression']) extends SQLiteConnection
    {
        public function scalar($query, $bindings = [], $useReadPdo = true)
        {
            return str_contains($query, 'from information_schema.statistics') && $bindings === ['posts', 'posts_slug_unique'] ? 1 : 0;
        }
    };

    $indexes = UniqueIndexes::for(postOn('mysql_expression', $connection));

    expect($indexes->getColumns())->toBe([['id']]);
    expect($indexes->hasExpressionIndex())->toBeTrue();
});

test('an index the schema reports without columns is only flagged', function () {
    // SQL Server, for one, has no expression lookup here: an index without columns is all there is to go on.
    $connection = new class(DB::connection()->getPdo(), ':memory:', '', ['driver' => 'sqlsrv', 'name' => 'sqlsrv_like']) extends SQLiteConnection
    {
        public function getSchemaBuilder()
        {
            return new class($this) extends SQLiteBuilder
            {
                public function getIndexes($table)
                {
                    return [
                        ['name' => 'primary', 'columns' => ['id'], 'type' => null, 'unique' => true, 'primary' => true],
                        ['name' => 'posts_title_lower_unique', 'columns' => [], 'type' => null, 'unique' => true, 'primary' => false],
                    ];
                }
            };
        }
    };

    $indexes = UniqueIndexes::for(postOn('sqlsrv_like', $connection));

    expect($indexes->getColumns())->toBe([['id']]);
    expect($indexes->hasExpressionIndex())->toBeTrue();
});

/**
 * A post read through $connection, registered as $name: the test's SQLite database, under another driver.
 */
function postOn(string $name, SQLiteConnection $connection): Post
{
    config(["database.connections.{$name}" => ['driver' => $connection->getDriverName(), 'database' => ':memory:', 'prefix' => '']]);
    DB::extend($name, fn () => $connection);

    return (new Post)->setConnection($name);
}
