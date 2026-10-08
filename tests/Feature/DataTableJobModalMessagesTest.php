<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

/**
 * What the export and import modals tell the user when something is wrong: a mapping refused before the
 * import is queued, and why a queued job failed.
 */
class DataTableJobModalMessagesTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_the_mapping_selects_are_named_after_their_model_so_their_errors_show_under_them(): void
    {
        $html = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título,Obs.\nOlá,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->html();

        $this->assertStringContainsString('name="dataTableImportMapping[1]"', $html);
    }

    public function test_a_mapping_with_nothing_matched_says_so_in_the_modal(): void
    {
        Bus::fake();

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', [''])
            ->call('runDataTableImport', 'posts')
            ->assertSee('Match at least one file column to a field.');
    }

    public function test_a_failed_import_shows_why_in_the_users_locale(): void
    {
        Bus::fake();
        app()->setLocale('pt_BR');

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');

        DataTableStatusStore::fail('import', $test->get('dataTableImportId'), ['The file could not be read as a valid :format file.', ['format' => 'CSV']]);

        $test->call('refreshDataTableImportStatus')
            ->assertSee('Não foi possível ler o arquivo como um arquivo CSV válido.');
    }

    public function test_a_failed_export_without_a_reason_shows_the_generic_message(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

        DataTableStatusStore::fail('export', $test->get('dataTableExportId'));

        $test->call('refreshDataTableExportStatus')
            ->assertSee('The export failed.');
    }
}
