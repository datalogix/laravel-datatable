<?php

namespace Datalogix\DataTable\Tests\Feature;

use Closure;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Exception;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;

/**
 * What happens to a background export or import around its run: progress, cancelling it, a second delivery
 * of the same job, and what a failing row tells the user.
 */
class DataTableJobLifecycleTest extends TestCase
{
    protected function tearDown(): void
    {
        LifecyclePostsTable::$onRow = null;
        DataTableStatusStore::$lockWaitSeconds = 5;

        parent::tearDown();
    }

    protected function exportJob(string $exportId): ExportDataTableJob
    {
        return new ExportDataTableJob(
            componentName: Livewire::test(LifecyclePostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
        );
    }

    protected function importJob(string $importId, string $contents): ImportDataTableJob
    {
        Storage::disk('local')->put($path = "datatable-imports/{$importId}.csv", $contents);

        return new ImportDataTableJob(
            componentName: Livewire::test(LifecyclePostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['title' => 'title'],
            importId: $importId,
        );
    }

    public function test_an_export_reports_how_many_rows_it_wrote_after_each_chunk(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'One']);
        Post::create(['title' => 'Two']);
        Post::create(['title' => 'Three']);

        $exportId = (string) Str::uuid();
        $seen = [];
        LifecyclePostsTable::$onRow = function () use ($exportId, &$seen): void {
            $seen[] = DataTableStatusStore::get('export', $exportId)['processed'] ?? null;
        };

        DataTableStatusStore::start('export', $exportId);
        $this->exportJob($exportId)->handle();

        // Chunks of 2: the third row is written after the first chunk was reported.
        $this->assertSame([0, 0, 2], $seen);
        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status']);
    }

    public function test_a_cancelled_export_stops_at_its_next_chunk_and_leaves_no_file(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'One']);
        Post::create(['title' => 'Two']);
        Post::create(['title' => 'Three']);

        $exportId = (string) Str::uuid();
        LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('export', $exportId);

        DataTableStatusStore::start('export', $exportId);
        $this->exportJob($exportId)->handle();

        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('export', $exportId));
        Storage::disk('local')->assertMissing("datatable-exports/{$exportId}.csv");
    }

    public function test_an_export_cancelled_while_queued_does_nothing(): void
    {
        Storage::fake('local');
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId);
        DataTableStatusStore::cancel('export', $exportId);

        $this->exportJob($exportId)->handle();

        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('export', $exportId));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_a_running_job_can_be_cancelled(): void
    {
        DataTableStatusStore::finish('export', 'done', ['path' => 'x.csv']);
        DataTableStatusStore::cancel('export', 'done');

        $this->assertSame('finished', DataTableStatusStore::get('export', 'done')['status']);
        $this->assertFalse(DataTableStatusStore::isCancelled('export', 'done'));
    }

    public function test_cancelling_from_the_modal_marks_the_job_and_forgets_it(): void
    {
        Bus::fake();
        Post::create(['title' => 'One']);

        $test = Livewire::test(LifecyclePostsTable::class)->call('exportDataTable', 'posts', 'csv');
        $exportId = $test->get('dataTableExportJobs.posts.id');

        $test->call('cancelDataTableExport', 'posts')->assertSet('dataTableExportJobs', []);

        $this->assertTrue(DataTableStatusStore::isCancelled('export', $exportId));

        $test->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts');
        $importId = $test->get('dataTableImportJobs.posts.id');

        $test->call('cancelDataTableImport', 'posts')->assertSet('dataTableImportJobs', []);

        $this->assertTrue(DataTableStatusStore::isCancelled('import', $importId));
    }

    public function test_a_cancelled_import_stops_at_its_next_chunk_without_a_report_or_upload_left(): void
    {
        Storage::fake('local');
        $importId = (string) Str::uuid();
        LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('import', $importId);

        DataTableStatusStore::start('import', $importId);
        $this->importJob($importId, "title,note\n,x\nTwo,\nThree,\nFour,\n")->handle();

        // The first chunk (a blank title: an error, and "Two") ran; the job stopped before the next one.
        $this->assertSame(['Two'], Post::pluck('title')->all());
        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('import', $importId));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_import_cancelled_while_queued_only_removes_its_upload(): void
    {
        Storage::fake('local');
        $importId = (string) Str::uuid();
        $job = $this->importJob($importId, "title\nOne\n");

        DataTableStatusStore::start('import', $importId);
        DataTableStatusStore::cancel('import', $importId);
        $job->handle();

        $this->assertSame(0, Post::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_second_delivery_of_a_running_job_leaves_its_status_and_files_alone(): void
    {
        Storage::fake('local');
        Exceptions::fake();

        // Both still say they're alive (a chunk was just written).
        DataTableStatusStore::start('export', 'running-export');
        DataTableStatusStore::update('export', 'running-export', ['processed' => 1]);
        Storage::disk('local')->put('datatable-exports/running-export.csv', 'partial');

        $this->exportJob('running-export')->failed(new MaxAttemptsExceededException('attempted too many times'));

        DataTableStatusStore::start('import', 'running-import');
        DataTableStatusStore::update('import', 'running-import', ['processed' => 1]);
        $job = $this->importJob('running-import', "title\nOne\n");
        $job->failed(new MaxAttemptsExceededException('attempted too many times'));

        $this->assertSame('processing', DataTableStatusStore::get('export', 'running-export')['status']);
        $this->assertSame('processing', DataTableStatusStore::get('import', 'running-import')['status']);
        Storage::disk('local')->assertExists('datatable-exports/running-export.csv');
        Storage::disk('local')->assertExists('datatable-imports/running-import.csv');
    }

    public function test_a_retry_after_shorter_than_the_job_timeout_is_warned_about(): void
    {
        Log::spy();
        config([
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90],
            'datatable.export.queue.timeout' => 600,
        ]);

        DataTableStatusStore::start('export', 'warned');

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'retry_after'))->once();
    }

    public function test_a_database_error_on_a_row_is_told_without_its_sql_and_reported_once(): void
    {
        Storage::fake('local');
        Exceptions::fake();
        $importId = (string) Str::uuid();
        LifecyclePostsTable::$onRow = fn () => throw new QueryException('sqlite', 'insert into "posts" ("secret") values (?)', ['s3cr3t'], new Exception('constraint failed'));

        DataTableStatusStore::start('import', $importId);
        $this->importJob($importId, "title\nOne\nTwo\n")->handle();

        $report = Storage::disk('local')->get("datatable-imports/{$importId}-errors.csv");

        $this->assertStringContainsString('This row could not be saved: the database refused it.', $report);
        $this->assertStringNotContainsString('s3cr3t', $report);
        $this->assertStringNotContainsString('insert into', $report);
        Exceptions::assertReportedCount(1);
    }

    public function test_a_lock_held_by_someone_else_for_too_long_means_the_callback_does_not_run(): void
    {
        DataTableStatusStore::$lockWaitSeconds = 0;
        $lock = Cache::lock('datatable-status:busy:lock', 10);
        $lock->get();

        try {
            $this->assertNull(DataTableStatusStore::exclusively('export', 'busy', fn () => 'ran'));
        } finally {
            $lock->release();
        }

        $this->assertSame('ran', DataTableStatusStore::exclusively('export', 'busy', fn () => 'ran'));
    }

    public function test_a_timed_out_job_fails_and_removes_its_files(): void
    {
        Storage::fake('local');
        Exceptions::fake();

        DataTableStatusStore::start('export', 'slow-export');
        Storage::disk('local')->put('datatable-exports/slow-export.csv', 'partial');
        $this->exportJob('slow-export')->failed(new TimeoutExceededException('timed out'));

        DataTableStatusStore::start('import', 'slow-import');
        $job = $this->importJob('slow-import', "title\nOne\n");
        Storage::disk('local')->put('datatable-imports/slow-import-errors.csv', 'partial');
        $job->failed(new TimeoutExceededException('timed out'));

        $this->assertSame('failed', DataTableStatusStore::get('export', 'slow-export')['status']);
        $this->assertSame('failed', DataTableStatusStore::get('import', 'slow-import')['status']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_cancel_is_never_overwritten_by_the_jobs_own_writes(): void
    {
        DataTableStatusStore::start('export', 'raced');
        DataTableStatusStore::cancel('export', 'raced');

        $this->assertFalse(DataTableStatusStore::update('export', 'raced', ['processed' => 10]));
        $this->assertFalse(DataTableStatusStore::finish('export', 'raced', ['path' => 'x.csv']));
        DataTableStatusStore::fail('export', 'raced');

        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('export', 'raced'));
    }

    public function test_an_export_cancelled_after_its_last_chunk_leaves_no_file(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'One']);

        $exportId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);

        // Cancelled once its rows are written, before it says it finished.
        Event::listen(KeyWritten::class, function ($event) use ($exportId): void {
            if (($event->value['processed'] ?? null) === 1) {
                Cache::put('datatable-status:'.$exportId, ['status' => 'cancelled'], 60);
            }
        });

        $this->exportJob($exportId)->handle();

        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('export', $exportId));
        Storage::disk('local')->assertMissing("datatable-exports/{$exportId}.csv");
    }

    public function test_an_import_cancelled_after_its_last_chunk_keeps_its_rows_but_no_report(): void
    {
        Storage::fake('local');
        $importId = (string) Str::uuid();
        DataTableStatusStore::start('import', $importId);

        Event::listen(KeyWritten::class, function ($event) use ($importId): void {
            if (($event->value['processed'] ?? null) === 2) {
                Cache::put('datatable-status:'.$importId, ['status' => 'cancelled'], 60);
            }
        });

        $this->importJob($importId, "title,note\n,x\nTwo,\n")->handle();

        $this->assertSame(['Two'], Post::pluck('title')->all());
        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('import', $importId));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_job_cancelled_after_its_last_chunk_dispatches_no_finished_event(): void
    {
        Storage::fake('local');
        Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);
        Post::create(['title' => 'One']);

        $exportId = (string) Str::uuid();
        $importId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);
        DataTableStatusStore::start('import', $importId);

        // Each one cancelled once its own rows are written, before it says it finished.
        Event::listen(KeyWritten::class, function ($event): void {
            if (($event->value['processed'] ?? null) === 1 && ($event->value['status'] ?? null) === 'processing') {
                Cache::put($event->key, ['status' => 'cancelled'], 60);
            }
        });

        $this->exportJob($exportId)->handle();
        $this->importJob($importId, "title\nTwo\n")->handle();

        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('export', $exportId));
        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('import', $importId));
        Event::assertNotDispatched(DataTableExportFinished::class);
        Event::assertNotDispatched(DataTableImportFinished::class);
    }

    public function test_a_job_cancelled_mid_run_dispatches_no_finished_event(): void
    {
        Storage::fake('local');
        Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);
        Post::create(['title' => 'One']);
        Post::create(['title' => 'Two']);
        Post::create(['title' => 'Three']);

        $exportId = (string) Str::uuid();
        $importId = (string) Str::uuid();
        LifecyclePostsTable::$onRow = function () use ($exportId, $importId): void {
            DataTableStatusStore::cancel('export', $exportId);
            DataTableStatusStore::cancel('import', $importId);
        };

        DataTableStatusStore::start('export', $exportId);
        DataTableStatusStore::start('import', $importId);
        $this->exportJob($exportId)->handle();
        $this->importJob($importId, "title\nFour\nFive\nSix\n")->handle();

        Event::assertNotDispatched(DataTableExportFinished::class);
        Event::assertNotDispatched(DataTableImportFinished::class);
    }

    public function test_a_queued_job_keeps_its_status_longer_than_a_finished_one(): void
    {
        config(['datatable.import.job_status.ttl' => 60, 'datatable.import.job_status.queued_ttl' => 3600]);

        DataTableStatusStore::start('import', 'waiting');
        DataTableStatusStore::start('import', 'running');
        DataTableStatusStore::update('import', 'running', ['processed' => 1]);

        $this->travel(10)->minutes();

        $this->assertSame('processing', DataTableStatusStore::get('import', 'waiting')['status']);
        $this->assertNull(DataTableStatusStore::get('import', 'running'));
    }

    public function test_the_retry_after_warning_is_logged_once_per_import(): void
    {
        Storage::fake('local');
        Log::spy();
        config([
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90],
        ]);

        $importId = (string) Str::uuid();
        DataTableStatusStore::start('import', $importId);
        $this->importJob($importId, "title\nOne\n")->handle();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'retry_after'))->once();
    }

    public function test_a_job_still_writes_its_status_when_the_lock_cannot_be_had_in_time(): void
    {
        DataTableStatusStore::$lockWaitSeconds = 0;
        DataTableStatusStore::start('export', 'locked');
        $lock = Cache::lock('datatable-status:locked:lock', 10);
        $lock->get();

        try {
            $this->assertTrue(DataTableStatusStore::update('export', 'locked', ['processed' => 5]));
        } finally {
            $lock->release();
        }

        $this->assertSame(5, DataTableStatusStore::get('export', 'locked')['processed']);
    }

    public function test_a_redelivered_job_whose_first_run_went_silent_is_failed(): void
    {
        Storage::fake('local');
        Exceptions::fake();
        config(['queue.connections.sync.retry_after' => 90]);

        DataTableStatusStore::start('export', 'dead-export');
        DataTableStatusStore::update('export', 'dead-export', ['processed' => 1]);
        Storage::disk('local')->put('datatable-exports/dead-export.csv', 'partial');

        $this->travel(2)->minutes();
        $this->exportJob('dead-export')->failed(new MaxAttemptsExceededException('attempted too many times'));

        // Never said it was alive at all.
        DataTableStatusStore::start('import', 'dead-import');
        $this->importJob('dead-import', "title\nOne\n")->failed(new MaxAttemptsExceededException('attempted too many times'));

        // A job that already finished keeps its status.
        DataTableStatusStore::finish('export', 'done-export', ['path' => 'x.csv']);
        $this->exportJob('done-export')->failed(new MaxAttemptsExceededException('attempted too many times'));

        $this->assertSame('failed', DataTableStatusStore::get('export', 'dead-export')['status']);
        $this->assertSame('failed', DataTableStatusStore::get('import', 'dead-import')['status']);
        $this->assertSame('finished', DataTableStatusStore::get('export', 'done-export')['status']);
        // Left for the prune, in case the first run is alive after all.
        Storage::disk('local')->assertExists('datatable-exports/dead-export.csv');
    }

    public function test_a_cancel_outlives_a_long_wait_in_the_queue(): void
    {
        Storage::fake('local');
        config(['datatable.import.job_status.ttl' => 60, 'datatable.import.job_status.queued_ttl' => 86400]);

        $importId = (string) Str::uuid();
        $job = $this->importJob($importId, "title\nOne\n");

        DataTableStatusStore::start('import', $importId);
        DataTableStatusStore::cancel('import', $importId);

        $this->travel(2)->hours();
        $job->handle();

        $this->assertSame(0, Post::count());
        $this->assertTrue(DataTableStatusStore::isCancelled('import', $importId));
    }

    public function test_only_whoever_started_a_job_owns_it(): void
    {
        $user = new User;
        $user->id = 7;
        $this->actingAs($user);

        DataTableStatusStore::start('export', 'mine');

        $this->assertSame('user:web:7', DataTableStatusStore::currentOwner());
        $this->assertTrue(DataTableStatusStore::isOwnedByCurrentOwner('export', 'mine'));

        // An owner no longer known (evicted from the cache) is nobody.
        $this->assertFalse(DataTableStatusStore::isOwnedByCurrentOwner('export', 'started-elsewhere'));

        $other = new User;
        $other->id = 8;
        $this->actingAs($other);

        $this->assertFalse(DataTableStatusStore::isOwnedByCurrentOwner('export', 'mine'));
    }

    public function test_a_job_owner_is_looked_up_with_the_guard_it_was_started_with(): void
    {
        config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);

        $user = new User;
        $user->id = 7;
        $this->actingAs($user, 'admin');
        Auth::shouldUse('admin');

        DataTableStatusStore::start('export', 'admin-export');

        // The download route's default guard ("web") has no user: the "admin" one still does.
        Auth::shouldUse('web');

        $this->assertTrue(DataTableStatusStore::isOwnedByCurrentOwner('export', 'admin-export'));

        // The same id under another guard is another user.
        Cache::put('datatable-status:web-export:owner', 'user:web:7');
        $this->assertFalse(DataTableStatusStore::isOwnedByCurrentOwner('export', 'web-export'));

        // A guard that is no longer configured owns nothing.
        Cache::put('datatable-status:gone-export:owner', 'user:gone:7');
        $this->assertFalse(DataTableStatusStore::isOwnedByCurrentOwner('export', 'gone-export'));
    }

    public function test_a_job_started_outside_of_a_request_is_anyones_to_download(): void
    {
        DataTableStatusStore::start('export', 'console', queued: false);

        $this->assertNull(DataTableStatusStore::currentOwner());
        $this->assertTrue(DataTableStatusStore::isOwnedByCurrentOwner('export', 'console'));
    }

    public function test_the_owner_lives_as_long_as_the_status_the_job_keeps_alive(): void
    {
        config(['datatable.export.job_status.ttl' => 60, 'datatable.export.job_status.queued_ttl' => 120]);

        DataTableStatusStore::start('export', 'long', queued: false);

        $this->travel(100)->seconds();
        DataTableStatusStore::update('export', 'long', ['processed' => 1]);

        $this->travel(100)->seconds();
        DataTableStatusStore::finish('export', 'long', ['path' => 'x.csv']);

        $this->travel(50)->seconds();

        $this->assertSame('finished', DataTableStatusStore::get('export', 'long')['status']);
        $this->assertTrue(DataTableStatusStore::isOwnedByCurrentOwner('export', 'long'));
    }

    public function test_an_atomic_import_writes_no_status_while_its_transaction_is_open(): void
    {
        Storage::fake('local');
        $importId = (string) Str::uuid();
        $levels = [];

        Event::listen(KeyWritten::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });

        DataTableStatusStore::start('import', $importId);
        (new ImportDataTableJob(
            componentName: Livewire::test(AtomicLifecyclePostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: tap("datatable-imports/{$importId}.csv", fn ($path) => Storage::disk('local')->put($path, "title\nOne\nTwo\nThree\n")),
            format: 'csv',
            columnMapping: ['title' => 'title'],
            importId: $importId,
        ))->handle();

        $this->assertSame(3, Post::count());
        $this->assertNotContains(1, $levels);
        $this->assertSame('finished', DataTableStatusStore::get('import', $importId)['status']);
    }

    public function test_an_atomic_import_still_stops_when_cancelled(): void
    {
        Storage::fake('local');
        $importId = (string) Str::uuid();
        LifecyclePostsTable::$onRow = fn () => Cache::put('datatable-status:'.$importId, ['status' => 'cancelled'], 60);

        DataTableStatusStore::start('import', $importId);
        Storage::disk('local')->put("datatable-imports/{$importId}.csv", "title\nOne\nTwo\nThree\n");
        (new ImportDataTableJob(
            componentName: Livewire::test(AtomicLifecyclePostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: "datatable-imports/{$importId}.csv",
            format: 'csv',
            columnMapping: ['title' => 'title'],
            importId: $importId,
        ))->handle();

        $this->assertSame(0, Post::count());
        $this->assertSame(['status' => 'cancelled'], DataTableStatusStore::get('import', $importId));
    }

    public function test_a_redelivered_import_that_already_finished_keeps_its_status(): void
    {
        Storage::fake('local');
        Exceptions::fake();

        DataTableStatusStore::finish('import', 'done-import', ['processed' => 1]);
        $this->importJob('done-import', "title\nOne\n")->failed(new MaxAttemptsExceededException('attempted too many times'));

        $this->assertSame('finished', DataTableStatusStore::get('import', 'done-import')['status']);
        $this->assertNull(DataTableStatusStore::claimErrorReport('done-import'));
    }
}

class LifecyclePostsTable extends Component
{
    use InteractsWithDataTable;

    public static ?Closure $onRow = null;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(function ($value) {
                static::$onRow && (static::$onRow)();

                return $value;
            }))
            ->exportable(fn ($config) => $config->chunkSize(2)->async(1))
            ->importable(fn ($config) => $config->chunkSize(2)->field('title', fn ($field) => $field->required())->fillUsing(function (array $row) {
                static::$onRow && (static::$onRow)();

                return $row;
            }));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class AtomicLifecyclePostsTable extends LifecyclePostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->chunkSize(2)->atomic()->field('title', fn ($field) => $field->required())->fillUsing(function (array $row) {
                static::$onRow && (static::$onRow)();

                return $row;
            }));
    }
}
