<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\QueueSetup;
use Datalogix\DataTable\Tests\Fixtures\NonLockingCacheStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

uses(TestCase::class);

test('claiming a finished export removes it so a second claim fails', function () {
    DataTableStatusStore::finish('export', 'export-1', ['path' => 'datatable-exports/export-1.csv']);

    $first = DataTableStatusStore::claim('export', 'export-1');
    $second = DataTableStatusStore::claim('export', 'export-1');

    expect($first)->not->toBeNull();
    expect($first['path'])->toBe('datatable-exports/export-1.csv');
    expect($second)->toBeNull();
});

test('claiming a status that is not finished yet returns null', function () {
    DataTableStatusStore::start('export', 'export-2');

    expect(DataTableStatusStore::claim('export', 'export-2'))->toBeNull();
});

test('start puts a processing status with no extra data', function () {
    DataTableStatusStore::start('export', 'id-start');

    expect(DataTableStatusStore::get('export', 'id-start'))->toBe(['status' => 'processing']);
});

test('update merges extra data onto a processing status', function () {
    DataTableStatusStore::start('import', 'id-update');
    DataTableStatusStore::update('import', 'id-update', ['processed' => 5, 'created' => 5]);

    expect(DataTableStatusStore::get('import', 'id-update'))->toBe(['status' => 'processing', 'processed' => 5, 'created' => 5]);
});

test('finish puts a finished status with the given data', function () {
    DataTableStatusStore::finish('export', 'id-finish', ['path' => 'foo.csv', 'disk' => 'local']);

    expect(DataTableStatusStore::get('export', 'id-finish'))->toBe(['status' => 'finished', 'path' => 'foo.csv', 'disk' => 'local']);
});

test('fail puts a failed status', function () {
    DataTableStatusStore::fail('import', 'id-fail');

    expect(DataTableStatusStore::get('import', 'id-fail'))->toBe(['status' => 'failed']);
});

test('fail can keep an untranslated message for the page to show', function () {
    DataTableStatusStore::fail('import', 'id-fail-message', ['The file could not be read as a valid :format file.', ['format' => 'CSV']]);

    $status = DataTableStatusStore::get('import', 'id-fail-message');

    expect(DataTableStatusStore::failureMessage($status, 'The import failed.'))->toBe('The file could not be read as a valid CSV file.');

    app()->setLocale('pt_BR');

    expect(DataTableStatusStore::failureMessage($status, 'The import failed.'))->toBe('Não foi possível ler o arquivo como um arquivo CSV válido.');
});

test('a failure without a message falls back to the default', function () {
    expect(DataTableStatusStore::failureMessage(['status' => 'failed'], 'The import failed.'))->toBe('The import failed.');
    expect(DataTableStatusStore::failureMessage(null, 'The import failed.'))->toBe('The import failed.');
});

test('get returns null for an id that was never stored', function () {
    expect(DataTableStatusStore::get('export', 'id-never-stored'))->toBeNull();
});

test('forget removes the status', function () {
    DataTableStatusStore::start('export', 'id-forget');
    DataTableStatusStore::forget('export', 'id-forget');

    expect(DataTableStatusStore::get('export', 'id-forget'))->toBeNull();
});

test('claim falls back to a plain consume when the cache store does not support locks', function () {
    config(['cache.stores.non-locking' => ['driver' => 'non-locking']]);

    Cache::extend('non-locking', fn () => Cache::repository(new NonLockingCacheStore));

    config(['datatable.export.job_status.cache_store' => 'non-locking']);

    DataTableStatusStore::finish('export', 'id-non-locking', ['path' => 'datatable-exports/id-non-locking.csv']);

    $first = DataTableStatusStore::claim('export', 'id-non-locking');
    $second = DataTableStatusStore::claim('export', 'id-non-locking');

    expect($first)->not->toBeNull();
    expect($first['path'])->toBe('datatable-exports/id-non-locking.csv');
    expect($second)->toBeNull();
});

test('export and import use independently configured cache stores', function () {
    config(['cache.stores.export-scoped' => ['driver' => 'array']]);
    config(['datatable.export.job_status.cache_store' => 'export-scoped']);
    config(['datatable.import.job_status.cache_store' => null]);

    DataTableStatusStore::start('export', 'id-scoped');

    expect(DataTableStatusStore::get('export', 'id-scoped'))->not->toBeNull();

    // The default store (what 'import' reads from here) never received this key: it really went
    // to the export-only store, not to some shared default the two types happen to agree on.
    expect(Cache::store()->get('datatable-status:id-scoped'))->toBeNull();
});

test('starting a job warns when its status cannot reach the page', function () {
    config([
        'cache.stores.memory' => ['driver' => 'array'],
        'datatable.export.job_status.cache_store' => 'memory',
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 1000],
    ]);

    Log::spy();

    DataTableStatusStore::start('export', 'some-id');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, '[memory] cache store'));
});

test('starting a job does not warn when the queue runs it in the same process', function () {
    config([
        'cache.stores.memory' => ['driver' => 'array'],
        'datatable.import.job_status.cache_store' => 'memory',
        'datatable.import.queue.connection' => 'sync',
        'queue.connections.sync' => ['driver' => 'sync'],
    ]);

    Log::spy();

    DataTableStatusStore::start('import', 'some-id');

    Log::shouldNotHaveReceived('warning');
});

test('starting a job does not warn with a shared cache', function () {
    config([
        'cache.stores.shared' => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
        'datatable.export.job_status.cache_store' => 'shared',
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'retry_after' => 1000],
    ]);

    Log::spy();

    DataTableStatusStore::start('export', 'some-id');

    Log::shouldNotHaveReceived('warning');
});

test('a queue connection without retry after is warned about with the connector default', function () {
    config([
        'cache.stores.shared' => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
        'datatable.export.job_status.cache_store' => 'shared',
        'queue.default' => 'redis',
        'queue.connections.redis' => ['driver' => 'redis'],
    ]);

    Log::spy();

    DataTableStatusStore::start('export', 'some-id');

    expect(QueueSetup::retryAfter(null))->toBe(60);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'after 60 seconds (retry_after)'));
});

test('a status put back after a download cut short can be claimed again', function () {
    DataTableStatusStore::start('export', 'export-unclaim');
    DataTableStatusStore::finish('export', 'export-unclaim', ['disk' => 'local', 'path' => 'x.csv']);

    $claimed = DataTableStatusStore::claim('export', 'export-unclaim');
    DataTableStatusStore::unclaim('export', 'export-unclaim', $claimed);

    expect(DataTableStatusStore::claim('export', 'export-unclaim'))->toBe($claimed);
});

test('a status put back after a download cut short keeps its owner as long as itself', function () {
    config(['datatable.export.job_status.ttl' => 100]);

    DataTableStatusStore::start('export', 'export-unclaim-owner', queued: false);
    DataTableStatusStore::finish('export', 'export-unclaim-owner', ['path' => 'x.csv']);

    $this->travel(90)->seconds();

    $claimed = DataTableStatusStore::claim('export', 'export-unclaim-owner');
    DataTableStatusStore::unclaim('export', 'export-unclaim-owner', $claimed);

    $this->travel(50)->seconds();

    expect(DataTableStatusStore::get('export', 'export-unclaim-owner'))->toBe($claimed);
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'export-unclaim-owner'))->toBeTrue();

    $this->travel(60)->seconds();

    expect(DataTableStatusStore::get('export', 'export-unclaim-owner'))->toBeNull();
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'export-unclaim-owner'))->toBeFalse();
});

test('a write that cannot get the lock in time still goes in but never overwrites a cancel', function () {
    DataTableStatusStore::start('export', 'export-locked');
    DataTableStatusStore::start('export', 'export-cancelled-locked');
    DataTableStatusStore::cancel('export', 'export-cancelled-locked');

    $lock = Cache::lock('datatable-status:export-locked:lock', 10);
    $lock->get();
    $cancelledLock = Cache::lock('datatable-status:export-cancelled-locked:lock', 10);
    $cancelledLock->get();
    DataTableStatusStore::$lockWaitSeconds = 0;

    try {
        expect(DataTableStatusStore::update('export', 'export-locked', ['processed' => 5]))->toBeTrue();
        expect(DataTableStatusStore::update('export', 'export-cancelled-locked', ['processed' => 5]))->toBeFalse();
        expect(DataTableStatusStore::isCancelled('export', 'export-cancelled-locked'))->toBeTrue();
    } finally {
        DataTableStatusStore::$lockWaitSeconds = 5;
        $lock->release();
        $cancelledLock->release();
    }

    expect(DataTableStatusStore::get('export', 'export-locked')['processed'])->toBe(5);
});

test('a lock held by someone else for too long means the callback does not run', function () {
    $lock = Cache::lock('datatable-status:busy:lock', 10);
    $lock->get();
    DataTableStatusStore::$lockWaitSeconds = 0;

    try {
        expect(DataTableStatusStore::exclusively('export', 'busy', fn () => 'ran'))->toBeNull();
    } finally {
        DataTableStatusStore::$lockWaitSeconds = 5;
        $lock->release();
    }

    expect(DataTableStatusStore::exclusively('export', 'busy', fn () => 'ran'))->toBe('ran');
});

test('a cancel that cannot get the lock in time still goes in', function () {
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

    expect(DataTableStatusStore::isCancelled('export', 'export-cancel-locked'))->toBeTrue();
});

test('a job still processing when handed out again after its timeout was abandoned', function () {
    config(['queue.connections.database.retry_after' => 700]);
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('export', 'export-dead');
        DataTableStatusStore::update('export', 'export-dead', ['processed' => 10]);

        expect(DataTableStatusStore::looksAbandoned('export', 'export-dead', 'database', timeout: 600))->toBeTrue();
        expect(DataTableStatusStore::looksAbandoned('export', 'export-dead', 'database', timeout: 900))->toBeFalse();
    } finally {
        Carbon::setTestNow();
    }
});

test('a job is taken for dead exactly retry after seconds after its last heartbeat', function () {
    config(['queue.connections.database.retry_after' => 90]);
    Carbon::setTestNow($start = Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('export', 'heartbeat', queued: false);
        DataTableStatusStore::update('export', 'heartbeat', ['processed' => 1]);

        Carbon::setTestNow($start->copy()->addSeconds(89));
        expect(DataTableStatusStore::looksAbandoned('export', 'heartbeat', 'database'))->toBeFalse();

        Carbon::setTestNow($start->copy()->addSeconds(90));
        expect(DataTableStatusStore::looksAbandoned('export', 'heartbeat', 'database'))->toBeTrue();
    } finally {
        Carbon::setTestNow();
    }
});

test('a retry after equal to the timeout does not prove the first run is over', function () {
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('export', 'equal', queued: false);
        DataTableStatusStore::update('export', 'equal', ['processed' => 1]);

        config(['queue.connections.database.retry_after' => 600]);
        expect(DataTableStatusStore::looksAbandoned('export', 'equal', 'database', timeout: 600))->toBeFalse();

        config(['queue.connections.database.retry_after' => 601]);
        expect(DataTableStatusStore::looksAbandoned('export', 'equal', 'database', timeout: 600))->toBeTrue();
    } finally {
        Carbon::setTestNow();
    }
});

test('a job without a timeout is judged by its heartbeat', function () {
    config(['queue.connections.database.retry_after' => 700]);
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('export', 'no-timeout', queued: false);
        DataTableStatusStore::update('export', 'no-timeout', ['processed' => 1]);

        expect(DataTableStatusStore::looksAbandoned('export', 'no-timeout', 'database', timeout: 0))->toBeFalse();
    } finally {
        Carbon::setTestNow();
    }
});

test('a failed job status is not overwritten by a run that still goes on', function () {
    DataTableStatusStore::start('export', 'export-failed');
    DataTableStatusStore::fail('export', 'export-failed');

    expect(DataTableStatusStore::update('export', 'export-failed', ['processed' => 10]))->toBeFalse();
    expect(DataTableStatusStore::finish('export', 'export-failed', ['path' => 'x.csv']))->toBeFalse();
    expect(DataTableStatusStore::get('export', 'export-failed')['status'])->toBe('failed');
});

test('a job that says how long it will be silent is not taken for dead meanwhile', function () {
    config(['queue.connections.database.retry_after' => 90, 'datatable.import.job_status.ttl' => 200]);
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('import', 'atomic', queued: false);
        DataTableStatusStore::update('import', 'atomic', ['processed' => 0], aliveFor: 900);

        // Past retry_after and past the status ttl, but still inside what it said: alive, its status kept.
        Carbon::setTestNow(now()->addSeconds(600));

        expect(DataTableStatusStore::get('import', 'atomic')['status'])->toBe('processing');
        expect(DataTableStatusStore::looksAbandoned('import', 'atomic', 'database'))->toBeFalse();

        // Silent past what it said, and retry_after more: dead.
        Carbon::setTestNow(now()->addSeconds(400));

        expect(DataTableStatusStore::looksAbandoned('import', 'atomic', 'database'))->toBeTrue();
    } finally {
        Carbon::setTestNow();
    }
});

test('an error report is handed out once and the import stays finished', function () {
    DataTableStatusStore::finish('import', 'with-report', [
        'created' => 1,
        'errorCount' => 1,
        'errorReportPath' => 'datatable-imports/with-report-errors.csv',
        'errorReportDisk' => 'local',
    ]);

    $claimed = DataTableStatusStore::claimErrorReport('with-report');

    expect($claimed['errorReportPath'])->toBe('datatable-imports/with-report-errors.csv');
    expect($claimed['errorReportDisk'])->toBe('local');
    expect(DataTableStatusStore::claimErrorReport('with-report'))->toBeNull();
    expect(DataTableStatusStore::get('import', 'with-report'))->toBe(['status' => 'finished', 'created' => 1, 'errorCount' => 1]);
});

test('a job that is not processing is never taken for abandoned', function () {
    DataTableStatusStore::finish('export', 'export-done', ['path' => 'datatable-exports/export-done.csv']);

    expect(DataTableStatusStore::looksAbandoned('export', 'export-unknown', 'database', timeout: 600))->toBeFalse();
    expect(DataTableStatusStore::looksAbandoned('export', 'export-done', 'database', timeout: 600))->toBeFalse();
});

test('only a running job can be cancelled', function () {
    DataTableStatusStore::finish('export', 'done', ['path' => 'x.csv']);
    DataTableStatusStore::cancel('export', 'done');

    expect(DataTableStatusStore::get('export', 'done')['status'])->toBe('finished');
    expect(DataTableStatusStore::isCancelled('export', 'done'))->toBeFalse();
});

test('a cancel is never overwritten by the jobs own writes', function () {
    DataTableStatusStore::start('export', 'raced');
    DataTableStatusStore::cancel('export', 'raced');

    expect(DataTableStatusStore::update('export', 'raced', ['processed' => 10]))->toBeFalse();
    expect(DataTableStatusStore::finish('export', 'raced', ['path' => 'x.csv']))->toBeFalse();
    DataTableStatusStore::fail('export', 'raced');

    expect(DataTableStatusStore::get('export', 'raced'))->toBe(['status' => 'cancelled']);
});

test('a queued job keeps its status longer than a finished one', function () {
    config(['datatable.import.job_status.ttl' => 60, 'datatable.import.job_status.queued_ttl' => 3600]);

    DataTableStatusStore::start('import', 'waiting');
    DataTableStatusStore::start('import', 'running');
    DataTableStatusStore::update('import', 'running', ['processed' => 1]);

    $this->travel(10)->minutes();

    expect(DataTableStatusStore::get('import', 'waiting')['status'])->toBe('processing');
    expect(DataTableStatusStore::get('import', 'running'))->toBeNull();
});

test('a queued status never lives shorter than a running one', function () {
    config(['datatable.export.job_status.ttl' => 7200, 'datatable.export.job_status.queued_ttl' => 60]);

    DataTableStatusStore::start('export', 'queued', queued: false);

    $this->travel(120)->seconds();

    expect(DataTableStatusStore::get('export', 'queued')['status'])->toBe('processing');
});

test('a config without job status ttls keeps an hour and a day', function () {
    config(['datatable.export.job_status' => ['cache_store' => null]]);

    expect(DataTableStatusStore::ttl('export'))->toBe(3600);

    DataTableStatusStore::start('export', 'defaults', queued: false);
    $this->travel(86399)->seconds();

    expect(DataTableStatusStore::get('export', 'defaults')['status'])->toBe('processing');
});

test('a negative alive for is ignored', function () {
    config(['queue.connections.database.retry_after' => 90, 'datatable.export.job_status.ttl' => 100]);
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0));

    try {
        DataTableStatusStore::start('export', 'negative', queued: false);
        DataTableStatusStore::update('export', 'negative', ['processed' => 1], aliveFor: -1000);

        expect(DataTableStatusStore::looksAbandoned('export', 'negative', 'database'))->toBeFalse();

        Carbon::setTestNow(now()->addSeconds(50));

        expect(DataTableStatusStore::get('export', 'negative')['status'])->toBe('processing');
    } finally {
        Carbon::setTestNow();
    }
});

test('only whoever started a job owns it', function () {
    $user = new User;
    $user->id = 7;
    $this->actingAs($user);

    DataTableStatusStore::start('export', 'mine');

    expect(DataTableStatusStore::currentOwner())->toBe('user:web:7');
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'mine'))->toBeTrue();

    // An owner no longer known (evicted from the cache) is nobody.
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'started-elsewhere'))->toBeFalse();

    $other = new User;
    $other->id = 8;
    $this->actingAs($other);

    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'mine'))->toBeFalse();
});

test('a job owner is looked up with the guard it was started with', function () {
    config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);

    $user = new User;
    $user->id = 7;
    $this->actingAs($user, 'admin');
    Auth::shouldUse('admin');

    DataTableStatusStore::start('export', 'admin-export');

    // The download route's default guard ("web") has no user: the "admin" one still does.
    Auth::shouldUse('web');

    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'admin-export'))->toBeTrue();

    // The same id under another guard is another user.
    Cache::put('datatable-status:web-export:owner', 'user:web:7');
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'web-export'))->toBeFalse();

    // A guard that is no longer configured owns nothing.
    Cache::put('datatable-status:gone-export:owner', 'user:gone:7');
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'gone-export'))->toBeFalse();
});

test('a job started outside of a request is anyones to download', function () {
    DataTableStatusStore::start('export', 'console', queued: false);

    expect(DataTableStatusStore::currentOwner())->toBeNull();
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'console'))->toBeTrue();
});

test('the owner lives as long as the status the job keeps alive', function () {
    config(['datatable.export.job_status.ttl' => 60, 'datatable.export.job_status.queued_ttl' => 120]);

    DataTableStatusStore::start('export', 'long', queued: false);

    $this->travel(100)->seconds();
    DataTableStatusStore::update('export', 'long', ['processed' => 1]);

    $this->travel(100)->seconds();
    DataTableStatusStore::finish('export', 'long', ['path' => 'x.csv']);

    $this->travel(50)->seconds();

    expect(DataTableStatusStore::get('export', 'long')['status'])->toBe('finished');
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'long'))->toBeTrue();
});

test('a guest owns a job through a hash of their session id', function () {
    $session = app('session')->driver();
    $session->start();

    DataTableStatusStore::start('export', 'guest', queued: false);

    $owner = Cache::get('datatable-status:guest:owner');

    expect($owner)->toBe('session:'.hash('sha256', $session->getId()));
    $this->assertStringNotContainsString($session->getId(), $owner);
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'guest'))->toBeTrue();
});

test('forgetting a status forgets its owner and heartbeat', function () {
    DataTableStatusStore::start('export', 'forgotten', queued: false);
    DataTableStatusStore::update('export', 'forgotten', ['processed' => 1]);

    DataTableStatusStore::forget('export', 'forgotten');

    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'forgotten'))->toBeFalse();
    expect(Cache::get('datatable-status:forgotten:owner'))->toBeNull();
    expect(Cache::get('datatable-status:forgotten:heartbeat'))->toBeNull();
});

test('a finished jobs owner goes with its status', function () {
    config(['datatable.export.job_status.ttl' => 60, 'datatable.export.job_status.queued_ttl' => 3600]);

    DataTableStatusStore::start('export', 'short', queued: false);
    DataTableStatusStore::finish('export', 'short', ['path' => 'x.csv']);

    $this->travel(61)->seconds();

    expect(DataTableStatusStore::get('export', 'short'))->toBeNull();
    expect(DataTableStatusStore::isOwnedByCurrentOwner('export', 'short'))->toBeFalse();
});
