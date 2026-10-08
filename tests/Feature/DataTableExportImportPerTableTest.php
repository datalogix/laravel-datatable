<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;

/**
 * The export and import properties belong to the component, not to a table: with two tables, a background
 * export or a file being mapped shows only in the modal of the table it was started from.
 */
class DataTableExportImportPerTableTest extends TestCase
{
    public function test_a_background_export_belongs_to_the_table_it_was_started_from(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);

        $test = Livewire::test(TwoExportableTables::class)->call('exportDataTable', 'drafts', 'csv');
        $component = $test->instance();

        $this->assertTrue($component->hasDataTableExportJob($component->drafts()));
        $this->assertFalse($component->hasDataTableExportJob($component->published()));

        $test->call('resetDataTableExport')->assertSet('dataTableExportTable', null);
    }

    public function test_the_table_of_an_export_cannot_be_set_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(TwoExportableTables::class)->set('dataTableExportTable', 'published');
    }

    public function test_a_file_being_mapped_belongs_to_the_table_it_was_sent_to(): void
    {
        $test = Livewire::test(TwoExportableTables::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'drafts');
        $component = $test->instance();

        $this->assertSame('mapping', $component->dataTableImportStep($component->drafts()));
        $this->assertSame('upload', $component->dataTableImportStep($component->published()));
    }

    public function test_a_mapping_made_for_one_table_cannot_be_run_on_the_other(): void
    {
        Bus::fake();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The file being imported was prepared for data table [drafts], not [published].');

        Livewire::test(TwoExportableTables::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'drafts')
            ->call('runDataTableImport', 'published');
    }

    public function test_a_background_import_belongs_to_its_table_until_it_is_reset(): void
    {
        Bus::fake();

        $test = Livewire::test(TwoExportableTables::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'drafts')
            ->call('runDataTableImport', 'drafts');
        $component = $test->instance();

        $this->assertSame('job', $component->dataTableImportStep($component->drafts()));
        $this->assertSame('upload', $component->dataTableImportStep($component->published()));

        $test->call('resetDataTableImport');

        $this->assertSame('upload', $test->instance()->dataTableImportStep($component->drafts()));
    }
}

class TwoExportableTables extends Component
{
    use InteractsWithDataTable;

    public function drafts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->async(1))
            ->importable();
    }

    public function published(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable()
            ->importable();
    }

    public function render()
    {
        return '<div>{{ $this->drafts() }}{{ $this->published() }}</div>';
    }
}
