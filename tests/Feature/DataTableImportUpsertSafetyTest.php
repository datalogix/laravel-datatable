<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;

/**
 * What an upsert writes, and over what: never a record it can't tell is the row's own.
 */
class DataTableImportUpsertSafetyTest extends TestCase
{
    public function test_a_blank_upsert_key_creates_a_record_instead_of_updating_one_without_a_key(): void
    {
        Post::forceCreate(['title' => 'No slug', 'slug' => null]);

        $result = $this->import([['Title' => 'New', 'Slug' => '']]);

        $this->assertSame([1, 0, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['No slug', 'New'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_blank_upsert_key_creates_a_record_in_a_fast_upsert_too(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
        Post::forceCreate(['title' => 'No slug', 'slug' => null]);

        $result = $this->import([['Title' => 'New', 'Slug' => ''], ['Title' => 'Other', 'Slug' => 'other']], fast: true);

        $this->assertSame([2, 0, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['No slug', 'New', 'Other'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_cast_that_throws_fails_its_row_only(): void
    {
        $errors = [];

        $result = $this->import(
            [['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Good', 'Slug' => 'good']],
            field: fn ($field) => $field->castUsing(fn ($value) => $value === 'Bad' ? throw new RuntimeException('Not a title') : $value),
            onRowError: function (ImportRowError $error) use (&$errors) {
                $errors[] = [$error->rowNumber, $error->messages[0]];
            },
        );

        $this->assertSame([1, 1], [$result->created, $result->errorCount]);
        $this->assertSame([[2, 'This row could not be saved: Not a title']], $errors);
    }

    public function test_a_value_fill_using_changes_for_a_field_of_the_file_is_filled_like_the_files_own(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config
                ->field('title')
                ->field('is_admin')
                ->fillUsing(fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row)));
        $config = $builder->importConfiguration();

        (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Admin'], [['Title' => ' Hello ', 'Admin' => '1 ']]),
            new ColumnMapping(['Title' => 'title', 'Admin' => 'is_admin'], array_keys($config->fields())),
        );

        $this->assertSame('Hello', Post::sole()->title);
        $this->assertFalse((bool) Post::sole()->is_admin);
    }

    public function test_a_value_fill_using_adds_is_forced(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config
                ->field('title')
                ->fillUsing(fn (array $row) => [...$row, 'is_admin' => true]));
        $config = $builder->importConfiguration();

        (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title'], [['Title' => 'Hello']]),
            new ColumnMapping(['Title' => 'title'], array_keys($config->fields())),
        );

        $this->assertTrue((bool) Post::sole()->is_admin);
    }

    public function test_a_blank_primary_key_fill_using_keeps_is_left_out_of_a_fast_insert(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config
                ->field('title')
                ->upsert(['id'], fast: true)
                ->fillUsing(fn (array $row) => [...$row, 'id' => null]));
        $config = $builder->importConfiguration();

        DB::enableQueryLog();

        $result = (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title'], [['Title' => 'A'], ['Title' => 'B']]),
            new ColumnMapping(['Title' => 'title'], array_keys($config->fields())),
        );

        $inserts = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_starts_with(strtolower($sql), 'insert'));

        $this->assertSame([2, 0], [$result->created, $result->errorCount]);
        $this->assertCount(1, $inserts);
        $this->assertStringNotContainsString('"id"', $inserts->first());
    }

    public function test_an_upsert_key_is_looked_up_and_written_as_the_model_stores_it(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        $model = new class extends Post
        {
            protected $table = 'posts';

            protected function slug(): Attribute
            {
                return Attribute::set(fn (?string $value) => $value === null ? null : strtolower($value));
            }
        };

        $model::query()->forceCreate(['title' => 'Old', 'slug' => 'old']);

        foreach ([false, true] as $fast) {
            $builder = DataTableBuilder::make(name: 'posts')
                ->for($model::class)
                ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug'], fast: $fast));
            $config = $builder->importConfiguration();

            $result = (new DataTableImporter)->run(
                $builder,
                $config,
                new ArrayImportReader(['Title', 'Slug'], [['Title' => $fast ? 'Fast' : 'Slow', 'Slug' => 'OLD'], ['Title' => 'New', 'Slug' => $fast ? 'NEW-FAST' : 'NEW']]),
                new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields())),
            );

            $this->assertSame([1, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        }

        $this->assertSame(['old' => 'Fast', 'new' => 'New', 'new-fast' => 'New'], Post::orderBy('id')->pluck('title', 'slug')->all());
    }

    public function test_a_unique_index_on_an_expression_is_never_compared_through_a_query_without_a_where(): void
    {
        DB::statement('create unique index posts_title_lower_unique on posts (lower(title))');
        Schema::table('posts', fn ($table) => $table->unique('slug'));
        Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

        DB::enableQueryLog();

        $result = $this->import([['Title' => 'Edited', 'Slug' => 'old'], ['Title' => 'New', 'Slug' => 'new']], fast: true);

        $unbounded = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn ($sql) => str_starts_with(strtolower($sql), 'select') && str_contains($sql, '"posts"') && ! str_contains(strtolower($sql), 'where'));

        $this->assertSame([1, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertCount(0, $unbounded);
    }

    public function test_a_fast_upsert_writes_only_what_the_model_lets_be_filled(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
        Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title')->field('slug')->field('is_admin')->upsert(['slug'], fast: true));
        $config = $builder->importConfiguration();

        (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug', 'Admin'], [['Title' => 'Old, edited', 'Slug' => 'old', 'Admin' => '1'], ['Title' => 'New', 'Slug' => 'new', 'Admin' => '1']]),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug', 'Admin' => 'is_admin'], array_keys($config->fields())),
        );

        $this->assertSame(['Old, edited', 'New'], Post::orderBy('id')->pluck('title')->all());
        $this->assertSame([0, 0], Post::orderBy('id')->pluck('is_admin')->map(fn ($value) => (int) $value)->all());
    }

    public function test_a_fast_upsert_writes_through_the_model_mutators(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
        Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

        $model = new class extends Post
        {
            protected $table = 'posts';

            protected function title(): Attribute
            {
                return Attribute::set(fn (string $value) => strtoupper($value));
            }
        };

        $builder = DataTableBuilder::make(name: 'posts')
            ->for($model::class)
            ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug'], fast: true));
        $config = $builder->importConfiguration();

        (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug'], [['Title' => 'edited', 'Slug' => 'old'], ['Title' => 'new', 'Slug' => 'new']]),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields())),
        );

        $this->assertSame(['EDITED', 'NEW'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_fast_upsert_finds_its_keys_when_the_table_query_selects_other_columns(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
        Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

        $result = $this->import([['Title' => 'Edited', 'Slug' => 'old']], fast: true, scope: fn ($query) => $query->select('id', 'title'));

        $this->assertSame([0, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame('Edited', Post::sole()->title);
    }

    public function test_a_key_held_by_a_record_a_global_scope_hides_is_refused_as_existing_elsewhere(): void
    {
        Post::forceCreate(['title' => 'Hidden', 'slug' => 'hidden']);

        $model = new class extends Post
        {
            protected $table = 'posts';

            protected static function booted(): void
            {
                self::addGlobalScope('visible', fn ($query) => $query->where('title', '!=', 'Hidden'));
            }
        };

        $builder = DataTableBuilder::make(name: 'posts')
            ->for($model::class)
            ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug']));
        $config = $builder->importConfiguration();
        $errors = [];

        (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug'], [['Title' => 'Mine', 'Slug' => 'hidden']]),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields())),
            onRowError: function (ImportRowError $error) use (&$errors) {
                $errors[] = $error->messages[0];
            },
        );

        $this->assertStringContainsString('already exists outside of this data table', $errors[0]);
        $this->assertSame(['Hidden'], Post::pluck('title')->all());
    }

    public function test_a_fast_upsert_row_sharing_another_unique_value_with_another_record_is_not_upserted(): void
    {
        Schema::table('posts', function ($table) {
            $table->string('code')->nullable()->unique();
            $table->unique('slug');
        });

        Post::forceCreate(['title' => 'Mine', 'slug' => 'mine', 'code' => 'c1']);
        Post::forceCreate(['title' => 'Theirs', 'slug' => 'theirs', 'code' => 'c2']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title')->field('slug')->field('code')->upsert(['code'], fast: true)->fillUsing(fn (array $row) => $row));
        $config = $builder->importConfiguration();

        DB::enableQueryLog();

        $result = (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Slug', 'Code'], [['Title' => 'Taken over', 'Slug' => 'theirs', 'Code' => 'c1']]),
            new ColumnMapping(['Title' => 'title', 'Slug' => 'slug', 'Code' => 'code'], array_keys($config->fields())),
        );

        $upserts = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains(strtolower($sql), 'on conflict'));

        $this->assertCount(0, $upserts);
        $this->assertSame([0, 0, 1], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['Mine', 'Theirs'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_fast_upsert_refuses_a_partial_unique_index(): void
    {
        DB::statement('create unique index posts_slug_unique on posts (slug) where slug is not null');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('a partial one');

        $this->import([['Title' => 'A', 'Slug' => 'a']], fast: true);
    }

    protected function import(array $rows, bool $fast = false, ?\Closure $field = null, ?\Closure $onRowError = null, ?\Closure $scope = null): ImportResult
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title', $field)->field('slug')->upsert(['slug'], fast: $fast));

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
