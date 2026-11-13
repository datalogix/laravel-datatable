<?php

namespace Datalogix\DataTable\Tests\Support;

/**
 * Toggles read by the namespaced built-in function overrides in this same
 * directory (debug_backtrace.php, class_exists.php,
 * register_shutdown_function.php, connection_aborted.php). Those exist purely to make a handful of
 * branches that are genuinely unreachable through normal test setup
 * testable, without uninstalling real Composer packages or ending the PHP
 * process:
 *
 * - Datalogix\DataTable\DataTableBuilder::resolveCallingFunction()'s final
 *   `return null` (needs an exhausted/empty call stack).
 * - Datalogix\DataTable\Export\Writers\ExportWriterFactory::assertAnySupported()
 *   and Datalogix\DataTable\Import\Readers\ImportReaderFactory::assertAnySupported()'s
 *   throw branch (needs every optional package to report as "not installed").
 * - Datalogix\DataTable\Support\LocalPath::registerTemporaryFileCleanup()'s
 *   shutdown-callback body (only normally runs at real PHP process exit).
 * - Datalogix\DataTable\Support\DiskDownload::once()'s download the user left
 *   (connection_aborted() is always 0 on the CLI).
 *
 * Every override delegates to the real global function unless the matching
 * flag below is explicitly set, so normal test runs are unaffected. Tests
 * that flip a flag must always reset it in a `finally` block.
 */
class OverrideFlags
{
    public static bool $emptyBacktrace = false;

    /** @var array<int, class-string> */
    public static array $unavailableClasses = [];

    public static bool $runShutdownCallbacksImmediately = false;

    public static bool $connectionAborted = false;
}
