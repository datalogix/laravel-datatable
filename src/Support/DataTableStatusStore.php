<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class DataTableStatusStore
{
    /**
     * How long exclusively() waits for a lock someone else holds.
     */
    public static int $lockWaitSeconds = 5;

    /**
     * Marks a job as queued. Its status lives for `job_status.queued_ttl` (a day by default) rather than `ttl`:
     * a job may wait in a busy queue for longer than that, and datatable:prune-files keeps its files for as
     * long as its status exists.
     */
    public static function start(string $type, string $id, bool $queued = true): void
    {
        // Run in the request itself, nothing waits on a worker: no queue setup to warn about.
        if ($queued) {
            self::warnIfTheWorkerCantShareIt($type);
        }

        $ttl = self::queuedTtl($type);

        self::put($type, $id, ['status' => 'processing'], $ttl);
        self::store($type)->put(self::key($id).':owner', self::currentOwner() ?? 'anyone', now()->addSeconds($ttl));
    }

    /**
     * Who the request comes from: the user with the guard they are logged in with, or the session of a guest
     * (hashed, it is a secret). Null outside of a request (a queue worker).
     */
    public static function currentOwner(): ?string
    {
        $guard = Auth::getDefaultDriver();

        if (($user = Auth::guard($guard)->id()) !== null) {
            return "user:{$guard}:{$user}";
        }

        return app()->bound('session') && app('session')->isStarted() ? 'session:'.hash('sha256', app('session')->getId()) : null;
    }

    /**
     * Whether whoever makes this request started job $id: only they may download what it made. The user is
     * looked up with the guard they started it with, which needn't be the download route's default one. A job
     * whose owner is no longer known (evicted from the cache) is nobody's.
     */
    public static function isOwnedByCurrentOwner(string $type, string $id): bool
    {
        $owner = self::store($type)->get(self::key($id).':owner');

        if (! is_string($owner) || ! str_starts_with($owner, 'user:')) {
            return $owner === 'anyone' || ($owner !== null && $owner === self::currentOwner());
        }

        [, $guard, $user] = explode(':', $owner, 3);

        try {
            return (string) Auth::guard($guard)->id() === $user;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Whether a job still marked as processing was left by a worker that died, asked when the queue hands the job
     * out again, retry_after after it handed it out. A run can't outlive its $timeout, which the worker enforces
     * with pcntl: with retry_after above it (as warnIfTheWorkerCantShareIt() asks), the first run is over by then,
     * whatever its last heartbeat. Otherwise it may still be at work, and only one that hasn't said it was alive
     * for retry_after is taken for dead.
     */
    public static function looksAbandoned(string $type, string $id, ?string $connection, ?int $timeout = null): bool
    {
        if ((self::get($type, $id)['status'] ?? null) !== 'processing') {
            return false;
        }

        $retryAfter = (int) (config('queue.connections.'.($connection ?? config('queue.default')).'.retry_after') ?? 90);

        if ($timeout !== null && $timeout > 0 && $retryAfter > $timeout && extension_loaded('pcntl')) {
            return true;
        }

        $heartbeat = self::lastHeartbeat($type, $id);

        return $heartbeat === null || now()->getTimestamp() - $heartbeat >= $retryAfter;
    }

    /**
     * When the job last said it was alive (see update()), as a timestamp; null when it never did.
     */
    public static function lastHeartbeat(string $type, string $id): ?int
    {
        return self::store($type)->get(self::key($id).':heartbeat');
    }

    protected static function queuedTtl(string $type): int
    {
        return max((int) config("datatable.{$type}.job_status.queued_ttl", 86400), self::ttl($type));
    }

    /**
     * The job writes its status from the queue worker, another process: an "array" cache lives and dies
     * with each process, so the page would wait for a status that never arrives.
     */
    protected static function warnIfTheWorkerCantShareIt(string $type): void
    {
        $store = config("datatable.{$type}.job_status.cache_store") ?? config('cache.default');
        $connection = config("datatable.{$type}.queue.connection") ?? config('queue.default');

        $driver = config("queue.connections.{$connection}.driver");

        if (config("cache.stores.{$store}.driver") === 'array' && $driver !== 'sync') {
            Log::warning("The DataTable {$type} status is kept in the [{$store}] cache store, which uses the array driver: the queued job runs in another process and its status will never reach the page. Set datatable.{$type}.job_status.cache_store to a shared store (redis, database, file...).");
        }

        // A job still running when retry_after runs out is handed to another worker as well.
        $timeout = (int) config("datatable.{$type}.queue.timeout", $type === 'import' ? 900 : 600);
        $retryAfter = config("queue.connections.{$connection}.retry_after");

        if ($driver !== 'sync' && $retryAfter !== null && (int) $retryAfter <= $timeout) {
            Log::warning("The DataTable {$type} job may run for up to {$timeout} seconds (datatable.{$type}.queue.timeout), but the [{$connection}] queue connection hands a job to another worker after {$retryAfter} seconds (retry_after): set retry_after above the timeout, or lower the timeout.");
        }
    }

    /**
     * The job's progress. False when the job was cancelled meanwhile: the status stays "cancelled".
     *
     * @param  int|null  $aliveFor  Seconds the job will go without another update (an atomic import, which can't
     *                              write from inside its transaction): it isn't taken for dead, nor its status
     *                              let expire, before then.
     */
    public static function update(string $type, string $id, array $data, ?int $aliveFor = null): bool
    {
        $ttl = self::ttl($type) + max(0, (int) $aliveFor);

        if (! self::putUnlessCancelled($type, $id, ['status' => 'processing', ...$data], $ttl)) {
            return false;
        }

        $expiresAt = now()->addSeconds(max(self::queuedTtl($type), $ttl));

        self::store($type)->put(self::key($id).':heartbeat', now()->getTimestamp() + max(0, (int) $aliveFor), $expiresAt);
        self::keepOwner($type, $id, $expiresAt);

        return true;
    }

    /**
     * False when the job was cancelled meanwhile: the status stays "cancelled", and the job removes its file.
     */
    public static function finish(string $type, string $id, array $data): bool
    {
        if (! self::putUnlessCancelled($type, $id, ['status' => 'finished', ...$data])) {
            return false;
        }

        self::keepOwner($type, $id, now()->addSeconds(self::ttl($type)));

        return true;
    }

    /**
     * The owner lives as long as the status it guards: a status kept alive by the job must not outlive it.
     */
    protected static function keepOwner(string $type, string $id, \DateTimeInterface $expiresAt): void
    {
        $store = self::store($type);
        $owner = $store->get(self::key($id).':owner');

        if ($owner !== null) {
            $store->put(self::key($id).':owner', $owner, $expiresAt);
        }
    }

    /**
     * @param  array{0: string, 1: array<string, string>}|null  $message  Why, untranslated (see DataTableJobException::userMessage()).
     */
    public static function fail(string $type, string $id, ?array $message = null): void
    {
        self::putUnlessCancelled($type, $id, array_filter(['status' => 'failed', 'message' => $message]));
    }

    /**
     * Read and written under the lock cancel() takes too: otherwise a cancel landing between the job's own
     * check and its write would be overwritten. A lock that can't be had in time doesn't hold the job up. Nor
     * is a failed job's status overwritten: a run taken for dead (see looksAbandoned()) that still goes on stops.
     */
    protected static function putUnlessCancelled(string $type, string $id, array $data, ?int $ttl = null): bool
    {
        $written = self::exclusively($type, $id, static function () use ($type, $id, $data, $ttl): bool {
            if (self::isStopped($type, $id)) {
                return false;
            }

            self::put($type, $id, $data, $ttl);

            return true;
        });

        // Not had in time: written all the same rather than holding the job up, but never over a cancel.
        if ($written === null) {
            if (self::isStopped($type, $id)) {
                return false;
            }

            self::put($type, $id, $data, $ttl);

            return true;
        }

        return $written;
    }

    /**
     * The failure message of a status, in the current locale, or $default when it has none.
     */
    protected static function isStopped(string $type, string $id): bool
    {
        return in_array(self::get($type, $id)['status'] ?? null, ['cancelled', 'failed'], true);
    }

    public static function failureMessage(?array $status, string $default): string
    {
        [$message, $replace] = $status['message'] ?? [$default, []];

        return __($message, $replace);
    }

    /**
     * Asks a running job to stop: it checks between chunks (see isCancelled()) and leaves no file behind.
     * Only a job still processing can be cancelled; a finished or failed one keeps its status.
     */
    public static function cancel(string $type, string $id): void
    {
        $cancel = static function () use ($type, $id): bool {
            // Kept as long as a queued job's status: one still waiting must find it when it starts.
            if ((self::get($type, $id)['status'] ?? null) === 'processing') {
                self::put($type, $id, ['status' => 'cancelled'], self::queuedTtl($type));
            }

            return true;
        };

        // A lock not had in time is no reason to drop the user's cancel: it goes in without it.
        if (self::exclusively($type, $id, $cancel) === null) {
            $cancel();
        }
    }

    public static function isCancelled(string $type, string $id): bool
    {
        return (self::get($type, $id)['status'] ?? null) === 'cancelled';
    }

    public static function get(string $type, string $id): ?array
    {
        return self::store($type)->get(self::key($id));
    }

    /**
     * The finished status of $id, taken by exactly one caller: a double click on Download can't hand the same
     * file out twice (the second one would find it deleted). The lock is held while the status is read and
     * forgotten; whoever waits longer than that for it gets nothing, the other caller has the file.
     */
    public static function claim(string $type, string $id): ?array
    {
        return self::exclusively($type, $id, function () use ($type, $id): ?array {
            $data = self::get($type, $id);

            if (! $data || ($data['status'] ?? null) !== 'finished') {
                return null;
            }

            // The owner stays until it expires: a second try is told the file is gone, not that it isn't theirs.
            self::store($type)->forget(self::key($id));

            return $data;
        });
    }

    /**
     * Puts back a status claim() or claimErrorReport() took, for a download that didn't reach the user.
     */
    public static function unclaim(string $type, string $id, array $status): void
    {
        self::put($type, $id, $status);
    }

    /**
     * The finished import status of $id with its error report, handed out once: the report's path and disk
     * are taken off the status (under the lock, so a double click can't hand it out twice). Null when there
     * is no report to hand out.
     */
    public static function claimErrorReport(string $id): ?array
    {
        return self::exclusively('import', $id, static function () use ($id): ?array {
            $status = self::get('import', $id);

            if (empty($status['errorReportPath'])) {
                return null;
            }

            self::put('import', $id, ['status' => 'finished', ...Arr::except($status, ['status', 'errorReportPath', 'errorReportDisk'])]);

            return $status;
        });
    }

    /**
     * Runs $callback holding $id's lock. A store with no locks at all runs it without one; a lock held by
     * someone else for longer than a few seconds means they are on it, and $callback is not run (null).
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T|null
     */
    public static function exclusively(string $type, string $id, \Closure $callback): mixed
    {
        $store = self::store($type)->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            return $store->lock(self::key($id).':lock', 10)->block(self::$lockWaitSeconds, $callback);
        } catch (LockTimeoutException) {
            return null;
        }
    }

    public static function forget(string $type, string $id): void
    {
        $store = self::store($type);

        $store->forget(self::key($id));
        $store->forget(self::key($id).':owner');
        $store->forget(self::key($id).':heartbeat');
    }

    protected static function put(string $type, string $id, array $data, ?int $ttl = null): void
    {
        self::store($type)->put(self::key($id), $data, now()->addSeconds($ttl ?? self::ttl($type)));
    }

    protected static function ttl(string $type): int
    {
        return (int) config("datatable.{$type}.job_status.ttl", 3600);
    }

    protected static function store(string $type): Repository
    {
        return Cache::store(config("datatable.{$type}.job_status.cache_store"));
    }

    protected static function key(string $id): string
    {
        return "datatable-status:{$id}";
    }
}
