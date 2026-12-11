<?php

namespace Datalogix\DataTable\Concerns;

use Closure;

/**
 * App-wide defaults: DataTableBuilder::configureUsing(fn ($table) => $table->perPage(25)) in a service provider's
 * boot() runs for every table made after it, and TextColumn::configureUsing(...) for every text column (or
 * Column::configureUsing(...) for every column). Run when the object is made, so what the table or the column
 * sets itself still wins.
 */
trait Configurable
{
    /**
     * @var array<class-string, array<int, Closure>>
     */
    protected static array $configurations = [];

    /**
     * @param  Closure(static): mixed  $callback
     */
    public static function configureUsing(Closure $callback): void
    {
        static::$configurations[static::class][] = $callback;
    }

    /**
     * Forgets every configureUsing() callback (between tests, say).
     */
    public static function flushConfigurations(): void
    {
        static::$configurations = [];
    }

    protected function applyConfigurations(): static
    {
        foreach (static::$configurations as $class => $callbacks) {
            if ($this instanceof $class) {
                foreach ($callbacks as $callback) {
                    $callback($this);
                }
            }
        }

        return $this;
    }
}
