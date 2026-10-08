<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Illuminate\Contracts\Cache\Store;

/**
 * A minimal cache store that deliberately does NOT implement
 * Illuminate\Contracts\Cache\LockProvider, so that Cache::store(...)->lock(...)
 * fails with an error, exercising DataTableStatusStore::claim()'s fallback
 * branch (its try/catch around the atomic lock).
 */
class NonLockingCacheStore implements Store
{
    protected static array $items = [];

    public function get($key)
    {
        $item = static::$items[$key] ?? null;

        if ($item === null) {
            return null;
        }

        if ($item['expiresAt'] !== null && $item['expiresAt'] < time()) {
            unset(static::$items[$key]);

            return null;
        }

        return $item['value'];
    }

    public function many(array $keys)
    {
        return array_combine($keys, array_map(fn ($key) => $this->get($key), $keys));
    }

    public function put($key, $value, $seconds)
    {
        static::$items[$key] = [
            'value' => $value,
            'expiresAt' => $seconds > 0 ? time() + $seconds : null,
        ];

        return true;
    }

    public function putMany(array $values, $seconds)
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $seconds);
        }

        return true;
    }

    public function increment($key, $value = 1)
    {
        $current = (int) $this->get($key);
        $this->put($key, $current + $value, 0);

        return $current + $value;
    }

    public function decrement($key, $value = 1)
    {
        return $this->increment($key, -$value);
    }

    public function forever($key, $value)
    {
        return $this->put($key, $value, 0);
    }

    public function touch($key, $seconds)
    {
        return false;
    }

    public function forget($key)
    {
        unset(static::$items[$key]);

        return true;
    }

    public function flush()
    {
        static::$items = [];

        return true;
    }

    public function getPrefix()
    {
        return '';
    }
}
