<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\TwoExportableImportableTables;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class);

test('a background export belongs to the table it was started from', function () {
    Bus::fake();
    Post::create(['title' => 'First']);

    $test = Livewire::test(TwoExportableImportableTables::class)->call('exportDataTable', 'drafts', 'csv');
    $component = $test->instance();

    expect($component->hasDataTableExportJob($component->drafts()))->toBeTrue();
    expect($component->hasDataTableExportJob($component->published()))->toBeFalse();

    $test->call('resetDataTableExport', 'drafts')->assertSet('dataTableExportJobs', []);
});

test('each table keeps its own background export', function () {
    Bus::fake();
    Post::create(['title' => 'First']);

    $test = Livewire::test(TwoExportableImportableTables::class)
        ->call('exportDataTable', 'drafts', 'csv')
        ->call('exportDataTable', 'published', 'csv');
    $component = $test->instance();

    expect($component->hasDataTableExportJob($component->drafts()))->toBeTrue();
    expect($component->hasDataTableExportJob($component->published()))->toBeTrue();
    $this->assertNotSame($test->get('dataTableExportJobs.drafts.id'), $test->get('dataTableExportJobs.published.id'));

    $test->call('resetDataTableExport', 'published');

    expect($test->instance()->hasDataTableExportJob($component->drafts()))->toBeTrue();
    expect($test->instance()->hasDataTableExportJob($component->published()))->toBeFalse();
});

test('the table of an export cannot be set by the client', function () {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(TwoExportableImportableTables::class)->set('dataTableExportJobs.published', ['id' => 'someone-elses', 'status' => null]);
});

test('a file being mapped belongs to the table it was sent to', function () {
    $test = Livewire::test(TwoExportableImportableTables::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts');
    $component = $test->instance();

    expect($component->dataTableImportStep($component->drafts()))->toBe('mapping');
    expect($component->dataTableImportStep($component->published()))->toBe('upload');
});

test('a file sent in one tables modal cannot be prepared in another', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The file was sent in data table [drafts]'s import modal, not [published]'s.");

    Livewire::test(TwoExportableImportableTables::class)
        ->call('openDataTableImport', 'drafts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'published');
});

test('a mapping made for one table cannot be run on the other', function () {
    Bus::fake();

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The file being imported was prepared for data table [drafts], not [published].');

    Livewire::test(TwoExportableImportableTables::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('runDataTableImport', 'published');
});

test('a background import belongs to its table until it is reset', function () {
    Bus::fake();

    $test = Livewire::test(TwoExportableImportableTables::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('runDataTableImport', 'drafts');
    $component = $test->instance();

    expect($component->dataTableImportStep($component->drafts()))->toBe('job');
    expect($component->dataTableImportStep($component->published()))->toBe('upload');

    $test->call('resetDataTableImport');

    expect($test->instance()->dataTableImportStep($component->drafts()))->toBe('upload');
});

test('a file prepared for another table keeps the running import of the first', function () {
    Bus::fake();

    $test = Livewire::test(TwoExportableImportableTables::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('runDataTableImport', 'drafts');
    $draftsImport = $test->get('dataTableImportJobs.drafts.id');

    $test->call('openDataTableImport', 'published')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nWorld\n"))
        ->call('prepareDataTableImport', 'published')
        ->assertSet('dataTableImportJobs.drafts.id', $draftsImport);
    $component = $test->instance();

    expect($component->dataTableImportStep($component->published()))->toBe('mapping');
    expect($component->dataTableImportStep($component->drafts()))->toBe('job');

    $test->call('runDataTableImport', 'published')->call('cancelDataTableImport', 'drafts');

    expect(array_keys($test->get('dataTableImportJobs')))->toBe(['published']);
});
