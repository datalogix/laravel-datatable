<?php

namespace Datalogix\DataTable\Support;

use LogicException;

class OptionalDependency
{
    public static function isAvailable(string $class): bool
    {
        return class_exists($class);
    }

    public static function require(string $class, string $package, string $context): void
    {
        if (! static::isAvailable($class)) {
            throw new LogicException(
                "The [{$package}] package is required to {$context}. Install it with: composer require {$package}"
            );
        }
    }
}
