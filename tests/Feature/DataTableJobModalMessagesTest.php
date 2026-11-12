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
use Symfony\Component\Finder\Finder;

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

    public function test_the_mapping_selects_show_the_file_headers_as_written_and_escaped(): void
    {
        $html = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Actions,<b>x</b>\nOlá,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->html();

        // An HtmlString label skips the translations a plain one goes through ("Actions" would read "Ações").
        $this->assertStringContainsString('label:label="Actions"', $html);
        $this->assertStringContainsString('label:label="&lt;b&gt;x&lt;/b&gt;"', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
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
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');

        DataTableStatusStore::fail('import', $test->get('dataTableImportJobs.posts.id'), ['The file could not be read as a valid :format file.', ['format' => 'CSV']]);

        $test->call('refreshDataTableImportStatus')
            ->assertSee('Não foi possível ler o arquivo como um arquivo CSV válido.');
    }

    public function test_a_failed_export_without_a_reason_shows_the_generic_message(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

        DataTableStatusStore::fail('export', $test->get('dataTableExportJobs.posts.id'));

        $test->call('refreshDataTableExportStatus')
            ->assertSee('The export failed.');
    }

    public function test_an_export_whose_status_is_gone_stops_polling_and_says_so(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);

        $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

        $this->assertStringContainsString("resetDataTableExport('posts')", $test->html(), 'A processing export can be closed.');
        $this->assertStringContainsString("cancelDataTableExport('posts')", $test->html(), 'A processing export can be cancelled.');

        DataTableStatusStore::forget('export', $test->get('dataTableExportJobs.posts.id'));

        $test->call('refreshDataTableExportStatus')
            ->assertSet('dataTableExportJobs.posts.status.status', 'failed')
            ->assertSee('The export is no longer being tracked.')
            ->assertDontSee('refreshDataTableExportStatus');
    }

    public function test_an_import_whose_status_is_gone_stops_polling_and_says_so(): void
    {
        Bus::fake();

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts')
            ->call('refreshDataTableImportStatus');

        $this->assertStringContainsString("resetDataTableImport('posts')", $test->html(), 'A processing import can be closed.');

        DataTableStatusStore::forget('import', $test->get('dataTableImportJobs.posts.id'));

        $test->call('refreshDataTableImportStatus')
            ->assertSet('dataTableImportJobs.posts.status.status', 'failed')
            ->assertSee('The import is no longer being tracked.')
            ->assertDontSee('refreshDataTableImportStatus');
    }

    public function test_close_and_cancel_close_the_modal_and_only_light_up_their_own_tables_buttons(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);

        $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');
        $html = html_entity_decode($test->html(), ENT_QUOTES);
        $modal = $test->instance()->dataTableModalName('export', $test->instance()->posts());

        $this->assertStringContainsString("\$wire.cancelDataTableExport('posts').then(() => \$dispatch('tallkit:modal-close', { name: '{$modal}' }))", $html);
        $this->assertStringContainsString("\$wire.resetDataTableExport('posts').then(() => \$dispatch('tallkit:modal-close', { name: '{$modal}' }))", $html);
        $this->assertStringContainsString('wire:target="cancelDataTableExport(\'posts\')"', $html);

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');
        DataTableStatusStore::start('import', $test->get('dataTableImportJobs.posts.id'));
        $html = html_entity_decode($test->call('refreshDataTableImportStatus')->html(), ENT_QUOTES);

        $this->assertStringContainsString("\$wire.cancelDataTableImport('posts').then(() => \$dispatch('tallkit:modal-close'", $html);
        $this->assertStringContainsString('wire:target="cancelDataTableImport(\'posts\')"', $html);
        $this->assertStringContainsString('wire:poll.2s.visible="refreshDataTableImportStatus(\'posts\')"', $html);
    }

    public function test_the_settings_menu_opens_the_import_and_export_modals_through_tallkit(): void
    {
        $test = Livewire::test(PostsTable::class);
        $html = html_entity_decode($test->html(), ENT_QUOTES);

        foreach (['import', 'export'] as $modal) {
            $name = $test->instance()->dataTableModalName($modal, $test->instance()->posts());

            $this->assertStringContainsString('$wire.openDataTable'.ucfirst($modal)."('posts').then(() => \$dispatch('tallkit:modal-show', { name: '{$name}' }))", $html);
        }
    }

    public function test_no_view_dispatches_an_unprefixed_modal_event(): void
    {
        $files = Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php');

        // tallkit's modals only listen to tallkit:modal-show and tallkit:modal-close.
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression("/dispatch\\(\\s*'modal-/", $file->getContents(), $file->getRelativePathname());
        }
    }
}
