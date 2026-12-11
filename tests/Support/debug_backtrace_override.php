<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global debug_backtrace() for unqualified calls made from
 * within this namespace (i.e. only DataTableBuilder::resolveCallingFunction()
 * - see OverrideFlags for why). Delegates to the real function unless
 * OverrideFlags::$emptyBacktrace is set.
 */
function debug_backtrace(int $options = DEBUG_BACKTRACE_PROVIDE_OBJECT, int $limit = 0): array
{
    if (OverrideFlags::$emptyBacktrace) {
        return [];
    }

    // Delegating to the real debug_backtrace() from inside this wrapper adds
    // one extra frame (the call into this very function) that the real,
    // unwrapped debug_backtrace() would never have produced: fetch one more
    // frame than asked for and drop it.
    return array_slice(\debug_backtrace($options, $limit > 0 ? $limit + 1 : 0), 1);
}
