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
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Exception;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Carbon;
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

uses(TestCase::class);

afterEach(function () {
    LifecyclePostsTable::$onRow = null;

});

function jobLifecycleExportJob(string $exportId): ExportDataTableJob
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

function importJob(string $importId, string $contents): ImportDataTableJob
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

function jobFor(string $type, string $id): ExportDataTableJob|ImportDataTableJob
{
    return $type === 'export' ? jobLifecycleExportJob($id) : importJob($id, "title\nOne\n");
}

/**
 * Whether the import looked dead to a second delivery from inside its first row, 120 seconds (past the
 * sync connection's default retry_after of 60) after it started.
 *
 * @param  class-string<LifecyclePostsTable>  $table
 * @return array<int, bool>
 */
function abandonedSeenFromTheFirstRow(string $table): array
{
    Storage::fake('local');
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        $importId = (string) Str::uuid();
        $seen = [];
        LifecyclePostsTable::$onRow = function () use ($importId, &$seen): void {
            if ($seen === []) {
                Carbon::setTestNow(now()->addSeconds(120));
                $seen[] = DataTableStatusStore::looksAbandoned('import', $importId, null);
            }
        };

        Storage::disk('local')->put($path = "datatable-imports/{$importId}.csv", "title\nOne\n");
        DataTableStatusStore::start('import', $importId, queued: false);

        (new ImportDataTableJob(
            componentName: Livewire::test($table)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['title' => 'title'],
            importId: $importId,
        ))->handle();

        return $seen;
    } finally {
        Carbon::setTestNow();
    }
}

test('an export reports how many rows it wrote after each chunk', function () {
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
    jobLifecycleExportJob($exportId)->handle();

    // Chunks of 2: the third row is written after the first chunk was reported.
    expect($seen)->toBe([0, 0, 2]);
    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('finished');
});

test('a cancelled export stops at its next chunk and leaves no file', function () {
    Storage::fake('local');
    Post::create(['title' => 'One']);
    Post::create(['title' => 'Two']);
    Post::create(['title' => 'Three']);

    $exportId = (string) Str::uuid();
    LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('export', $exportId);

    DataTableStatusStore::start('export', $exportId);
    jobLifecycleExportJob($exportId)->handle();

    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'cancelled']);
    Storage::disk('local')->assertMissing("datatable-exports/{$exportId}.csv");
});

test('an export cancelled while queued does nothing', function () {
    Storage::fake('local');
    $exportId = (string) Str::uuid();

    DataTableStatusStore::start('export', $exportId);
    DataTableStatusStore::cancel('export', $exportId);

    jobLifecycleExportJob($exportId)->handle();

    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'cancelled']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('cancelling an export from the modal marks the job and forgets it', function () {
    Bus::fake();
    Post::create(['title' => 'One']);

    $test = Livewire::test(LifecyclePostsTable::class)->call('exportDataTable', 'posts', 'csv');
    $exportId = $test->get('dataTableExportJobs.posts.id');

    $test->call('cancelDataTableExport', 'posts')->assertSet('dataTableExportJobs', []);

    expect(DataTableStatusStore::isCancelled('export', $exportId))->toBeTrue();
});

test('cancelling an import from the modal marks the job and forgets it', function () {
    Bus::fake();
    Post::create(['title' => 'One']);

    $test = Livewire::test(LifecyclePostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts');
    $importId = $test->get('dataTableImportJobs.posts.id');

    $test->call('cancelDataTableImport', 'posts')->assertSet('dataTableImportJobs', []);

    expect(DataTableStatusStore::isCancelled('import', $importId))->toBeTrue();
});

test('a cancelled import stops at its next chunk without a report or upload left', function () {
    Storage::fake('local');
    $importId = (string) Str::uuid();
    LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('import', $importId);

    DataTableStatusStore::start('import', $importId);
    importJob($importId, "title,note\n,x\nTwo,\nThree,\nFour,\n")->handle();

    // The first chunk (a blank title: an error, and "Two") ran; the job stopped before the next one.
    expect(Post::pluck('title')->all())->toBe(['Two']);
    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'cancelled']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('an import cancelled while queued only removes its upload', function () {
    Storage::fake('local');
    $importId = (string) Str::uuid();
    $job = importJob($importId, "title\nOne\n");

    DataTableStatusStore::start('import', $importId);
    DataTableStatusStore::cancel('import', $importId);
    $job->handle();

    expect(Post::count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('a second delivery of a running job leaves its status and files alone', function (string $type, string $file) {
    Storage::fake('local');
    Exceptions::fake();
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        // It still says it's alive (a chunk was just written).
        DataTableStatusStore::start($type, 'running');
        DataTableStatusStore::update($type, 'running', ['processed' => 1]);
        Storage::disk('local')->put($file, 'partial');

        jobFor($type, 'running')->failed(new MaxAttemptsExceededException('attempted too many times'));

        expect(DataTableStatusStore::get($type, 'running')['status'])->toBe('processing');
        Storage::disk('local')->assertExists($file);
    } finally {
        Carbon::setTestNow();
    }
})->with('runningJobFiles');

/**
 * The file each job writes or is handed: the partial export, the upload.
 */
dataset('runningJobFiles', fn () => [
    'export' => ['export', 'datatable-exports/running.csv'],
    'import' => ['import', 'datatable-imports/running.csv'],
]);

test('a retry after shorter than the job timeout is warned about', function () {
    Log::spy();
    config([
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90],
        'datatable.export.queue.timeout' => 600,
    ]);

    DataTableStatusStore::start('export', 'warned');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'retry_after'))->once();
});

test('a retry after equal to the timeout is warned about', function () {
    Log::spy();
    config([
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 600],
        'datatable.export.queue.timeout' => 600,
    ]);

    DataTableStatusStore::start('export', 'equal-warning');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'after 600 seconds (retry_after)'))->once();
});

test('an export written in the request does not warn about the queue', function () {
    Storage::fake('local');
    Log::spy();
    config([
        'cache.stores.memory' => ['driver' => 'array'],
        'datatable.export.job_status.cache_store' => 'memory',
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90],
    ]);
    Post::create(['title' => 'First']);

    Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv');

    Log::shouldNotHaveReceived('warning');
});

test('a database error on a row is told without its sql and reported once', function () {
    Storage::fake('local');
    Exceptions::fake();
    $importId = (string) Str::uuid();
    LifecyclePostsTable::$onRow = fn () => throw new QueryException('sqlite', 'insert into "posts" ("secret") values (?)', ['s3cr3t'], new Exception('constraint failed'));

    DataTableStatusStore::start('import', $importId);
    importJob($importId, "title\nOne\nTwo\n")->handle();

    $report = Storage::disk('local')->get("datatable-imports/{$importId}-errors.csv");

    $this->assertStringContainsString('This row could not be saved: the database refused it.', $report);
    $this->assertStringNotContainsString('s3cr3t', $report);
    $this->assertStringNotContainsString('insert into', $report);
    Exceptions::assertReportedCount(1);
});

test('a timed out job fails and removes its files', function (string $type, string $file) {
    Storage::fake('local');
    Exceptions::fake();

    DataTableStatusStore::start($type, 'slow');
    $job = jobFor($type, 'slow');
    Storage::disk('local')->put($file, 'partial');
    $job->failed(new TimeoutExceededException('timed out'));

    expect(DataTableStatusStore::get($type, 'slow')['status'])->toBe('failed');
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with('timedOutJobFiles');

/**
 * What each job left behind: the partial export, the error report (the import's upload is there too).
 */
dataset('timedOutJobFiles', fn () => [
    'export' => ['export', 'datatable-exports/slow.csv'],
    'import' => ['import', 'datatable-imports/slow-errors.csv'],
]);

test('an export cancelled after its last chunk leaves no file', function () {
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

    jobLifecycleExportJob($exportId)->handle();

    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'cancelled']);
    Storage::disk('local')->assertMissing("datatable-exports/{$exportId}.csv");
});

test('an import cancelled after its last chunk keeps its rows but no report', function () {
    Storage::fake('local');
    $importId = (string) Str::uuid();
    DataTableStatusStore::start('import', $importId);

    Event::listen(KeyWritten::class, function ($event) use ($importId): void {
        if (($event->value['processed'] ?? null) === 2) {
            Cache::put('datatable-status:'.$importId, ['status' => 'cancelled'], 60);
        }
    });

    importJob($importId, "title,note\n,x\nTwo,\n")->handle();

    expect(Post::pluck('title')->all())->toBe(['Two']);
    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'cancelled']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('an export cancelled after its last chunk dispatches no finished event', function () {
    Storage::fake('local');
    Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);
    Post::create(['title' => 'One']);

    $exportId = (string) Str::uuid();
    DataTableStatusStore::start('export', $exportId);

    // Cancelled once its rows are written, before it says it finished.
    Event::listen(KeyWritten::class, function ($event): void {
        if (($event->value['processed'] ?? null) === 1 && ($event->value['status'] ?? null) === 'processing') {
            Cache::put($event->key, ['status' => 'cancelled'], 60);
        }
    });

    jobLifecycleExportJob($exportId)->handle();

    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'cancelled']);
    Event::assertNotDispatched(DataTableExportFinished::class);
});

test('an import cancelled after its last chunk dispatches no finished event', function () {
    Storage::fake('local');
    Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);

    $importId = (string) Str::uuid();
    DataTableStatusStore::start('import', $importId);

    // Cancelled once its rows are written, before it says it finished.
    Event::listen(KeyWritten::class, function ($event): void {
        if (($event->value['processed'] ?? null) === 1 && ($event->value['status'] ?? null) === 'processing') {
            Cache::put($event->key, ['status' => 'cancelled'], 60);
        }
    });

    importJob($importId, "title\nTwo\n")->handle();

    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'cancelled']);
    Event::assertNotDispatched(DataTableImportFinished::class);
});

test('an export cancelled mid run dispatches no finished event', function () {
    Storage::fake('local');
    Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);
    Post::create(['title' => 'One']);
    Post::create(['title' => 'Two']);
    Post::create(['title' => 'Three']);

    $exportId = (string) Str::uuid();
    LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('export', $exportId);

    DataTableStatusStore::start('export', $exportId);
    jobLifecycleExportJob($exportId)->handle();

    Event::assertNotDispatched(DataTableExportFinished::class);
});

test('an import cancelled mid run dispatches no finished event', function () {
    Storage::fake('local');
    Event::fake([DataTableExportFinished::class, DataTableImportFinished::class]);

    $importId = (string) Str::uuid();
    LifecyclePostsTable::$onRow = fn () => DataTableStatusStore::cancel('import', $importId);

    DataTableStatusStore::start('import', $importId);
    importJob($importId, "title\nFour\nFive\nSix\n")->handle();

    Event::assertNotDispatched(DataTableImportFinished::class);
});

test('the retry after warning is logged once per import', function () {
    Storage::fake('local');
    Log::spy();
    config([
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90],
    ]);

    $importId = (string) Str::uuid();
    DataTableStatusStore::start('import', $importId);
    importJob($importId, "title\nOne\n")->handle();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'retry_after'))->once();
});

test('a redelivered job whose first run went silent is failed', function () {
    Storage::fake('local');
    Exceptions::fake();
    config(['queue.connections.sync.retry_after' => 90]);

    DataTableStatusStore::start('export', 'dead-export');
    DataTableStatusStore::update('export', 'dead-export', ['processed' => 1]);
    Storage::disk('local')->put('datatable-exports/dead-export.csv', 'partial');

    $this->travel(2)->minutes();
    jobLifecycleExportJob('dead-export')->failed(new MaxAttemptsExceededException('attempted too many times'));

    // Never said it was alive at all.
    DataTableStatusStore::start('import', 'dead-import');
    importJob('dead-import', "title\nOne\n")->failed(new MaxAttemptsExceededException('attempted too many times'));

    expect(DataTableStatusStore::get('export', 'dead-export')['status'])->toBe('failed');
    expect(DataTableStatusStore::get('import', 'dead-import')['status'])->toBe('failed');

    // Left for the prune, in case the first run is alive after all.
    Storage::disk('local')->assertExists('datatable-exports/dead-export.csv');
});

test('a redelivered job on a connection whose retry after exceeds its timeout is failed', function () {
    Storage::fake('local');
    Exceptions::fake();
    config([
        'datatable.export.queue.connection' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 700],
    ]);

    // It said it was alive just now, but its first run can't outlive its timeout (600), shorter than retry_after.
    DataTableStatusStore::start('export', 'over', queued: false);
    DataTableStatusStore::update('export', 'over', ['processed' => 1]);

    jobLifecycleExportJob('over')->failed(new MaxAttemptsExceededException('attempted too many times'));

    expect(DataTableStatusStore::get('export', 'over')['status'])->toBe('failed');
});

test('a cancel outlives a long wait in the queue', function () {
    Storage::fake('local');
    config(['datatable.import.job_status.ttl' => 60, 'datatable.import.job_status.queued_ttl' => 86400]);

    $importId = (string) Str::uuid();
    $job = importJob($importId, "title\nOne\n");

    DataTableStatusStore::start('import', $importId);
    DataTableStatusStore::cancel('import', $importId);

    $this->travel(2)->hours();
    $job->handle();

    expect(Post::count())->toBe(0);
    expect(DataTableStatusStore::isCancelled('import', $importId))->toBeTrue();
});

test('an atomic import writes no status while its transaction is open', function () {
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

    expect(Post::count())->toBe(3);
    expect($levels)->not->toContain(1);
    expect(DataTableStatusStore::get('import', $importId)['status'])->toBe('finished');
});

test('an atomic import still stops when cancelled', function () {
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

    expect(Post::count())->toBe(0);
    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'cancelled']);
});

test('an import that finished before timing out keeps its status and upload', function () {
    Storage::fake('local');
    Exceptions::fake();

    // Finished before the worker gave up on it (a slow listener of its finished event ran into the timeout).
    DataTableStatusStore::finish('import', 'done-import', ['processed' => 1]);
    importJob('done-import', "title\nOne\n")->failed(new TimeoutExceededException('timed out'));

    expect(DataTableStatusStore::get('import', 'done-import')['status'])->toBe('finished');
    expect(DataTableStatusStore::claimErrorReport('done-import'))->toBeNull();
    Storage::disk('local')->assertExists('datatable-imports/done-import.csv');
});

test('an atomic import is not taken for dead while its transaction runs', function () {
    expect(abandonedSeenFromTheFirstRow(AtomicLifecyclePostsTable::class))->toBe([false]);
});

test('an import that is not atomic says nothing about a long silence', function () {
    expect(abandonedSeenFromTheFirstRow(LifecyclePostsTable::class))->toBe([true]);
});

class LifecyclePostsTable extends Component
{
    use InteractsWithDataTable;

    public static ?Closure $onRow = null;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(function ($value) {
                if (static::$onRow instanceof Closure) {
                    (static::$onRow)();
                }

                return $value;
            }))
            ->exportable(fn ($config) => $config->chunkSize(2)->async(1))
            ->importable(fn ($config) => $config->chunkSize(2)->field('title', fn ($field) => $field->required())->fillUsing(function (array $row) {
                if (static::$onRow instanceof Closure) {
                    (static::$onRow)();
                }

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
                if (static::$onRow instanceof Closure) {
                    (static::$onRow)();
                }

                return $row;
            }));
    }
}
