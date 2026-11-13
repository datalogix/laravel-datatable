<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * upsert(fast: true) writes each chunk's valid rows in one statement, refusing what a row-by-row upsert
 * refuses, and falls back to one row at a time when the batch can't go as one.
 */
class DataTableFastUpsertBatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('posts', fn ($table) => $table->unique('slug'));
    }

    public function test_a_chunk_is_written_in_one_statement_for_its_updates_and_one_for_its_new_rows(): void
    {
        Post::create(['title' => 'Old', 'slug' => 'a']);

        DB::enableQueryLog();

        $result = $this->import([
            ['Title' => 'A, edited', 'Slug' => 'a'],
            ['Title' => 'B', 'Slug' => 'b'],
            ['Title' => 'C', 'Slug' => 'c'],
        ]);

        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_starts_with(strtolower($sql), 'insert'));

        $this->assertCount(2, $writes);
        $this->assertSame([1, 2, 0], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame(['A, edited', 'B', 'C'], Post::orderBy('slug')->pluck('title')->all());
    }

    public function test_a_key_of_a_record_outside_the_table_is_refused_and_the_rest_still_goes_in(): void
    {
        Post::create(['title' => 'Hidden', 'slug' => 'hidden']);
        $errors = [];

        $result = $this->import(
            [['Title' => 'Overwritten', 'Slug' => 'hidden'], ['Title' => 'New', 'Slug' => 'new']],
            fn ($query) => $query->where('title', '!=', 'Hidden'),
            function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->rowNumber;
            },
        );

        $this->assertSame([0, 1, 1], [$result->updated, $result->created, $result->errorCount]);
        $this->assertSame([2], $errors);
        $this->assertSame('Hidden', Post::where('slug', 'hidden')->value('title'));
    }

    public function test_a_key_twice_in_a_chunk_is_written_row_by_row(): void
    {
        $result = $this->import([
            ['Title' => 'First', 'Slug' => 'same'],
            ['Title' => 'Second', 'Slug' => 'same'],
        ]);

        $this->assertSame(0, $result->errorCount);
        $this->assertSame(['Second'], Post::pluck('title')->all());
    }

    public function test_errors_reach_the_report_in_file_order(): void
    {
        Post::create(['title' => 'Hidden', 'slug' => 'hidden']);
        $errors = [];

        $this->import(
            [
                ['Title' => 'Overwritten', 'Slug' => 'hidden'],
                ['Title' => '', 'Slug' => 'invalid'],
                ['Title' => 'Fine', 'Slug' => 'fine'],
            ],
            fn ($query) => $query->where('title', '!=', 'Hidden'),
            function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->rowNumber;
            },
        );

        $this->assertSame([2, 3], $errors);
    }

    public function test_rows_given_other_columns_by_fill_using_are_written_row_by_row(): void
    {
        $result = $this->import(
            [['Title' => 'Plain', 'Slug' => 'plain'], ['Title' => 'Special', 'Slug' => 'special']],
            fill: fn (array $row) => $row['slug'] === 'special' ? [...$row, 'is_admin' => true] : $row,
        );

        $this->assertSame([2, 0], [$result->created, $result->errorCount]);
        $this->assertSame(['plain', 'special'], Post::orderBy('slug')->pluck('slug')->all());
    }

    public function test_a_batch_the_database_refuses_is_retried_row_by_row_so_each_row_fails_alone(): void
    {
        $result = $this->import(
            [['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']],
            fill: fn (array $row) => [...$row, 'no_such_column' => 1],
        );

        $this->assertSame([0, 2], [$result->created, $result->errorCount]);
    }

    public function test_rows_missing_the_upsert_key_are_left_to_the_row_by_row_errors(): void
    {
        $result = $this->import(
            [['Title' => 'A', 'Slug' => 'a']],
            fill: fn (array $row) => array_diff_key($row, ['slug' => true]),
        );

        $this->assertSame(1, $result->errorCount);
    }

    public function test_a_fill_using_that_throws_fails_its_row_only(): void
    {
        $result = $this->import(
            [['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Good', 'Slug' => 'good']],
            fill: fn (array $row) => $row['slug'] === 'bad' ? throw new \RuntimeException('nope') : $row,
        );

        $this->assertSame([1, 1], [$result->created, $result->errorCount]);
    }

    public function test_a_row_without_an_id_falling_back_row_by_row_is_still_inserted_fast(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config
                ->upsert(['id'], fast: true)
                ->fillUsing(fn (array $row) => $row['title'] === 'Odd' ? [...$row, 'is_admin' => true] : $row));
        $config = $builder->importConfiguration();

        $result = (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['ID', 'Title'], [['ID' => '', 'Title' => 'Even'], ['ID' => '', 'Title' => 'Odd']]),
            new ColumnMapping(['ID' => 'id', 'Title' => 'title'], array_keys($config->fields())),
        );

        $this->assertSame([2, 0], [$result->created, $result->errorCount]);
        $this->assertSame(['Even', 'Odd'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_row_whose_key_fails_is_reported_once_when_the_chunk_falls_back_row_by_row(): void
    {
        $errors = [];

        $result = $this->import(
            [
                ['Title' => 'Bad', 'Slug' => 'bad'],
                ['Title' => 'First', 'Slug' => 'same'],
                ['Title' => 'Second', 'Slug' => 'same'],
            ],
            onRowError: function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->rowNumber;
            },
            model: PostWithStrictSlug::class,
        );

        $this->assertSame([2], $errors);
        $this->assertSame([1, 1], [$result->created, $result->errorCount]);
        $this->assertSame(['Second'], Post::pluck('title')->all());
    }

    public function test_a_fast_insert_fills_the_models_unique_ids(): void
    {
        Schema::table('posts', fn ($table) => $table->uuid('uuid')->nullable());

        $result = $this->import([['Title' => 'A', 'Slug' => 'a']], model: PostWithUuid::class);

        $this->assertSame([1, 0], [$result->created, $result->errorCount]);
        $this->assertTrue(Str::isUuid(Post::where('slug', 'a')->value('uuid')));
    }

    public function test_a_fast_upsert_row_the_model_refuses_to_fill_fails_on_its_own(): void
    {
        $errors = [];

        $result = $this->import(
            [['Title' => 'Refused', 'Slug' => 'refused'], ['Title' => 'Fine', 'Slug' => 'fine']],
            onRowError: function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->rowNumber;
            },
            model: PostRefusingTitle::class,
        );

        $this->assertSame([1, 1], [$result->created, $result->errorCount]);
        $this->assertSame([2], $errors);
        $this->assertSame(['fine'], Post::pluck('slug')->all());
    }

    /**
     * @param  class-string<Post>  $model
     */
    protected function import(array $rows, ?\Closure $scope = null, ?\Closure $onRowError = null, ?\Closure $fill = null, string $model = Post::class): ImportResult
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for($model)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config
                ->field('title', fn ($field) => $field->required())
                ->upsert(['slug'], fast: true)
                ->fillUsing($fill ?? fn (array $row) => $row));

        if ($scope) {
            $builder->modifyQueryUsing($scope);
        }

        $config = $builder->importConfiguration();

        return (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug'], $rows),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields())),
            onRowError: $onRowError,
        );
    }
}

class PostWithStrictSlug extends Post
{
    protected $table = 'posts';

    public function setSlugAttribute(?string $value): void
    {
        if ($value === 'bad') {
            throw new \RuntimeException('This slug is not allowed.');
        }

        $this->attributes['slug'] = $value;
    }
}

class PostWithUuid extends Post
{
    use HasUuids;

    protected $table = 'posts';

    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}

class PostRefusingTitle extends Post
{
    protected $table = 'posts';

    public function fill(array $attributes)
    {
        if (($attributes['title'] ?? null) === 'Refused') {
            throw new MassAssignmentException('This title is not allowed.');
        }

        return parent::fill($attributes);
    }
}
