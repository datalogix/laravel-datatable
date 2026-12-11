<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Mockery;

uses(TestCase::class);

afterEach(function () {
    Carbon::setTestNow();

});

dataset('directories', fn () => [
    'export' => ['datatable-exports'],
    'import' => ['datatable-imports'],
]);

test('it deletes only files older than the status ttl', function (string $directory) {
    $this->app['config']->set('datatable.export.job_status.ttl', 3600);
    $this->app['config']->set('datatable.import.job_status.ttl', 3600);

    Storage::disk('local')->put("{$directory}/old.csv", 'stale');
    Storage::disk('local')->put("{$directory}/fresh.csv", 'recent');

    touch(Storage::disk('local')->path("{$directory}/old.csv"), now()->subHours(2)->getTimestamp());

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 1 expired DataTable file(s).')
        ->assertSuccessful();

    Storage::disk('local')->assertMissing("{$directory}/old.csv");
    Storage::disk('local')->assertExists("{$directory}/fresh.csv");
})->with('directories');

test('a file exactly at the ttl boundary is kept while one second older is deleted', function () {
    Carbon::setTestNow(Carbon::create(2024, 1, 1, 12, 0, 0));

    $this->app['config']->set('datatable.export.job_status.ttl', 3600);
    $this->app['config']->set('datatable.import.job_status.ttl', 3600);

    Storage::disk('local')->put('datatable-exports/on-boundary.csv', 'boundary');
    Storage::disk('local')->put('datatable-exports/past-boundary.csv', 'past');

    $cutoff = now()->subSeconds(3600)->getTimestamp();

    touch(Storage::disk('local')->path('datatable-exports/on-boundary.csv'), $cutoff);
    touch(Storage::disk('local')->path('datatable-exports/past-boundary.csv'), $cutoff - 1);

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertExists('datatable-exports/on-boundary.csv');
    Storage::disk('local')->assertMissing('datatable-exports/past-boundary.csv');
});

test('it does nothing when neither directory exists', function () {
    $this->app['config']->set('datatable.export.job_status.ttl', 3600);
    $this->app['config']->set('datatable.import.job_status.ttl', 3600);

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertDirectoryEmpty('');
});

test('export and import disks are pruned independently when configured differently', function () {
    Storage::fake('imports');
    $this->app['config']->set('datatable.export.job_status.ttl', 3600);
    $this->app['config']->set('datatable.import.job_status.ttl', 3600);
    $this->app['config']->set('datatable.export.disk', 'local');
    $this->app['config']->set('datatable.import.disk', 'imports');

    Storage::disk('local')->put('datatable-exports/old.csv', 'stale');
    touch(Storage::disk('local')->path('datatable-exports/old.csv'), now()->subHours(2)->getTimestamp());

    Storage::disk('imports')->put('datatable-imports/old.csv', 'stale');
    touch(Storage::disk('imports')->path('datatable-imports/old.csv'), now()->subHours(2)->getTimestamp());

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 2 expired DataTable file(s).')
        ->assertSuccessful();

    Storage::disk('local')->assertMissing('datatable-exports/old.csv');
    Storage::disk('imports')->assertMissing('datatable-imports/old.csv');
});

test('export and import are pruned using their own configured ttl', function () {
    // A 2-hour-old export file: kept under export's long ttl, but past import's short one.
    $this->app['config']->set('datatable.export.job_status.ttl', 3600 * 24);
    $this->app['config']->set('datatable.import.job_status.ttl', 3600);

    Storage::disk('local')->put('datatable-exports/old.csv', 'stale');
    touch(Storage::disk('local')->path('datatable-exports/old.csv'), now()->subHours(2)->getTimestamp());

    Storage::disk('local')->put('datatable-imports/old.csv', 'stale');
    touch(Storage::disk('local')->path('datatable-imports/old.csv'), now()->subHours(2)->getTimestamp());

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertExists('datatable-exports/old.csv');
    Storage::disk('local')->assertMissing('datatable-imports/old.csv');
});

test('a file whose job still has a status is kept however old', function () {
    config(['datatable.export.job_status.ttl' => 3600, 'datatable.import.job_status.ttl' => 3600]);

    DataTableStatusStore::start('import', 'queued');
    DataTableStatusStore::finish('import', 'done', []);

    foreach (['datatable-imports/queued.csv', 'datatable-imports/queued-errors.csv', 'datatable-imports/done.csv', 'datatable-imports/gone.csv'] as $file) {
        Storage::disk('local')->put($file, 'x');
        touch(Storage::disk('local')->path($file), now()->subHours(2)->getTimestamp());
    }

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertExists('datatable-imports/queued.csv');
    Storage::disk('local')->assertExists('datatable-imports/queued-errors.csv');

    // A finished job's report may still be offered by the modal: kept until its status expires.
    Storage::disk('local')->assertExists('datatable-imports/done.csv');
    Storage::disk('local')->assertMissing('datatable-imports/gone.csv');
});

test('an upload waiting in the queue longer than the ttl is kept', function () {
    config(['datatable.import.job_status.ttl' => 3600]);

    DataTableStatusStore::start('import', 'queued-long');
    Storage::disk('local')->put('datatable-imports/queued-long.csv', 'x');

    $this->travel(2)->hours();

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertExists('datatable-imports/queued-long.csv');
});

test('a file gone while the directory is walked does not stop the prune', function () {
    Exceptions::fake();

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->with('datatable-exports')->andReturnTrue();
    $disk->shouldReceive('files')->with('datatable-exports')->andReturn(['datatable-exports/gone.csv', 'datatable-exports/old.csv']);
    $disk->shouldReceive('lastModified')->with('datatable-exports/gone.csv')->andThrow(UnableToRetrieveMetadata::lastModified('datatable-exports/gone.csv'));
    $disk->shouldReceive('exists')->with('datatable-exports/gone.csv')->andReturnFalse();
    $disk->shouldReceive('lastModified')->with('datatable-exports/old.csv')->andReturn(now()->subDay()->getTimestamp());
    $disk->shouldReceive('delete')->once()->with('datatable-exports/old.csv')->andReturnTrue();
    $disk->shouldReceive('exists')->with('datatable-imports')->andReturnFalse();
    Storage::set('local', $disk);

    $this->artisan('datatable:prune-files')->assertSuccessful();

    // Gone is not a failure: nothing to report.
    Exceptions::assertNothingReported();
});

test('an export whose status still lives is kept however old', function () {
    // Each type on its own store: a status looked up under the wrong type would not be found.
    config([
        'cache.stores.export-status' => ['driver' => 'array'],
        'cache.stores.import-status' => ['driver' => 'array'],
        'datatable.export.job_status' => ['cache_store' => 'export-status', 'ttl' => 3600],
        'datatable.import.job_status' => ['cache_store' => 'import-status', 'ttl' => 3600],
    ]);

    DataTableStatusStore::finish('export', 'offered', ['path' => 'datatable-exports/offered.csv']);

    foreach (['datatable-exports/offered.csv', 'datatable-exports/gone.csv'] as $file) {
        Storage::disk('local')->put($file, 'x');
        touch(Storage::disk('local')->path($file), now()->subHours(2)->getTimestamp());
    }

    $this->artisan('datatable:prune-files')->assertSuccessful();

    Storage::disk('local')->assertExists('datatable-exports/offered.csv');
    Storage::disk('local')->assertMissing('datatable-exports/gone.csv');
});

test('a file still there after a failure is reported and the prune goes on', function () {
    Exceptions::fake();

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->with('datatable-exports')->andReturnTrue();
    $disk->shouldReceive('files')->with('datatable-exports')->andReturn(['datatable-exports/stuck.csv', 'datatable-exports/old.csv']);
    $disk->shouldReceive('lastModified')->with('datatable-exports/stuck.csv')->andThrow(UnableToRetrieveMetadata::lastModified('datatable-exports/stuck.csv'));
    $disk->shouldReceive('exists')->with('datatable-exports/stuck.csv')->andReturnTrue();
    $disk->shouldReceive('lastModified')->with('datatable-exports/old.csv')->andReturn(now()->subDay()->getTimestamp());
    $disk->shouldReceive('delete')->once()->with('datatable-exports/old.csv')->andReturnTrue();
    $disk->shouldReceive('exists')->with('datatable-imports')->andReturnFalse();
    Storage::set('local', $disk);

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 1 expired DataTable file(s).')
        ->assertSuccessful();

    Exceptions::assertReported(UnableToRetrieveMetadata::class);
});

test('a file the disk refuses to delete is not counted', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->with('datatable-exports')->andReturnTrue();
    $disk->shouldReceive('files')->with('datatable-exports')->andReturn(['datatable-exports/old.csv']);
    $disk->shouldReceive('lastModified')->with('datatable-exports/old.csv')->andReturn(now()->subDay()->getTimestamp());
    $disk->shouldReceive('delete')->once()->with('datatable-exports/old.csv')->andReturnFalse();
    $disk->shouldReceive('exists')->with('datatable-imports')->andReturnFalse();
    Storage::set('local', $disk);

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 0 expired DataTable file(s).')
        ->assertSuccessful();
});

test('a file that cannot be deleted is reported and the prune goes on', function () {
    Exceptions::fake();

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->with('datatable-exports')->andReturnTrue();
    $disk->shouldReceive('files')->with('datatable-exports')->andReturn(['datatable-exports/locked.csv', 'datatable-exports/old.csv']);
    $disk->shouldReceive('lastModified')->andReturn(now()->subDay()->getTimestamp());
    $disk->shouldReceive('delete')->with('datatable-exports/locked.csv')->andThrow(UnableToDeleteFile::atLocation('datatable-exports/locked.csv'));
    $disk->shouldReceive('exists')->with('datatable-exports/locked.csv')->andReturnTrue();
    $disk->shouldReceive('delete')->once()->with('datatable-exports/old.csv')->andReturnTrue();
    $disk->shouldReceive('exists')->with('datatable-imports')->andReturnFalse();
    Storage::set('local', $disk);

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 1 expired DataTable file(s).')
        ->assertSuccessful();

    Exceptions::assertReported(UnableToDeleteFile::class);
});

test('only files directly in the export and import folders are pruned', function () {
    config(['datatable.export.job_status.ttl' => 3600, 'datatable.import.job_status.ttl' => 3600]);

    foreach (['old.csv', 'other/old.csv', 'datatable-exports/nested/old.csv', 'datatable-imports/nested/old.csv', 'datatable-exports/old.csv'] as $file) {
        Storage::disk('local')->put($file, 'x');
        touch(Storage::disk('local')->path($file), now()->subHours(2)->getTimestamp());
    }

    $this->artisan('datatable:prune-files')
        ->expectsOutputToContain('Deleted 1 expired DataTable file(s).')
        ->assertSuccessful();

    Storage::disk('local')->assertMissing('datatable-exports/old.csv');
    Storage::disk('local')->assertExists(['old.csv', 'other/old.csv', 'datatable-exports/nested/old.csv', 'datatable-imports/nested/old.csv']);
});
