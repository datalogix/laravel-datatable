<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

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

        $this->artisan('datatable:prune-files')->assertSuccessful();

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
}
