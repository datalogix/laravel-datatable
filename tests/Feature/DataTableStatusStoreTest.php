<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\QueueSetup;
use Datalogix\DataTable\Tests\Fixtures\NonLockingCacheStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DataTableStatusStoreTest extends TestCase
{
    public function test_claiming_a_finished_export_removes_it_so_a_second_claim_fails(): void
    {
        DataTableStatusStore::finish('export', 'export-1', ['path' => 'datatable-exports/export-1.csv']);

        $first = DataTableStatusStore::claim('export', 'export-1');
        $second = DataTableStatusStore::claim('export', 'export-1');

        $this->assertNotNull($first);
        $this->assertSame('datatable-exports/export-1.csv', $first['path']);
        $this->assertNull($second);
    }

    public function test_claiming_a_status_that_is_not_finished_yet_returns_null(): void
    {
        DataTableStatusStore::start('export', 'export-2');

        $this->assertNull(DataTableStatusStore::claim('export', 'export-2'));
    }

    public function test_start_puts_a_processing_status_with_no_extra_data(): void
    {
        DataTableStatusStore::start('export', 'id-start');

        $this->assertSame(['status' => 'processing'], DataTableStatusStore::get('export', 'id-start'));
    }

    public function test_update_merges_extra_data_onto_a_processing_status(): void
    {
        DataTableStatusStore::start('import', 'id-update');
        DataTableStatusStore::update('import', 'id-update', ['processed' => 5, 'created' => 5]);

        $this->assertSame(
            ['status' => 'processing', 'processed' => 5, 'created' => 5],
            DataTableStatusStore::get('import', 'id-update'),
        );
    }

    public function test_finish_puts_a_finished_status_with_the_given_data(): void
    {
        DataTableStatusStore::finish('export', 'id-finish', ['path' => 'foo.csv', 'disk' => 'local']);

        $this->assertSame(
            ['status' => 'finished', 'path' => 'foo.csv', 'disk' => 'local'],
            DataTableStatusStore::get('export', 'id-finish'),
        );
    }

    public function test_fail_puts_a_failed_status(): void
    {
        DataTableStatusStore::fail('import', 'id-fail');

        $this->assertSame(['status' => 'failed'], DataTableStatusStore::get('import', 'id-fail'));
    }

    public function test_fail_can_keep_an_untranslated_message_for_the_page_to_show(): void
    {
        DataTableStatusStore::fail('import', 'id-fail-message', ['The file could not be read as a valid :format file.', ['format' => 'CSV']]);

        $status = DataTableStatusStore::get('import', 'id-fail-message');

        $this->assertSame('The file could not be read as a valid CSV file.', DataTableStatusStore::failureMessage($status, 'The import failed.'));

        app()->setLocale('pt_BR');

        $this->assertSame('Não foi possível ler o arquivo como um arquivo CSV válido.', DataTableStatusStore::failureMessage($status, 'The import failed.'));
    }

    public function test_a_failure_without_a_message_falls_back_to_the_default(): void
    {
        $this->assertSame('The import failed.', DataTableStatusStore::failureMessage(['status' => 'failed'], 'The import failed.'));
        $this->assertSame('The import failed.', DataTableStatusStore::failureMessage(null, 'The import failed.'));
    }

    public function test_get_returns_null_for_an_id_that_was_never_stored(): void
    {
        $this->assertNull(DataTableStatusStore::get('export', 'id-never-stored'));
    }

    public function test_forget_removes_the_status(): void
    {
        DataTableStatusStore::start('export', 'id-forget');
        DataTableStatusStore::forget('export', 'id-forget');

        $this->assertNull(DataTableStatusStore::get('export', 'id-forget'));
    }

    public function test_claim_falls_back_to_a_plain_consume_when_the_cache_store_does_not_support_locks(): void
    {
        config(['cache.stores.non-locking' => ['driver' => 'non-locking']]);

        Cache::extend('non-locking', fn () => Cache::repository(new NonLockingCacheStore));

        config(['datatable.export.job_status.cache_store' => 'non-locking']);

        DataTableStatusStore::finish('export', 'id-non-locking', ['path' => 'datatable-exports/id-non-locking.csv']);

        $first = DataTableStatusStore::claim('export', 'id-non-locking');
        $second = DataTableStatusStore::claim('export', 'id-non-locking');

        $this->assertNotNull($first);
        $this->assertSame('datatable-exports/id-non-locking.csv', $first['path']);
        $this->assertNull($second);
    }

    public function test_export_and_import_use_independently_configured_cache_stores(): void
    {
        config(['cache.stores.export-scoped' => ['driver' => 'array']]);
        config(['datatable.export.job_status.cache_store' => 'export-scoped']);
        config(['datatable.import.job_status.cache_store' => null]);

        DataTableStatusStore::start('export', 'id-scoped');

        $this->assertNotNull(DataTableStatusStore::get('export', 'id-scoped'));
        // The default store (what 'import' reads from here) never received this key: it really went
        // to the export-only store, not to some shared default the two types happen to agree on.
        $this->assertNull(Cache::store()->get('datatable-status:id-scoped'));
    }

    public function test_starting_a_job_warns_when_its_status_cannot_reach_the_page(): void
    {
        config([
            'cache.stores.memory' => ['driver' => 'array'],
            'datatable.export.job_status.cache_store' => 'memory',
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'retry_after' => 1000],
        ]);

        Log::spy();

        DataTableStatusStore::start('export', 'some-id');

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, '[memory] cache store'));
    }

    public function test_starting_a_job_does_not_warn_when_the_queue_runs_it_in_the_same_process(): void
    {
        config([
            'cache.stores.memory' => ['driver' => 'array'],
            'datatable.import.job_status.cache_store' => 'memory',
            'datatable.import.queue.connection' => 'sync',
            'queue.connections.sync' => ['driver' => 'sync'],
        ]);

        Log::spy();

        DataTableStatusStore::start('import', 'some-id');

        Log::shouldNotHaveReceived('warning');
    }

    public function test_starting_a_job_does_not_warn_with_a_shared_cache(): void
    {
        config([
            'cache.stores.shared' => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
            'datatable.export.job_status.cache_store' => 'shared',
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'retry_after' => 1000],
        ]);

        Log::spy();

        DataTableStatusStore::start('export', 'some-id');

        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_queue_connection_without_retry_after_is_warned_about_with_the_connector_default(): void
    {
        config([
            'cache.stores.shared' => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
            'datatable.export.job_status.cache_store' => 'shared',
            'queue.default' => 'redis',
            'queue.connections.redis' => ['driver' => 'redis'],
        ]);

        Log::spy();

        DataTableStatusStore::start('export', 'some-id');

        $this->assertSame(60, QueueSetup::retryAfter(null));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'after 60 seconds (retry_after)'));
    }

    public function test_a_status_put_back_after_a_download_cut_short_can_be_claimed_again(): void
    {
        DataTableStatusStore::start('export', 'export-unclaim');
        DataTableStatusStore::finish('export', 'export-unclaim', ['disk' => 'local', 'path' => 'x.csv']);

        $claimed = DataTableStatusStore::claim('export', 'export-unclaim');
        DataTableStatusStore::unclaim('export', 'export-unclaim', $claimed);

        $this->assertSame($claimed, DataTableStatusStore::claim('export', 'export-unclaim'));
    }

    public function test_a_status_put_back_after_a_download_cut_short_keeps_its_owner_as_long_as_itself(): void
    {
        config(['datatable.export.job_status.ttl' => 100]);

        DataTableStatusStore::start('export', 'export-unclaim-owner', queued: false);
        DataTableStatusStore::finish('export', 'export-unclaim-owner', ['path' => 'x.csv']);

        $this->travel(90)->seconds();

        $claimed = DataTableStatusStore::claim('export', 'export-unclaim-owner');
        DataTableStatusStore::unclaim('export', 'export-unclaim-owner', $claimed);

        $this->travel(50)->seconds();

        $this->assertSame($claimed, DataTableStatusStore::get('export', 'export-unclaim-owner'));
        $this->assertTrue(DataTableStatusStore::isOwnedByCurrentOwner('export', 'export-unclaim-owner'));

        $this->travel(60)->seconds();

        $this->assertNull(DataTableStatusStore::get('export', 'export-unclaim-owner'));
        $this->assertFalse(DataTableStatusStore::isOwnedByCurrentOwner('export', 'export-unclaim-owner'));
    }

    public function test_a_write_that_cannot_get_the_lock_in_time_still_never_overwrites_a_cancel(): void
    {
        DataTableStatusStore::start('export', 'export-locked');
        DataTableStatusStore::cancel('export', 'export-locked');

        $lock = Cache::lock('datatable-status:export-locked:lock', 10);
        $lock->get();
        DataTableStatusStore::$lockWaitSeconds = 0;

        try {
            $this->assertFalse(DataTableStatusStore::update('export', 'export-locked', ['processed' => 5]));
            $this->assertTrue(DataTableStatusStore::isCancelled('export', 'export-locked'));
        } finally {
            DataTableStatusStore::$lockWaitSeconds = 5;
            $lock->release();
        }
    }

    public function test_a_cancel_that_cannot_get_the_lock_in_time_still_goes_in(): void
    {
        DataTableStatusStore::start('export', 'export-cancel-locked');

        $lock = Cache::lock('datatable-status:export-cancel-locked:lock', 10);
        $lock->get();
        DataTableStatusStore::$lockWaitSeconds = 0;

        try {
            DataTableStatusStore::cancel('export', 'export-cancel-locked');
        } finally {
            DataTableStatusStore::$lockWaitSeconds = 5;
            $lock->release();
        }

        $this->assertTrue(DataTableStatusStore::isCancelled('export', 'export-cancel-locked'));
    }

    public function test_a_job_still_processing_when_handed_out_again_after_its_timeout_was_abandoned(): void
    {
        config(['queue.connections.database.retry_after' => 700]);
        DataTableStatusStore::start('export', 'export-dead');
        DataTableStatusStore::update('export', 'export-dead', ['processed' => 10]);

        $this->assertTrue(DataTableStatusStore::looksAbandoned('export', 'export-dead', 'database', timeout: 600));
        $this->assertFalse(DataTableStatusStore::looksAbandoned('export', 'export-dead', 'database', timeout: 900));
    }

    public function test_a_failed_job_status_is_not_overwritten_by_a_run_that_still_goes_on(): void
    {
        DataTableStatusStore::start('export', 'export-failed');
        DataTableStatusStore::fail('export', 'export-failed');

        $this->assertFalse(DataTableStatusStore::update('export', 'export-failed', ['processed' => 10]));
        $this->assertFalse(DataTableStatusStore::finish('export', 'export-failed', ['path' => 'x.csv']));
        $this->assertSame('failed', DataTableStatusStore::get('export', 'export-failed')['status']);
    }

    public function test_a_job_that_says_how_long_it_will_be_silent_is_not_taken_for_dead_meanwhile(): void
    {
        config(['queue.connections.database.retry_after' => 90, 'datatable.import.job_status.ttl' => 200]);
        Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

        try {
            DataTableStatusStore::start('import', 'atomic', queued: false);
            DataTableStatusStore::update('import', 'atomic', ['processed' => 0], aliveFor: 900);

            // Past retry_after and past the status ttl, but still inside what it said: alive, its status kept.
            Carbon::setTestNow(now()->addSeconds(600));

            $this->assertSame('processing', DataTableStatusStore::get('import', 'atomic')['status']);
            $this->assertFalse(DataTableStatusStore::looksAbandoned('import', 'atomic', 'database'));

            // Silent past what it said, and retry_after more: dead.
            Carbon::setTestNow(now()->addSeconds(400));

            $this->assertTrue(DataTableStatusStore::looksAbandoned('import', 'atomic', 'database'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_an_error_report_is_handed_out_once_and_the_import_stays_finished(): void
    {
        DataTableStatusStore::finish('import', 'with-report', [
            'created' => 1,
            'errorCount' => 1,
            'errorReportPath' => 'datatable-imports/with-report-errors.csv',
            'errorReportDisk' => 'local',
        ]);

        $claimed = DataTableStatusStore::claimErrorReport('with-report');

        $this->assertSame('datatable-imports/with-report-errors.csv', $claimed['errorReportPath']);
        $this->assertSame('local', $claimed['errorReportDisk']);
        $this->assertNull(DataTableStatusStore::claimErrorReport('with-report'));
        $this->assertSame(['status' => 'finished', 'created' => 1, 'errorCount' => 1], DataTableStatusStore::get('import', 'with-report'));
    }

    public function test_a_job_that_is_not_processing_is_never_taken_for_abandoned(): void
    {
        DataTableStatusStore::finish('export', 'export-done', ['path' => 'datatable-exports/export-done.csv']);

        $this->assertFalse(DataTableStatusStore::looksAbandoned('export', 'export-unknown', 'database', timeout: 600));
        $this->assertFalse(DataTableStatusStore::looksAbandoned('export', 'export-done', 'database', timeout: 600));
    }
}
