<?php

namespace Datalogix\DataTable\Support;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global register_shutdown_function() for unqualified calls made
 * from within this namespace (i.e. only
 * LocalPath::registerTemporaryFileCleanup() - see OverrideFlags for why).
 * Delegates to the real function unless
 * OverrideFlags::$runShutdownCallbacksImmediately is set, in which case the
 * callback runs synchronously instead of being deferred to process exit.
 */
function register_shutdown_function(callable $callback, mixed ...$args): void
{
    if (OverrideFlags::$runShutdownCallbacksImmediately) {
        $callback(...$args);

        return;
    }

    \register_shutdown_function($callback, ...$args);
}
