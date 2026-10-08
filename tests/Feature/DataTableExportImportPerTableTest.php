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

        $test->call('resetDataTableExport', 'drafts')->assertSet('dataTableExportJobs', []);
    }

    public function test_each_table_keeps_its_own_background_export(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);

        $test = Livewire::test(TwoExportableTables::class)
            ->call('exportDataTable', 'drafts', 'csv')
            ->call('exportDataTable', 'published', 'csv');
        $component = $test->instance();

        $this->assertTrue($component->hasDataTableExportJob($component->drafts()));
        $this->assertTrue($component->hasDataTableExportJob($component->published()));
        $this->assertNotSame($test->get('dataTableExportJobs.drafts.id'), $test->get('dataTableExportJobs.published.id'));

        $test->call('resetDataTableExport', 'published');

        $this->assertTrue($test->instance()->hasDataTableExportJob($component->drafts()));
        $this->assertFalse($test->instance()->hasDataTableExportJob($component->published()));
    }

    public function test_the_table_of_an_export_cannot_be_set_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(TwoExportableTables::class)->set('dataTableExportJobs.published', ['id' => 'someone-elses', 'status' => null]);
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

    public function test_a_file_prepared_for_another_table_keeps_the_running_import_of_the_first(): void
    {
        Bus::fake();

        $test = Livewire::test(TwoExportableTables::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'drafts')
            ->call('runDataTableImport', 'drafts');
        $draftsImport = $test->get('dataTableImportJobs.drafts.id');

        $test->call('openDataTableImport', 'published')
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nWorld\n"))
            ->call('prepareDataTableImport', 'published')
            ->assertSet('dataTableImportJobs.drafts.id', $draftsImport);
        $component = $test->instance();

        $this->assertSame('mapping', $component->dataTableImportStep($component->published()));
        $this->assertSame('job', $component->dataTableImportStep($component->drafts()));

        $test->call('runDataTableImport', 'published')->call('cancelDataTableImport', 'drafts');

        $this->assertSame(['published'], array_keys($test->get('dataTableImportJobs')));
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
            ->exportable(fn ($config) => $config->async(1))
            ->importable();
    }

    public function render()
    {
        return '<div>{{ $this->drafts() }}{{ $this->published() }}</div>';
    }
}
