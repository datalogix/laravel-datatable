<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToRetrieveMetadata;
use Mockery;

class PruneDataTableFilesTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_deletes_only_files_older_than_the_status_ttl(): void
    {
        Storage::fake('local');
        $this->app['config']->set('datatable.export.job_status.ttl', 3600);
        $this->app['config']->set('datatable.import.job_status.ttl', 3600);

        Storage::disk('local')->put('datatable-exports/old.csv', 'stale');
        Storage::disk('local')->put('datatable-exports/fresh.csv', 'recent');

        touch(Storage::disk('local')->path('datatable-exports/old.csv'), now()->subHours(2)->getTimestamp());

        $this->artisan('datatable:prune-files')
            ->expectsOutputToContain('Deleted 1 expired DataTable file(s).')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing('datatable-exports/old.csv');
        Storage::disk('local')->assertExists('datatable-exports/fresh.csv');
    }

    public function test_it_deletes_only_files_older_than_the_status_ttl_in_the_import_directory(): void
    {
        Storage::fake('local');
        $this->app['config']->set('datatable.export.job_status.ttl', 3600);
        $this->app['config']->set('datatable.import.job_status.ttl', 3600);

        Storage::disk('local')->put('datatable-imports/old.csv', 'stale');
        Storage::disk('local')->put('datatable-imports/fresh.csv', 'recent');

        touch(Storage::disk('local')->path('datatable-imports/old.csv'), now()->subHours(2)->getTimestamp());

        $this->artisan('datatable:prune-files')->assertSuccessful();

        Storage::disk('local')->assertMissing('datatable-imports/old.csv');
        Storage::disk('local')->assertExists('datatable-imports/fresh.csv');
    }

    public function test_a_file_exactly_at_the_ttl_boundary_is_kept_while_one_second_older_is_deleted(): void
    {
        Carbon::setTestNow(Carbon::create(2024, 1, 1, 12, 0, 0));

        Storage::fake('local');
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
    }

    public function test_it_does_nothing_when_neither_directory_exists(): void
    {
        Storage::fake('local');
        $this->app['config']->set('datatable.export.job_status.ttl', 3600);
        $this->app['config']->set('datatable.import.job_status.ttl', 3600);

        $this->artisan('datatable:prune-files')->assertSuccessful();

        Storage::disk('local')->assertDirectoryEmpty('');
    }

    public function test_export_and_import_disks_are_pruned_independently_when_configured_differently(): void
    {
        Storage::fake('local');
        Storage::fake('imports');
        $this->app['config']->set('datatable.export.job_status.ttl', 3600);
        $this->app['config']->set('datatable.import.job_status.ttl', 3600);
        $this->app['config']->set('datatable.export.disk', 'local');
        $this->app['config']->set('datatable.import.disk', 'imports');

        Storage::disk('local')->put('datatable-exports/old.csv', 'stale');
        touch(Storage::disk('local')->path('datatable-exports/old.csv'), now()->subHours(2)->getTimestamp());

        Storage::disk('imports')->put('datatable-imports/old.csv', 'stale');
        touch(Storage::disk('imports')->path('datatable-imports/old.csv'), now()->subHours(2)->getTimestamp());

        $this->artisan('datatable:prune-files')->assertSuccessful();

        Storage::disk('local')->assertMissing('datatable-exports/old.csv');
        Storage::disk('imports')->assertMissing('datatable-imports/old.csv');
    }

    public function test_export_and_import_are_pruned_using_their_own_configured_ttl(): void
    {
        Storage::fake('local');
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
    }

    public function test_a_file_whose_job_still_has_a_status_is_kept_however_old(): void
    {
        Storage::fake('local');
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
    }

    public function test_an_upload_waiting_in_the_queue_longer_than_the_ttl_is_kept(): void
    {
        Storage::fake('local');
        config(['datatable.import.job_status.ttl' => 3600]);

        DataTableStatusStore::start('import', 'queued-long');
        Storage::disk('local')->put('datatable-imports/queued-long.csv', 'x');

        $this->travel(2)->hours();

        $this->artisan('datatable:prune-files')->assertSuccessful();

        Storage::disk('local')->assertExists('datatable-imports/queued-long.csv');
    }

    public function test_a_file_gone_while_the_directory_is_walked_does_not_stop_the_prune(): void
    {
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
    }

    public function test_an_export_whose_status_still_lives_is_kept_however_old(): void
    {
        Storage::fake('local');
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
    }

    public function test_a_file_still_there_after_a_failure_is_reported_and_the_prune_goes_on(): void
    {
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
    }
}
