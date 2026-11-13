<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Livewire\Component;
use Livewire\Livewire;

/**
 * Export the table, edit the file in a spreadsheet, import it back: with upsert(uniqueBy: ['id']) each row
 * updates the record it came from.
 */
class DataTableImportByPrimaryKeyTest extends TestCase
{
    public function test_the_primary_key_is_only_a_field_when_rows_are_matched_by_it(): void
    {
        $this->assertSame(['title'], array_keys($this->builder()->importable()->importConfiguration()->fields()));
        $this->assertSame(['title', 'id'], array_keys($this->builder()->importable(fn ($config) => $config->upsert(['id']))->importConfiguration()->fields()));
    }

    public function test_rows_update_the_records_of_their_id_and_rows_without_one_are_created(): void
    {
        $first = Post::create(['title' => 'First']);
        $second = Post::create(['title' => 'Second']);

        $result = $this->import([
            ['ID' => (string) $second->id, 'Title' => 'Second, edited'],
            ['ID' => '', 'Title' => 'Brand new'],
        ]);

        $this->assertSame([1, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['First', 'Second, edited', 'Brand new'], Post::orderBy('id')->pluck('title')->all());
        $this->assertSame('First', $first->fresh()->title);
    }

    public function test_an_id_the_table_does_not_have_is_a_row_error_not_a_new_record(): void
    {
        $errors = [];

        $result = $this->import([['ID' => '999', 'Title' => 'Ghost']], onRowError: function (ImportRowError $error) use (&$errors) {
            $errors[] = $error->messages[0];
        });

        $this->assertSame(1, $result->errorCount);
        $this->assertSame(0, Post::count());
        $this->assertStringContainsString('No record with [id] 999 is listed in this table.', $errors[0]);
    }

    public function test_an_id_of_a_record_outside_the_table_is_not_overwritten(): void
    {
        $hidden = Post::create(['title' => 'Hidden']);

        $result = $this->import(
            [['ID' => (string) $hidden->id, 'Title' => 'Overwritten']],
            builder: $this->builder()->modifyQueryUsing(fn ($query) => $query->where('title', '!=', 'Hidden')),
        );

        $this->assertSame(1, $result->errorCount);
        $this->assertSame('Hidden', $hidden->fresh()->title);
    }

    public function test_fast_upsert_by_id_updates_and_creates_too(): void
    {
        $post = Post::create(['title' => 'Old']);

        $result = $this->import([
            ['ID' => (string) $post->id, 'Title' => 'New'],
            ['ID' => '', 'Title' => 'Created'],
        ], fast: true);

        $this->assertSame([1, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['New', 'Created'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_fast_upsert_by_id_matches_an_id_written_with_leading_zeros(): void
    {
        Post::create(['title' => 'Before']);
        $post = Post::create(['title' => 'Old']);

        $result = $this->import([['ID' => '00'.$post->id, 'Title' => 'New']], fast: true);

        $this->assertSame([0, 1, 0], [$result->created, $result->updated, $result->errorCount]);
        $this->assertSame(['Before', 'New'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_the_id_column_of_the_file_is_offered_for_mapping_and_matched_on_its_own(): void
    {
        $test = Livewire::test(PostsImportedById::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "id,title\n1,Hello\n"))
            ->call('prepareDataTableImport', 'posts');

        $test->assertSet('dataTableImportHeader', ['id', 'title'])
            ->assertSet('dataTableImportMapping', ['id', 'title']);
    }

    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'posts')->for(Post::class)->column(TextColumn::make('title'));
    }

    protected function import(array $rows, bool $fast = false, ?DataTableBuilder $builder = null, ?\Closure $onRowError = null): ImportResult
    {
        $builder = ($builder ?? $this->builder())->importable(fn ($config) => $config->upsert(['id'], fast: $fast));
        $config = $builder->importConfiguration();

        return (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['ID', 'Title'], $rows),
            new ColumnMapping(['ID' => 'id', 'Title' => 'title'], array_keys($config->fields())),
            onRowError: $onRowError,
        );
    }
}

class PostsImportedById extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->upsert(['id']));
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}
