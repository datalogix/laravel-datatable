<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Import\SaveErrors;
use Datalogix\DataTable\Import\UniqueIndexes;
use Datalogix\DataTable\Import\Writers\FastUpsertWriter;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(TestCase::class);

beforeEach(function () {
    $this->statements = [];
    useDriver('mysql');
});

/**
 * Points the mysql_like connection at the test's SQLite database, reporting $driver.
 */
function useDriver(string $driver): void
{
    DB::purge('mysql_like');

    config(['database.connections.mysql_like' => ['driver' => $driver, 'database' => ':memory:', 'prefix' => '']]);

    DB::extend('mysql_like', fn (array $config, string $name) => new SQLiteConnection(
        DB::connection()->getPdo(),
        ':memory:',
        '',
        ['driver' => $driver, 'name' => $name],
    ));

    DB::connection('mysql_like')->beforeExecuting(function (string $query) {
        test()->target->statements[] = strtolower($query);
    });
}

test('on mysql a row whose other unique value belongs to another record is left to save', function (string $driver) {
    useDriver($driver);

    Schema::table('posts', function ($table) {
        $table->unique('slug');
        $table->unique('title');
    });

    Post::create(['title' => 'Taken', 'slug' => 'other']);
    Post::create(['title' => 'Mine', 'slug' => 'mine']);
    $errors = [];

    $result = fastUpsertMysqlImport([['Title' => 'Taken', 'Slug' => 'mine'], ['Title' => 'New', 'Slug' => 'new']], function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    });

    expect(upsertStatements())->toBe([]);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([0, 1, 1]);
    expect($errors)->toBe([2]);
    expect(Post::orderBy('slug')->pluck('title', 'slug')->all())->toBe(['mine' => 'Mine', 'new' => 'New', 'other' => 'Taken']);
})->with('mysqlDrivers');

dataset('mysqlDrivers', fn () => ['mysql' => ['mysql'], 'mariadb' => ['mariadb']]);

test('on mysql rows without another unique collision are upserted in one statement', function () {
    Schema::table('posts', function ($table) {
        $table->unique('slug');
        $table->unique('title');
    });

    Post::create(['title' => 'Old', 'slug' => 'a']);

    $result = fastUpsertMysqlImport([['Title' => 'A, edited', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']]);

    expect(upsertStatements())->toHaveCount(1);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 1, 0]);
    expect(Post::orderBy('slug')->pluck('title')->all())->toBe(['A, edited', 'B']);
});

test('on mysql a record the database matched by collation sends every row to save', function () {
    // Accent insensitive, as MySQL's default collations are: "José" and "Jose" are the same title.
    DB::connection()->getPdo()->sqliteCreateCollation('ai', fn (string $a, string $b) => strcmp(Str::ascii($a), Str::ascii($b)));

    Schema::drop('posts');
    DB::statement('create table posts (id integer primary key autoincrement not null, title text collate ai not null unique, slug varchar unique, is_admin tinyint(1) not null default 0, created_at datetime, updated_at datetime)');

    Post::create(['title' => 'Jose', 'slug' => 'other']);
    Post::create(['title' => 'Mine', 'slug' => 'mine']);
    Post::create(['title' => 'Kept', 'slug' => 'kept']);

    $result = fastUpsertMysqlImport([['Title' => 'José', 'Slug' => 'mine'], ['Title' => 'Kept, edited', 'Slug' => 'kept']]);

    expect(upsertStatements())->toBe([]);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 0, 1]);
    expect(Post::orderBy('slug')->pluck('title', 'slug')->all())->toBe(['kept' => 'Kept, edited', 'mine' => 'Mine', 'other' => 'Jose']);
});

test('on mysql an expression unique index leaves every update to save', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    Post::create(['title' => 'Old', 'slug' => 'a']);

    $result = fastUpsertMysqlImport([['Title' => 'A, edited', 'Slug' => 'a']], importer: new ImporterWithExpressionIndex);

    expect(upsertStatements())->toBe([]);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 0, 0]);
    expect(Post::where('slug', 'a')->value('title'))->toBe('A, edited');
});

test('on mysql a blank other unique value does not hold up the batch', function () {
    Schema::table('posts', function ($table) {
        $table->string('code')->nullable()->unique();
        $table->unique('slug');
    });

    Post::create(['title' => 'A', 'slug' => 'a']);
    Post::create(['title' => 'B', 'slug' => 'b']);

    // A blank code is no value: it collides with no record, not even with the others without one.
    $result = fastUpsertMysqlImport([['Title' => 'A, edited', 'Slug' => 'a', 'Code' => '']], withCode: true);

    expect(upsertStatements())->toHaveCount(1);
    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::where('slug', 'a')->value('title'))->toBe('A, edited');
});

test('on mysql an unique index the rows do not fill is not checked', function () {
    Schema::table('posts', function ($table) {
        $table->string('code')->nullable()->unique();
        $table->unique('slug');
    });

    Post::forceCreate(['title' => 'A', 'slug' => 'a', 'code' => 'c1']);
    Post::forceCreate(['title' => 'B', 'slug' => 'b', 'code' => 'c2']);

    $result = fastUpsertMysqlImport([['Title' => 'A, edited', 'Slug' => 'a']]);

    $unbounded = array_filter($this->statements, fn (string $query) => str_starts_with($query, 'select') && str_contains($query, '"code"') && ! str_contains($query, 'where'));

    expect(upsertStatements())->toHaveCount(1);
    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);

    // Looking the code up for no row would read the whole table.
    expect($unbounded)->toBe([]);
});

test('on mysql only the row matching another record case and space insensitively is left to save', function () {
    // Case and trailing space insensitive, as MySQL's default collations are (PAD SPACE).
    DB::connection()->getPdo()->sqliteCreateCollation('ci', fn (string $a, string $b) => strcasecmp(rtrim($a), rtrim($b)));

    Schema::drop('posts');
    DB::statement('create table posts (id integer primary key autoincrement not null, title text collate ci not null unique, slug varchar unique, is_admin tinyint(1) not null default 0, created_at datetime, updated_at datetime)');

    Post::create(['title' => 'Taken', 'slug' => 'other']);
    Post::create(['title' => 'Mine', 'slug' => 'mine']);
    Post::create(['title' => 'Kept', 'slug' => 'kept']);

    $result = fastUpsertMysqlImport([['Title' => 'TAKEN ', 'Slug' => 'mine'], ['Title' => 'Kept, edited', 'Slug' => 'kept']]);

    expect(upsertStatements())->toHaveCount(1);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 0, 1]);
    expect(Post::orderBy('slug')->pluck('title', 'slug')->all())->toBe(['kept' => 'Kept, edited', 'mine' => 'Mine', 'other' => 'Taken']);
});

test('an index named in another case backs the upsert keys', function () {
    Post::create(['title' => 'Old', 'slug' => 'a']);

    $result = fastUpsertMysqlImport([['Title' => 'A, edited', 'Slug' => 'a']], importer: new ImporterWithUpperCaseIndex);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::sole()->title)->toBe('A, edited');
});

/**
 * The statements attempted that write with ON CONFLICT: SQLite's grammar compiles MySQL's upsert that way here.
 *
 * @return array<int, string>
 */
function upsertStatements(): array
{
    return array_values(array_filter(test()->target->statements, fn (string $query) => str_contains($query, 'on conflict')));
}

function fastUpsertMysqlImport(array $rows, ?\Closure $onRowError = null, ?DataTableImporter $importer = null, bool $withCode = false): ImportResult
{
    test()->target->statements = [];

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(PostOnMysqlLike::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->importable(fn ($config) => ($withCode ? $config->field('code') : $config)
            ->field('title', fn ($field) => $field->required())
            ->upsert(['slug'], fast: true));

    $config = $builder->getImportConfiguration();
    $mapping = ['Title' => 'title', 'Slug' => 'slug', ...($withCode ? ['Code' => 'code'] : [])];

    return ($importer ?? new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(array_keys($mapping), $rows),
        new ColumnMapping($mapping, array_keys($config->getFields())),
        onRowError: $onRowError,
    );
}

class PostOnMysqlLike extends Post
{
    protected $connection = 'mysql_like';

    protected $table = 'posts';

    protected $fillable = ['title', 'slug', 'code'];
}

/**
 * Sees a unique index on an expression (lower(slug)...) next to the slug's own: MySQL's information_schema, which
 * tells them apart, isn't there on SQLite.
 */
class ImporterWithExpressionIndex extends DataTableImporter
{
    protected function fastUpsertWriter(Builder $scope, ImportConfiguration $config, SaveErrors $saveErrors): FastUpsertWriter
    {
        return new class($scope, $config, $saveErrors) extends FastUpsertWriter
        {
            protected function readUniqueIndexes(Model $model): UniqueIndexes
            {
                return new UniqueIndexes([['id'], ['slug']], true);
            }
        };
    }
}

/**
 * Sees the slug's unique index as the database may name its column: in another case than the upsert keys.
 */
class ImporterWithUpperCaseIndex extends DataTableImporter
{
    protected function fastUpsertWriter(Builder $scope, ImportConfiguration $config, SaveErrors $saveErrors): FastUpsertWriter
    {
        return new class($scope, $config, $saveErrors) extends FastUpsertWriter
        {
            protected function readUniqueIndexes(Model $model): UniqueIndexes
            {
                return new UniqueIndexes([['id'], ['SLUG']], false);
            }
        };
    }
}
