<?php

namespace Datalogix\DataTable\Filters;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global method_exists() for unqualified calls made from within
 * this namespace (LikeMode::nativeWhereLikeAvailable()), so the plain LIKE
 * fallback for a Laravel without its own whereLike() can be tested. Delegates
 * to the real function unless "Class::method" is listed in
 * OverrideFlags::$missingMethods.
 */
function method_exists(object|string $objectOrClass, string $method): bool
{
    $class = is_object($objectOrClass) ? $objectOrClass::class : $objectOrClass;

    if (in_array($class.'::'.$method, OverrideFlags::$missingMethods, true)) {
        return false;
    }

    return \method_exists($objectOrClass, $method);
}
