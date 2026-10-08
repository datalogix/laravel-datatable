<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;

class DataTableLivewireIntegrationTest extends TestCase
{
    public function test_rendering_through_the_x_datatable_component_does_not_error_when_exportable_and_importable_are_enabled(): void
    {
        Livewire::test(PostsTable::class)
            ->assertOk()
            ->assertSee('Export')
            ->assertSee('Import');
    }

    public function test_exporting_through_the_live_component_sends_the_browser_to_the_file(): void
    {
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title']);

        $this->assertStringContainsString('First post', $this->followDownload($test)->streamedContent());
    }

    public function test_uploading_a_disallowed_file_type_is_rejected_before_it_touches_the_disk(): void
    {
        // Under the file input's name, where the modal shows it.
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::create('malicious.php', 10))
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors('dataTableImportFile');
    }

    public function test_importing_only_dispatches_fields_that_were_actually_registered(): void
    {
        Bus::fake();

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name,Is Admin\nHello,1\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['Name' => 'title', 'Is Admin' => 'is_admin'])
            ->call('runDataTableImport', 'posts');

        Bus::assertDispatched(ImportDataTableJob::class, function (ImportDataTableJob $job) {
            return $job->columnMapping === ['Name' => 'title', 'Is Admin' => 'is_admin'];
        });
    }

    public function test_preparing_the_import_prefills_the_mapping_from_matching_headers(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Title,Slug,Unknown Column\nHello,hello,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title', 'slug', '']);
    }

    public function test_preparing_the_import_matches_headers_ignoring_accents_and_case(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "TITULO,Slug\nHello,hello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title', 'slug']);
    }

    public function test_preparing_the_import_matches_headers_translated_from_the_raw_field_name(): void
    {
        Lang::addLines(['*.slug' => 'Identificador'], 'pt_BR');
        app()->setLocale('pt_BR');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Titulo,Identificador\nHello,hello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title', 'slug']);
    }

    public function test_preparing_the_import_hides_the_primary_key_column_from_the_file(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Id,Title\n1,Hello\n"))
            ->call('prepareDataTableImport', 'posts');

        $test->assertSet('dataTableImportHeader', ['Title']);
        $test->assertSet('dataTableImportMapping', ['title']);
    }

    public function test_importing_dispatches_the_job_with_the_livewire_component_name_not_the_raw_class(): void
    {
        Bus::fake();

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['Name' => 'title'])
            ->call('runDataTableImport', 'posts');

        $expectedName = $test->instance()->getName();

        Bus::assertDispatched(ImportDataTableJob::class, function (ImportDataTableJob $job) use ($expectedName) {
            return $job->componentName === $expectedName
                && $job->componentName !== PostsTable::class;
        });
    }

    public function test_importing_through_the_live_component_actually_completes_the_queued_job(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name\nHello world\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['Name' => 'title'])
            ->call('runDataTableImport', 'posts');

        $this->assertSame('Hello world', Post::sole()->title);
    }

    public function test_exporting_dispatches_the_job_with_the_livewire_component_name_not_the_raw_class(): void
    {
        Bus::fake();

        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $test = Livewire::test(PostsExportAsyncTable::class)
            ->call('exportDataTable', 'posts', 'csv');

        $expectedName = $test->instance()->getName();

        Bus::assertDispatched(ExportDataTableJob::class, function (ExportDataTableJob $job) use ($expectedName) {
            return $job->componentName === $expectedName
                && $job->componentName !== PostsExportAsyncTable::class;
        });
    }

    public function test_exporting_through_the_live_component_actually_completes_the_queued_job(): void
    {
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $test = Livewire::test(PostsExportAsyncTable::class)
            ->call('exportDataTable', 'posts', 'csv');

        $exportId = $test->get('dataTableExportJobs.posts.id');

        $this->assertNotNull($exportId);
        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status'] ?? null);
    }
}
