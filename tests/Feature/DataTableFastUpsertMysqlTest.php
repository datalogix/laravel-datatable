<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Import\UniqueIndexes;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * On MySQL, ON DUPLICATE KEY UPDATE updates whichever record a row collides with on any unique index, so a fast
 * upsert leaves a row whose other unique value belongs to another record to save(). These run on the test's
 * SQLite database through a connection that reports the mysql driver. SQLite's ON CONFLICT fails such a row's
 * statement instead, and the row-by-row fallback then gives the same result either way: what tells the
 * protection apart is which statements were attempted, seen through beforeExecuting() (a statement that fails
 * never reaches the query log).
 */
class DataTableFastUpsertMysqlTest extends TestCase
{
    /**
     * @var array<int, string>
     */
    protected array $statements = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.mysql_like' => ['driver' => 'mysql', 'database' => ':memory:', 'prefix' => '']]);

        DB::extend('mysql_like', fn (array $config, string $name) => new SQLiteConnection(
            DB::connection()->getPdo(),
            ':memory:',
            '',
            ['driver' => 'mysql', 'name' => $name],
        ));

        DB::connection('mysql_like')->beforeExecuting(function (string $query) {
            $this->statements[] = strtolower($query);
        });
    }

    public function test_on_mysql_a_row_whose_other_unique_value_belongs_to_another_record_is_left_to_save(): void
    {
        Schema::table('posts', function ($table) {
            $table->unique('slug');
            $table->unique('title');
        });

        Post::create(['title' => 'Taken', 'slug' => 'other']);
        Post::create(['title' => 'Mine', 'slug' => 'mine']);
        $errors = [];

        $result = $this->import(
            [['Title' => 'Taken', 'Slug' => 'mine'], ['Title' => 'New', 'Slug' => 'new']],
            function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->rowNumber;
            },
        );

        $this->assertSame([], $this->upsertStatements());
        $this->assertSame([0, 1, 1], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame([2], $errors);
        $this->assertSame(['mine' => 'Mine', 'new' => 'New', 'other' => 'Taken'], Post::orderBy('slug')->pluck('title', 'slug')->all());
    }

    public function test_on_mysql_rows_without_another_unique_collision_are_upserted_in_one_statement(): void
    {
        Schema::table('posts', function ($table) {
            $table->unique('slug');
            $table->unique('title');
        });

        Post::create(['title' => 'Old', 'slug' => 'a']);

        $result = $this->import([['Title' => 'A, edited', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']]);

        $this->assertCount(1, $this->upsertStatements());
        $this->assertSame([1, 1, 0], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame(['A, edited', 'B'], Post::orderBy('slug')->pluck('title')->all());
    }

    public function test_on_mysql_a_record_the_database_matched_by_collation_sends_every_row_to_save(): void
    {
        // Accent insensitive, as MySQL's default collations are: "José" and "Jose" are the same title.
        DB::connection()->getPdo()->sqliteCreateCollation('ai', fn (string $a, string $b) => strcmp(Str::ascii($a), Str::ascii($b)));

        Schema::drop('posts');
        DB::statement('create table posts (id integer primary key autoincrement not null, title text collate ai not null unique, slug varchar unique, is_admin tinyint(1) not null default 0, created_at datetime, updated_at datetime)');

        Post::create(['title' => 'Jose', 'slug' => 'other']);
        Post::create(['title' => 'Mine', 'slug' => 'mine']);
        Post::create(['title' => 'Kept', 'slug' => 'kept']);

        $result = $this->import([['Title' => 'José', 'Slug' => 'mine'], ['Title' => 'Kept, edited', 'Slug' => 'kept']]);

        $this->assertSame([], $this->upsertStatements());
        $this->assertSame([1, 0, 1], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame(['kept' => 'Kept, edited', 'mine' => 'Mine', 'other' => 'Jose'], Post::orderBy('slug')->pluck('title', 'slug')->all());
    }

    public function test_on_mysql_an_expression_unique_index_leaves_every_update_to_save(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        Post::create(['title' => 'Old', 'slug' => 'a']);

        $result = $this->import([['Title' => 'A, edited', 'Slug' => 'a']], importer: new ImporterWithExpressionIndex);

        $this->assertSame([], $this->upsertStatements());
        $this->assertSame([1, 0, 0], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame('A, edited', Post::where('slug', 'a')->value('title'));
    }

    /**
     * The statements attempted that write with ON CONFLICT: SQLite's grammar compiles MySQL's upsert that way here.
     *
     * @return array<int, string>
     */
    protected function upsertStatements(): array
    {
        return array_values(array_filter($this->statements, fn (string $query) => str_contains($query, 'on conflict')));
    }

    protected function import(array $rows, ?\Closure $onRowError = null, ?DataTableImporter $importer = null): ImportResult
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(PostOnMysqlLike::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config
                ->field('title', fn ($field) => $field->required())
                ->upsert(['slug'], fast: true));

        $config = $builder->importConfiguration();

        return ($importer ?? new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug'], $rows),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields())),
            onRowError: $onRowError,
        );
    }
}

class PostOnMysqlLike extends Post
{
    protected $connection = 'mysql_like';

    protected $table = 'posts';
}

/**
 * Sees a unique index on an expression (lower(slug)...) next to the slug's own: MySQL's information_schema, which
 * tells them apart, isn't there on SQLite.
 */
class ImporterWithExpressionIndex extends DataTableImporter
{
    protected function assertUpsertKeysHaveAUniqueConstraint(Model $model, array $upsertKeys): void
    {
        $this->uniqueIndexes = new UniqueIndexes([['id'], ['slug']], true);

        parent::assertUpsertKeysHaveAUniqueConstraint($model, $upsertKeys);
    }
}
