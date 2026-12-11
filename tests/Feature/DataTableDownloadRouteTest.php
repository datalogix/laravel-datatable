<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

abstract class DataTableDownloadRouteTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('datatable.download.prefix', '/files/');
        $app['config']->set('datatable.download.middleware', ['web', 'auth']);
    }
}

uses(DataTableDownloadRouteTestCase::class);

test('the download route follows the configured prefix and middleware', function () {
    $route = Route::getRoutes()->getByName('datatable.download');

    expect($route->uri())->toBe('files/download/{type}/{id}');
    expect($route->middleware())->toBe(['web', 'auth', 'signed:relative']);
});

test('the download route answers on any domain unless one is configured', function () {
    expect(Route::getRoutes()->getByName('datatable.download')->getDomain())->toBeNull();
});

test('the download route only serves exports and imports', function () {
    $this->get('/files/download/other/abc')->assertNotFound();
});

test('a download url stops working once its ttl is over', function () {
    config(['datatable.download.ttl' => 60]);
    finishedExport('late', ['filename' => 'posts.csv']);

    $url = DataTableDownloadController::url('export', 'late');

    $this->travel(61)->seconds();

    try {
        $this->get($url)->assertForbidden();
        expect(DataTableStatusStore::get('export', 'late')['status'])->toBe('finished');
    } finally {
        $this->travelBack();
    }
});

test('a signed url for an unknown id is forbidden rather than not found', function () {
    // Not a 404: whether the id exists for someone else is not given away.
    signIn();

    $this->get(DataTableDownloadController::url('export', 'nobody'))->assertForbidden();
});

test('an import error report is owned through the import status store', function () {
    // Each type on its own store: an owner looked up under the wrong type would not be found.
    config([
        'cache.stores.export-status' => ['driver' => 'array'],
        'cache.stores.import-status' => ['driver' => 'array'],
        'datatable.export.job_status.cache_store' => 'export-status',
        'datatable.import.job_status.cache_store' => 'import-status',
    ]);

    signIn();
    DataTableStatusStore::start('import', 'report', queued: false);
    DataTableStatusStore::finish('import', 'report', ['errorCount' => 1, 'errorReportPath' => 'datatable-imports/report-errors.csv', 'errorReportDisk' => 'local']);
    Storage::disk('local')->put('datatable-imports/report-errors.csv', 'report');

    $this->get(DataTableDownloadController::url('import', 'report'))->assertDownload('import-errors.csv');
});

test('a status without a disk is read from its own types disk', function () {
    Storage::fake('exports');
    Storage::fake('imports');
    config(['datatable.export.disk' => 'exports', 'datatable.import.disk' => 'imports']);

    signIn();
    DataTableStatusStore::start('export', 'export-file', queued: false);
    DataTableStatusStore::finish('export', 'export-file', ['path' => 'datatable-exports/export-file.csv', 'filename' => 'export-file.csv']);
    Storage::disk('exports')->put('datatable-exports/export-file.csv', 'export');

    DataTableStatusStore::start('import', 'import-file', queued: false);
    DataTableStatusStore::finish('import', 'import-file', ['errorCount' => 1, 'errorReportPath' => 'datatable-imports/import-file-errors.csv']);
    Storage::disk('imports')->put('datatable-imports/import-file-errors.csv', 'import');

    expect($this->get(DataTableDownloadController::url('export', 'export-file'))->streamedContent())->toBe('export');
    expect($this->get(DataTableDownloadController::url('import', 'import-file'))->streamedContent())->toBe('import');
});

test('an export status without a filename is sent under its file name', function () {
    finishedExport('nameless');

    $this->get(DataTableDownloadController::url('export', 'nameless'))->assertDownload('nameless.csv');
});

/**
 * The route is behind `auth` here: the job is started, and its file asked for, by a logged-in user.
 */
function signIn(): void
{
    test()->actingAs(new GenericUser(['id' => 1]));
}

function finishedExport(string $id, array $data = []): void
{
    signIn();
    DataTableStatusStore::start('export', $id, queued: false);
    DataTableStatusStore::finish('export', $id, ['path' => "datatable-exports/{$id}.csv", ...$data]);
    Storage::disk('local')->put("datatable-exports/{$id}.csv", "title\nHello\n");
}
