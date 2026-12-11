<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Support\Facades\Log;

/**
 * What the queue and the cache an export or import job uses say about how it will run: its timeout, when the
 * queue hands it to another worker, and whether its status can reach the page at all.
 */
class QueueSetup
{
    /**
     * The job's timeout when `datatable.{type}.queue.timeout` doesn't set one.
     */
    public const DEFAULT_TIMEOUTS = ['export' => 600, 'import' => 900];

    public static function timeout(string $type): int
    {
        return (int) config("datatable.{$type}.queue.timeout", static::DEFAULT_TIMEOUTS[$type]);
    }

    /**
     * Seconds after which $connection hands a job still running to another worker (60 when it doesn't set one, as
     * the database, redis and beanstalkd connectors do).
     */
    public static function retryAfter(?string $connection): int
    {
        $connection ??= config('queue.default');

        return (int) (config("queue.connections.{$connection}.retry_after") ?? 60);
    }

    /**
     * The job writes its status from the queue worker, another process: an "array" cache lives and dies with
     * each process, so the page would wait for a status that never arrives. And a job still running when
     * retry_after runs out is handed to another worker as well.
     */
    public static function warnAboutUnsharedSetup(string $type): void
    {
        $store = config("datatable.{$type}.job_status.cache_store") ?? config('cache.default');
        $connection = config("datatable.{$type}.queue.connection") ?? config('queue.default');

        $driver = config("queue.connections.{$connection}.driver");

        if (config("cache.stores.{$store}.driver") === 'array' && $driver !== 'sync') {
            Log::warning("The DataTable {$type} status is kept in the [{$store}] cache store, which uses the array driver: the queued job runs in another process and its status will never reach the page. Set datatable.{$type}.job_status.cache_store to a shared store (redis, database, file...).");
        }

        $timeout = static::timeout($type);
        $hasRetryAfter = config("queue.connections.{$connection}.retry_after") !== null
            || in_array($driver, ['database', 'redis', 'beanstalkd'], true);
        $retryAfter = static::retryAfter($connection);

        if ($driver !== 'sync' && $hasRetryAfter && $retryAfter <= $timeout) {
            Log::warning("The DataTable {$type} job may run for up to {$timeout} seconds (datatable.{$type}.queue.timeout), but the [{$connection}] queue connection hands a job to another worker after {$retryAfter} seconds (retry_after): set retry_after above the timeout, or lower the timeout.");
        }
    }
}
