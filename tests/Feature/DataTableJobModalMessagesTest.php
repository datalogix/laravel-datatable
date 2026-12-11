<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

uses(TestCase::class, RendersTallKitStubs::class);

test('a mapping with nothing matched says so in the modal', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', [''])
        ->call('runDataTableImport', 'posts')
        ->assertSee('Match at least one file column to a field.');
});

test('a failed import shows why in the users locale', function () {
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
});

test('a failed export without a reason shows the generic message', function () {
    Bus::fake();
    Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);

    $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

    DataTableStatusStore::fail('export', $test->get('dataTableExportJobs.posts.id'));

    $test->call('refreshDataTableExportStatus')
        ->assertSee('The export failed.');
});

test('an export whose status is gone stops polling and says so', function () {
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
});

test('an import whose status is gone stops polling and says so', function () {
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
});

test('close and cancel close the export modal and only light up their own tables buttons', function () {
    Bus::fake();
    Post::create(['title' => 'First']);

    $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');
    $html = html_entity_decode($test->html(), ENT_QUOTES);

    $this->assertStringContainsString("callAndClose('cancelDataTableExport', 'export')", $html);
    $this->assertStringContainsString("callAndClose('resetDataTableExport', 'export')", $html);
    expect(DataTableScript::contents())
        ->toContain('return this.$wire[method](this.key).then(() =>')
        ->toContain("this.\$dispatch('tallkit:modal-close', { name: this.modals[modal] })");
    $this->assertStringContainsString('wire:target="cancelDataTableExport(\'posts\')"', $html);
});

test('cancel closes the import modal and only lights up its own tables buttons', function () {
    Bus::fake();
    Post::create(['title' => 'First']);

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title' => 'title'])
        ->call('runDataTableImport', 'posts');
    DataTableStatusStore::start('import', $test->get('dataTableImportJobs.posts.id'));
    $html = html_entity_decode($test->call('refreshDataTableImportStatus')->html(), ENT_QUOTES);

    $this->assertStringContainsString("callAndClose('cancelDataTableImport', 'import')", $html);
    $this->assertStringContainsString('wire:target="cancelDataTableImport(\'posts\')"', $html);
    $this->assertStringContainsString("this.\$wire.pollDataTableImportStatus('posts')", $html);
});

test('the settings menu opens the import and export modals through tallkit', function () {
    $test = Livewire::test(PostsTable::class);
    $html = html_entity_decode($test->html(), ENT_QUOTES);

    $this->assertStringContainsString('x-on:click="openImport()"', $html);
    $this->assertStringContainsString('x-on:click="openExport()"', $html);

    foreach (['import', 'export'] as $modal) {
        expect(DataTableScript::contents())
            ->toContain('.openDataTable'.ucfirst($modal).'(this.key)')
            ->toContain(".then(() => this.\$dispatch('tallkit:modal-show', { name: this.modals.{$modal} }))");
    }
});

test('no view dispatches an unprefixed modal event', function () {
    $files = Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php');

    // tallkit's modals only listen to tallkit:modal-show and tallkit:modal-close.
    foreach ($files as $file) {
        $this->assertDoesNotMatchRegularExpression("/dispatch\\(\\s*['\"]modal-/", $file->getContents(), $file->getRelativePathname());
    }
});
