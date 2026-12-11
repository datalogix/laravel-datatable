<?php

namespace Datalogix\DataTable\Tests\Support;

/**
 * Toggles read by the namespaced built-in function overrides in this same
 * directory (debug_backtrace_override.php, class_exists_override.php,
 * register_shutdown_function_override.php, connection_aborted_override.php). Those exist purely to make a handful of
 * branches that are genuinely unreachable through normal test setup
 * testable, without uninstalling real Composer packages or ending the PHP
 * process:
 *
 * - Datalogix\DataTable\DataTableBuilder::resolveCallingFunction()'s final
 *   `return null` (needs an exhausted/empty call stack).
 * - Datalogix\DataTable\Support\OptionalDependency::isAvailable() (an optional
 *   package or ext-intl reported as not installed: the factories'
 *   assertAnySupported() throw, a single format missing). Numbers without
 *   intl come from tallkit, whose hasIntl() the tests mock instead.
 * - Datalogix\DataTable\Support\LocalPath::registerTemporaryFileCleanup()'s
 *   shutdown-callback body (only normally runs at real PHP process exit).
 * - Datalogix\DataTable\Support\DiskDownload::once()'s download the user left
 *   (connection_aborted() is always 0 on the CLI).
 *
 * Every override delegates to the real global function unless the matching
 * flag below is explicitly set, so normal test runs are unaffected. Tests
 * that flip a flag must always reset it in a `finally` block; TestCase also
 * resets them before every test.
 */
class OverrideFlags
{
    public static bool $emptyBacktrace = false;

    /** @var array<int, class-string> */
    public static array $unavailableClasses = [];

    public static bool $runShutdownCallbacksImmediately = false;

    public static bool $connectionAborted = false;

    public static function reset(): void
    {
        static::$emptyBacktrace = false;
        static::$unavailableClasses = [];
        static::$runShutdownCallbacksImmediately = false;
        static::$connectionAborted = false;
    }
}
