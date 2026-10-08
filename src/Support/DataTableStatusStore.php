<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DataTableStatusStore
{
    public static function start(string $type, string $id): void
    {
        self::warnIfTheWorkerCantShareIt($type);
        self::put($type, $id, ['status' => 'processing']);
    }

    /**
     * The job writes its status from the queue worker, another process: an "array" cache lives and dies
     * with each process, so the page would wait for a status that never arrives.
     */
    protected static function warnIfTheWorkerCantShareIt(string $type): void
    {
        $store = config("datatable.{$type}.job_status.cache_store") ?? config('cache.default');
        $connection = config("datatable.{$type}.queue.connection") ?? config('queue.default');

        if (config("cache.stores.{$store}.driver") === 'array' && config("queue.connections.{$connection}.driver") !== 'sync') {
            Log::warning("The DataTable {$type} status is kept in the [{$store}] cache store, which uses the array driver: the queued job runs in another process and its status will never reach the page. Set datatable.{$type}.job_status.cache_store to a shared store (redis, database, file...).");
        }
    }

    public static function update(string $type, string $id, array $data): void
    {
        self::put($type, $id, ['status' => 'processing', ...$data]);
    }

    public static function finish(string $type, string $id, array $data): void
    {
        self::put($type, $id, ['status' => 'finished', ...$data]);
    }

    /**
     * @param  array{0: string, 1: array<string, string>}|null  $message  Why, untranslated (see DataTableJobException::userMessage()).
     */
    public static function fail(string $type, string $id, ?array $message = null): void
    {
        self::put($type, $id, array_filter(['status' => 'failed', 'message' => $message]));
    }

    /**
     * The failure message of a status, in the current locale, or $default when it has none.
     */
    public static function failureMessage(?array $status, string $default): string
    {
        [$message, $replace] = $status['message'] ?? [$default, []];

        return __($message, $replace);
    }

    public static function get(string $type, string $id): ?array
    {
        return self::store($type)->get(self::key($id));
    }

    public static function claim(string $type, string $id): ?array
    {
        $store = self::store($type);

        $consume = function () use ($type, $id): ?array {
            $data = self::get($type, $id);

            if (! $data || ($data['status'] ?? null) !== 'finished') {
                return null;
            }

            self::forget($type, $id);

            return $data;
        };

        try {
            return $store->lock(self::key($id).':lock', 10)->block(2, $consume);
        } catch (\Throwable) {
            return $consume();
        }
    }

    public static function forget(string $type, string $id): void
    {
        self::store($type)->forget(self::key($id));
    }

    protected static function put(string $type, string $id, array $data): void
    {
        self::store($type)->put(
            self::key($id),
            $data,
            now()->addSeconds((int) config("datatable.{$type}.job_status.ttl", 3600)),
        );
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
