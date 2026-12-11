<?php

namespace Datalogix\DataTable\Support;

use Datalogix\DataTable\Tests\Support\OverrideFlags;

/**
 * Shadows the global connection_aborted() for unqualified calls made from
 * within this namespace (i.e. only DiskDownload::once()'s streamed callback
 * - see OverrideFlags for why). Delegates to the real function unless
 * OverrideFlags::$connectionAborted is set, in which case the connection
 * reads as dropped by the user.
 */
function connection_aborted(): int
{
    if (OverrideFlags::$connectionAborted) {
        return 1;
    }

    return \connection_aborted();
}
