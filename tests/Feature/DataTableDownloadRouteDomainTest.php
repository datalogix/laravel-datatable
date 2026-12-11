<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

abstract class DataTableDownloadRouteDomainTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('datatable.download.domain', 'files.example.test');
    }
}

uses(DataTableDownloadRouteDomainTestCase::class);

test('the download route follows the configured domain', function () {
    $route = Route::getRoutes()->getByName('datatable.download');

    expect($route->getDomain())->toBe('files.example.test');
    expect(route('datatable.download', ['type' => 'export', 'id' => 'abc']))->toBe('http://files.example.test/datatable/download/export/abc');
});

test('the signed url points at the configured domain and is served there', function () {
    Storage::disk('local')->put('datatable-exports/abc.csv', "title\nHello\n");
    DataTableStatusStore::start('export', 'abc', queued: false);
    DataTableStatusStore::finish('export', 'abc', ['path' => 'datatable-exports/abc.csv', 'filename' => 'posts.csv']);

    $url = DataTableDownloadController::url('export', 'abc');

    expect($url)->toStartWith('http://files.example.test/datatable/download/export/abc?expires=');
    $this->get(str_replace('http://files.example.test', 'http://localhost', $url))->assertNotFound();
    $this->get(str_replace('abc?', 'abd?', $url))->assertForbidden();
    $this->get($url)->assertDownload('posts.csv');
});
