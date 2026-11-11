<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\Readers\ImportReader;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use LogicException;

class DataTableImporterTest extends TestCase
{
    public function test_it_never_persists_fields_that_were_not_registered_as_importable(): void
    {
        Model::preventSilentlyDiscardingAttributes(true);

        try {
            $builder = $this->builder();
            $config = $builder->importConfiguration();

            $mapping = new ColumnMapping(
                ['Name' => 'title', 'Is Admin' => 'is_admin'],
                array_keys($config->fields()),
            );

            $reader = new ArrayImportReader(['Name', 'Is Admin'], [
                ['Name' => 'Hello world', 'Is Admin' => '1'],
            ]);

            $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

            $this->assertSame(1, $result->created);
            $this->assertSame(0, $result->errorCount);

            $post = Post::sole();
            $this->assertSame('Hello world', $post->title);
            $this->assertFalse((bool) $post->is_admin);
        } finally {
            Model::preventSilentlyDiscardingAttributes(false);
        }
    }

    public function test_it_refuses_to_run_when_nothing_is_mapped(): void
    {
        $builder = $this->builder();
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(['Name' => ''], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Name'], [['Name' => 'Hello world']]);

        $this->expectException(LogicException::class);

        (new DataTableImporter)->run($builder, $config, $reader, $mapping);
    }

    public function test_it_refuses_to_run_when_two_columns_target_the_same_field(): void
    {
        $builder = $this->builder();
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['First' => 'title', 'Second' => 'title'],
            array_keys($config->fields()),
        );
        $reader = new ArrayImportReader(['First', 'Second'], [['First' => 'A', 'Second' => 'B']]);

        $this->expectException(LogicException::class);

        (new DataTableImporter)->run($builder, $config, $reader, $mapping);
    }

    public function test_a_failing_row_is_reported_without_aborting_the_rest_of_the_import(): void
    {
        $builder = $this->builder(fn ($field) => $field->required());
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(['Name' => 'title'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Name'], [
            ['Name' => ''],
            ['Name' => 'Valid title'],
        ]);

        $errors = [];
        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: function ($error) use (&$errors) {
            $errors[] = $error;
        });

        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->errorCount);
        $this->assertCount(1, $errors);
        $this->assertSame('Valid title', Post::sole()->title);
    }

    public function test_columns_become_importable_fields_by_default(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable();

        $fields = $builder->importConfiguration()->fields();

        $this->assertSame(['title', 'slug'], array_keys($fields));
        $this->assertSame('Title', $fields['title']->getLabel());
    }

    public function test_columns_added_after_importable_still_become_fields(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable()
            ->column(TextColumn::make('title', 'Título'))
            ->column(TextColumn::make('slug'));

        $config = $builder->importConfiguration();

        $this->assertSame(['title', 'slug'], array_keys($config->fields()));
        $this->assertSame('Título', $config->findField('title')->getLabel());
    }

    public function test_a_field_customized_before_its_column_exists_still_gets_the_column_label(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config
                ->field('title', fn ($field) => $field->required())
                ->field('slug', fn ($field) => $field->label('Endereço'))
                ->field('extra'))
            ->column(TextColumn::make('title', 'Título'))
            ->column(TextColumn::make('slug', 'Slug'));

        $fields = $builder->importConfiguration()->fields();

        // Columns first, in their order, then the field no column has.
        $this->assertSame(['title', 'slug', 'extra'], array_keys($fields));
        $this->assertSame('Título', $fields['title']->getLabel());
        $this->assertTrue($fields['title']->isRequired());
        $this->assertSame('Endereço', $fields['slug']->getLabel());
    }

    public function test_the_default_fields_are_the_same_objects_every_time(): void
    {
        // Looked up once per row and field while importing: built once, not on every lookup.
        $config = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable()
            ->importConfiguration();

        $this->assertSame($config->findField('title'), $config->findField('title'));
    }

    public function test_only_and_except_restrict_the_default_fields(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->except(['slug']));

        $this->assertSame(['title'], array_keys($builder->importConfiguration()->fields()));

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->only(['slug']));

        $this->assertSame(['slug'], array_keys($builder->importConfiguration()->fields()));
    }

    public function test_customizing_a_default_field_preserves_its_column_label(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title', 'Post Title'))
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required()));

        $field = $builder->importConfiguration()->findField('title');

        $this->assertSame('Post Title', $field->getLabel());
        $this->assertTrue($field->isRequired());
    }

    public function test_the_primary_key_column_is_never_offered_as_an_importable_field(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('id'))
            ->column(TextColumn::make('title'))
            ->importable();

        $this->assertSame(['title'], array_keys($builder->importConfiguration()->fields()));
    }

    public function test_the_primary_key_is_excluded_even_when_importable_is_declared_before_for(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->column(TextColumn::make('id'))
            ->column(TextColumn::make('title'))
            ->importable()
            ->for(Post::class);

        $this->assertSame(['title'], array_keys($builder->importConfiguration()->fields()));
    }

    public function test_fast_upsert_accurately_reports_created_versus_updated_rows(): void
    {
        // A real ON CONFLICT/ON DUPLICATE KEY upsert (on every database engine,
        // sqlite included) only fires against a column that has a unique
        // constraint - without it there is nothing for the upsert to conflict on.
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        Post::create(['title' => 'Old Title', 'slug' => 'existing-slug']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug'], fast: true);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title', 'Slug' => 'slug'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title', 'Slug'], [
            ['Title' => 'Updated Title', 'Slug' => 'existing-slug'],
            ['Title' => 'New Title', 'Slug' => 'new-slug'],
        ]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertSame(0, $result->errorCount);

        $this->assertSame('Updated Title', Post::where('slug', 'existing-slug')->value('title'));
        $this->assertSame('New Title', Post::where('slug', 'new-slug')->value('title'));
        $this->assertSame(2, Post::count());
    }

    public function test_fast_upsert_refuses_to_run_without_a_matching_unique_database_constraint(): void
    {
        // No `Schema::table('posts', fn ($table) => $table->unique('slug'))` here on
        // purpose: fast upsert relies on a real ON CONFLICT/ON DUPLICATE KEY target,
        // and without one the database would silently duplicate rows instead of
        // updating them, so this must be rejected up front instead of importing.
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug'], fast: true);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title', 'Slug' => 'slug'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title', 'Slug'], [
            ['Title' => 'New Title', 'Slug' => 'new-slug'],
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Upserting ['.Post::class.'] requires a unique database constraint on [slug], but none was found.');

        try {
            (new DataTableImporter)->run($builder, $config, $reader, $mapping);
        } finally {
            // The failure happens before the import loop starts - nothing is persisted.
            $this->assertSame(0, Post::count());
        }
    }

    public function test_fast_upsert_does_not_accept_a_plain_non_unique_index_as_a_substitute(): void
    {
        // A regular (non-unique) index on the column still shows up in
        // getIndexes(), but it does not guarantee uniqueness and cannot back
        // an ON CONFLICT/ON DUPLICATE KEY target - it must not satisfy the check.
        Schema::table('posts', fn ($table) => $table->index('slug'));

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug'], fast: true);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title', 'Slug' => 'slug'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title', 'Slug'], [
            ['Title' => 'New Title', 'Slug' => 'new-slug'],
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Upserting ['.Post::class.'] requires a unique database constraint on [slug], but none was found.');

        (new DataTableImporter)->run($builder, $config, $reader, $mapping);
    }

    public function test_fast_upsert_accepts_a_composite_unique_constraint_in_any_column_order(): void
    {
        Schema::table('posts', fn ($table) => $table->unique(['is_admin', 'slug']));

        Post::create(['title' => 'Old Title', 'slug' => 'existing-slug', 'is_admin' => false]);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->field('is_admin');
                // Declared in the opposite order of the unique index above, to
                // prove the match is order-insensitive.
                $config->upsert(uniqueBy: ['slug', 'is_admin'], fast: true);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title', 'Slug' => 'slug', 'Is Admin' => 'is_admin'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title', 'Slug', 'Is Admin'], [
            ['Title' => 'Updated Title', 'Slug' => 'existing-slug', 'Is Admin' => '0'],
        ]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(0, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertSame(0, $result->errorCount);
        $this->assertSame('Updated Title', Post::where('slug', 'existing-slug')->value('title'));
    }

    public function test_an_incomplete_upsert_key_after_mapping_is_reported_as_a_row_error_instead_of_a_fatal_exception(): void
    {
        $existing = Post::create(['title' => 'Untouched', 'slug' => 'untouched-slug']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                // Note: no "slug" field is ever mapped below, so the mapped/cast
                // row never contains a "slug" key even though it's the upsert key.
                $config->upsert(uniqueBy: ['slug']);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title'], [
            ['Title' => 'Some Title'],
        ]);

        $errors = [];
        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: function ($error) use (&$errors) {
            $errors[] = $error;
        });

        // The import as a whole completes rather than throwing out of run().
        $this->assertSame(0, $result->created);
        $this->assertSame(0, $result->updated);
        $this->assertSame(1, $result->errorCount);

        $this->assertCount(1, $errors);
        $this->assertSame(
            ['This row could not be saved: The configured upsert key(s) [slug] were not present in this row after column mapping.'],
            $errors[0]->messages,
        );

        // No unrelated existing row was mutated as a side effect.
        $this->assertSame('Untouched', $existing->refresh()->title);
        $this->assertSame(1, Post::count());
    }

    public function test_non_fast_upsert_updates_existing_rows_and_creates_new_ones(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        Post::create(['title' => 'Old Title', 'slug' => 'existing-slug']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug']);
            });
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(
            ['Title' => 'title', 'Slug' => 'slug'],
            array_keys($config->fields()),
        );

        $reader = new ArrayImportReader(['Title', 'Slug'], [
            ['Title' => 'Updated Title', 'Slug' => 'existing-slug'],
            ['Title' => 'New Title', 'Slug' => 'new-slug'],
        ]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertSame(0, $result->errorCount);

        $this->assertSame('Updated Title', Post::where('slug', 'existing-slug')->value('title'));
        $this->assertSame('New Title', Post::where('slug', 'new-slug')->value('title'));
        $this->assertSame(2, Post::count());
    }

    public function test_upsert_updates_a_matching_record_the_table_lists(): void
    {
        Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);

        $result = $this->importIntoAdminPosts([['Title' => 'New', 'Slug' => 'shared']]);

        $this->assertSame(1, $result->updated);
        $this->assertSame(0, $result->errorCount);
        $this->assertSame('New', Post::sole()->title);
    }

    public function test_upsert_never_overwrites_a_matching_record_outside_the_table_scope(): void
    {
        Post::forceCreate(['title' => 'Someone else', 'slug' => 'shared', 'is_admin' => false]);

        $errors = [];
        $result = $this->importIntoAdminPosts([['Title' => 'Hijacked', 'Slug' => 'shared']], onRowError: function ($error) use (&$errors) {
            $errors[] = $error;
        });

        $this->assertSame(0, $result->created + $result->updated);
        $this->assertSame(1, $result->errorCount);
        $this->assertStringContainsString('already exists outside of this data table', $errors[0]->messages[0]);
        $this->assertSame('Someone else', Post::sole()->title);
    }

    public function test_fast_upsert_never_overwrites_a_matching_record_outside_the_table_scope(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        Post::forceCreate(['title' => 'Someone else', 'slug' => 'shared', 'is_admin' => false]);

        $result = $this->importIntoAdminPosts([['Title' => 'Hijacked', 'Slug' => 'shared']], fast: true);

        $this->assertSame(1, $result->errorCount);
        $this->assertSame('Someone else', Post::sole()->title);
    }

    public function test_fast_upsert_updates_a_matching_record_the_table_lists(): void
    {
        Schema::table('posts', fn ($table) => $table->unique('slug'));

        Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);

        $result = $this->importIntoAdminPosts([['Title' => 'New', 'Slug' => 'shared']], fast: true);

        $this->assertSame(1, $result->updated);
        $this->assertSame('New', Post::sole()->title);
    }

    public function test_upsert_lookups_are_qualified_so_a_joined_table_query_is_not_ambiguous(): void
    {
        Schema::create('comments', function ($table) {
            $table->id();
            $table->foreignId('post_id');
            $table->string('slug')->nullable();
        });

        $post = Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);
        DB::table('comments')->insert(['post_id' => $post->id, 'slug' => 'shared']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::query()->select('posts.*')->join('comments', 'comments.post_id', '=', 'posts.id'))
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug']);
            });
        $config = $builder->importConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'shared']]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(1, $result->updated);
        $this->assertSame('New', $post->fresh()->title);
    }

    public function test_fill_using_puts_the_scope_on_created_records_even_when_it_is_not_fillable(): void
    {
        $result = $this->importIntoAdminPosts(
            [['Title' => 'Created', 'Slug' => 'created']],
            fill: fn (array $row) => [...$row, 'is_admin' => true],
        );

        $this->assertSame(1, $result->created);
        $this->assertTrue((bool) Post::sole()->is_admin);
    }

    public function test_fill_using_applies_to_create_only_imports_too(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title')->fillUsing(fn (array $row) => [...$row, 'slug' => 'from-fill', 'is_admin' => true]));
        $config = $builder->importConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Title'], [['Title' => 'Hello']]);

        (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $post = Post::sole();
        $this->assertSame('from-fill', $post->slug);
        $this->assertTrue((bool) $post->is_admin);
    }

    public function test_fill_using_can_supply_part_of_the_upsert_key(): void
    {
        Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::query()->where('is_admin', true))
            ->importable(function ($config) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug', 'is_admin']);
                $config->fillUsing(fn (array $row) => [...$row, 'is_admin' => true]);
            });
        $config = $builder->importConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'shared']]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(1, $result->updated);
        $this->assertSame('New', Post::sole()->title);
    }

    /**
     * Imports into a table that only lists admin posts, upserting by slug.
     */
    protected function importIntoAdminPosts(array $rows, bool $fast = false, ?\Closure $fill = null, ?\Closure $onRowError = null): ImportResult
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::query()->where('is_admin', true))
            ->importable(function ($config) use ($fast, $fill) {
                $config->field('title');
                $config->field('slug');
                $config->upsert(uniqueBy: ['slug'], fast: $fast);

                if ($fill) {
                    $config->fillUsing($fill);
                }
            });
        $config = $builder->importConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Title', 'Slug'], $rows);

        return (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: $onRowError);
    }

    public function test_on_chunk_processed_is_invoked_once_per_chunk_with_the_running_result(): void
    {
        $builder = $this->builder();
        $config = $builder->importConfiguration();
        $config->chunkSize(1);

        $mapping = new ColumnMapping(['Name' => 'title'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Name'], [
            ['Name' => 'First'],
            ['Name' => 'Second'],
        ]);

        $chunkResults = [];
        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onChunkProcessed: function ($chunkResult) use (&$chunkResults) {
            $chunkResults[] = $chunkResult;
        });

        $this->assertCount(2, $chunkResults);
        $this->assertSame(1, $chunkResults[0]->created);
        $this->assertSame(2, $chunkResults[1]->created);
        $this->assertSame($result->created, $chunkResults[1]->created);
    }

    protected function builder(?\Closure $fieldCallback = null): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) use ($fieldCallback) {
                $config->field('title', $fieldCallback);
            });
    }

    public function test_rows_keyed_by_their_place_in_the_file_are_reported_by_it_in_file_order(): void
    {
        $builder = $this->builder(fn ($field) => $field->required());
        $config = $builder->importConfiguration();
        $reader = new class implements ImportReader
        {
            public function header(): array
            {
                return ['Name'];
            }

            public function chunks(int $size): \Generator
            {
                yield [7 => ['Name' => ''], 9 => ['Name' => 'Fine'], 'More!2' => ['Name' => '']];
            }
        };

        $rows = [];
        (new DataTableImporter)->run($builder, $config, $reader, new ColumnMapping(['Name' => 'title'], array_keys($config->fields())), onRowError: function ($error) use (&$rows): void {
            $rows[] = $error->rowNumber;
        });

        $this->assertSame([7, 'More!2'], $rows);
    }

    public function test_a_slow_upsert_only_updates_the_update_columns(): void
    {
        $post = Post::create(['title' => 'Old title', 'slug' => 'hello']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(uniqueBy: ['slug'], updateColumns: ['slug']));
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(['Name' => 'title', 'Slug' => 'slug'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Name', 'Slug'], [['Name' => 'New title', 'Slug' => 'hello']]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(1, $result->updated);
        $this->assertSame('Old title', $post->fresh()->title);
    }

    public function test_an_expected_row_rejection_does_not_spend_the_error_report(): void
    {
        Exceptions::fake();

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config
                ->field('title', fn ($field) => $field->castUsing(fn ($value) => $value === 'NULL' ? null : $value))
                ->upsert(uniqueBy: ['id']));
        $config = $builder->importConfiguration();

        $mapping = new ColumnMapping(['Id' => 'id', 'Name' => 'title'], array_keys($config->fields()));
        $reader = new ArrayImportReader(['Id', 'Name'], [
            ['Id' => '999', 'Name' => 'Unknown id'],
            ['Id' => '', 'Name' => 'NULL'],
        ]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        $this->assertSame(2, $result->errorCount);
        Exceptions::assertNotReported(ImportRowRejectedException::class);
        Exceptions::assertReported(QueryException::class);
    }
}
