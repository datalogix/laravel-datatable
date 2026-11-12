<?php

namespace Datalogix\DataTable\Support;

use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
            QueueSetup::warnAboutUnsharedSetup($type);
        }

        $ttl = static::queuedTtl($type);

        static::put($type, $id, ['status' => 'processing'], $ttl);
        static::store($type)->put(static::key($id).':owner', static::currentOwner() ?? 'anyone', now()->addSeconds($ttl));
    }

    /**
     * Who the request comes from: the user with the guard they are logged in with, or the session of a guest
     * (hashed, it is a secret). Null outside of a request (a queue worker).
     */
    public static function currentOwner(): ?string
    {
        if (($user = AuthContext::capture()) !== null) {
            return "user:{$user['guard']}:{$user['id']}";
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
        $owner = static::store($type)->get(static::key($id).':owner');

        if (! is_string($owner) || ! str_starts_with($owner, 'user:')) {
            return $owner === 'anyone' || ($owner !== null && $owner === static::currentOwner());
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
     * with pcntl: with retry_after above it (as QueueSetup::warnAboutUnsharedSetup() asks), the first run is over by then,
     * whatever its last heartbeat. Otherwise it may still be at work, and only one that hasn't said it was alive
     * for retry_after is taken for dead.
     */
    public static function looksAbandoned(string $type, string $id, ?string $connection, ?int $timeout = null): bool
    {
        if ((static::get($type, $id)['status'] ?? null) !== 'processing') {
            return false;
        }

        $retryAfter = QueueSetup::retryAfter($connection);

        if ($timeout !== null && $timeout > 0 && $retryAfter > $timeout && extension_loaded('pcntl')) {
            return true;
        }

        $heartbeat = static::lastHeartbeat($type, $id);

        return $heartbeat === null || now()->getTimestamp() - $heartbeat >= $retryAfter;
    }

    /**
     * When the job last said it was alive (see update()), as a timestamp; null when it never did.
     */
    protected static function lastHeartbeat(string $type, string $id): ?int
    {
        return static::store($type)->get(static::key($id).':heartbeat');
    }

    protected static function queuedTtl(string $type): int
    {
        return max((int) config("datatable.{$type}.job_status.queued_ttl", 86400), static::ttl($type));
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
        $ttl = static::ttl($type) + max(0, (int) $aliveFor);

        if (! static::putUnlessCancelled($type, $id, ['status' => 'processing', ...$data], $ttl)) {
            return false;
        }

        $expiresAt = now()->addSeconds(max(static::queuedTtl($type), $ttl));

        static::store($type)->put(static::key($id).':heartbeat', now()->getTimestamp() + max(0, (int) $aliveFor), $expiresAt);
        static::keepOwner($type, $id, $expiresAt);

        return true;
    }

    /**
     * False when the job was cancelled meanwhile: the status stays "cancelled", and the job removes its file.
     */
    public static function finish(string $type, string $id, array $data): bool
    {
        if (! static::putUnlessCancelled($type, $id, ['status' => 'finished', ...$data])) {
            return false;
        }

        static::keepOwner($type, $id, now()->addSeconds(static::ttl($type)));

        return true;
    }

    /**
     * The owner lives as long as the status it guards: a status kept alive by the job must not outlive it.
     */
    protected static function keepOwner(string $type, string $id, DateTimeInterface $expiresAt): void
    {
        $store = static::store($type);
        $owner = $store->get(static::key($id).':owner');

        if ($owner !== null) {
            $store->put(static::key($id).':owner', $owner, $expiresAt);
        }
    }

    /**
     * @param  array{0: string, 1: array<string, string>}|null  $message  Why, untranslated (see DataTableJobException::userMessage()).
     */
    public static function fail(string $type, string $id, ?array $message = null): void
    {
        static::putUnlessCancelled($type, $id, array_filter(['status' => 'failed', 'message' => $message]));
    }

    /**
     * Read and written under the lock cancel() takes too: otherwise a cancel landing between the job's own
     * check and its write would be overwritten. A lock that can't be had in time doesn't hold the job up. Nor
     * is a failed job's status overwritten: a run taken for dead (see looksAbandoned()) that still goes on stops.
     */
    protected static function putUnlessCancelled(string $type, string $id, array $data, ?int $ttl = null): bool
    {
        $written = static::exclusively($type, $id, static function () use ($type, $id, $data, $ttl): bool {
            if (static::isStopped($type, $id)) {
                return false;
            }

            static::put($type, $id, $data, $ttl);

            return true;
        });

        // Not had in time: written all the same rather than holding the job up, but never over a cancel.
        if ($written === null) {
            if (static::isStopped($type, $id)) {
                return false;
            }

            static::put($type, $id, $data, $ttl);

            return true;
        }

        return $written;
    }

    /**
     * Cancelled or failed: no write of the job's may land on it any more.
     */
    protected static function isStopped(string $type, string $id): bool
    {
        return in_array(static::get($type, $id)['status'] ?? null, ['cancelled', 'failed'], true);
    }

    /**
     * The failure message of a status, in the current locale, or $default when it has none.
     *
     * @param  array<string, mixed>|null  $status
     */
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
            if ((static::get($type, $id)['status'] ?? null) === 'processing') {
                static::put($type, $id, ['status' => 'cancelled'], static::queuedTtl($type));
            }

            return true;
        };

        // A lock not had in time is no reason to drop the user's cancel: it goes in without it.
        if (static::exclusively($type, $id, $cancel) === null) {
            $cancel();
        }
    }

    public static function isCancelled(string $type, string $id): bool
    {
        return (static::get($type, $id)['status'] ?? null) === 'cancelled';
    }

    /**
     * The status and what the job wrote with it (processed, path, created...).
     *
     * @return array{status: 'processing'|'finished'|'failed'|'cancelled', message?: array{0: string, 1: array<string, string>}, ...}|null
     */
    public static function get(string $type, string $id): ?array
    {
        return static::store($type)->get(static::key($id));
    }

    /**
     * The finished status of $id, taken by exactly one caller: a double click on Download can't hand the same
     * file out twice (the second one would find it deleted). The lock is held while the status is read and
     * forgotten; whoever waits longer than that for it gets nothing, the other caller has the file.
     */
    public static function claim(string $type, string $id): ?array
    {
        return static::exclusively($type, $id, static function () use ($type, $id): ?array {
            $data = static::get($type, $id);

            if ($data === null || $data['status'] !== 'finished') {
                return null;
            }

            // The owner stays until it expires: a second try is told the file is gone, not that it isn't theirs.
            static::store($type)->forget(static::key($id));

            return $data;
        });
    }

    /**
     * Puts back a status claim() or claimErrorReport() took, for a download that didn't reach the user.
     */
    public static function unclaim(string $type, string $id, array $status): void
    {
        static::put($type, $id, $status);
        static::keepOwner($type, $id, now()->addSeconds(static::ttl($type)));
    }

    /**
     * The finished import status of $id with its error report, handed out once: the report's path and disk
     * are taken off the status (under the lock, so a double click can't hand it out twice). Null when there
     * is no report to hand out.
     */
    public static function claimErrorReport(string $id): ?array
    {
        return static::exclusively('import', $id, static function () use ($id): ?array {
            $status = static::get('import', $id);

            if (empty($status['errorReportPath'])) {
                return null;
            }

            static::put('import', $id, ['status' => 'finished', ...Arr::except($status, ['status', 'errorReportPath', 'errorReportDisk'])]);

            return $status;
        });
    }

    /**
     * Runs $callback holding $id's lock. A store with no locks at all runs it without one; a lock held by
     * someone else for longer than a few seconds means they are on it, and $callback is not run (null).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T|null
     */
    public static function exclusively(string $type, string $id, Closure $callback): mixed
    {
        $store = static::store($type)->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            return $store->lock(static::key($id).':lock', 10)->block(static::$lockWaitSeconds, $callback);
        } catch (LockTimeoutException) {
            return null;
        }
    }

    public static function forget(string $type, string $id): void
    {
        $store = static::store($type);

        $store->forget(static::key($id));
        $store->forget(static::key($id).':owner');
        $store->forget(static::key($id).':heartbeat');
    }

    protected static function put(string $type, string $id, array $data, ?int $ttl = null): void
    {
        static::store($type)->put(static::key($id), $data, now()->addSeconds($ttl ?? static::ttl($type)));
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
