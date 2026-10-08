<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global debug_backtrace() for unqualified calls made from
 * within this namespace (i.e. only DataTableBuilder::resolveCallingFunction()
 * - see OverrideFlags for why). Delegates to the real function unless
 * OverrideFlags::$emptyBacktrace is set.
 */
function debug_backtrace(int $options = 0, int $limit = 0): array
{
    if (OverrideFlags::$emptyBacktrace) {
        return [];
    }

    // Delegating to the real debug_backtrace() from inside this wrapper adds
    // one extra frame (the call into this very function) that the real,
    // unwrapped debug_backtrace() would never have produced. Fetch the full
    // trace, drop that one extra frame, then re-apply the caller's limit.
    $frames = \debug_backtrace($options);

    array_shift($frames);

    return $limit > 0 ? array_slice($frames, 0, $limit) : $frames;
}
