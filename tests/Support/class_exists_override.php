<?php

namespace Datalogix\DataTable\Support;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global class_exists() for unqualified calls made from within
 * this namespace (i.e. only OptionalDependency::isAvailable() - see
 * OverrideFlags for why). Delegates to the real function unless the given
 * class is listed in OverrideFlags::$unavailableClasses.
 */
function class_exists(string $class, bool $autoload = true): bool
{
    if (in_array($class, OverrideFlags::$unavailableClasses, true)) {
        return false;
    }

    return \class_exists($class, $autoload);
}
