<?php

namespace Datalogix\DataTable\Events;

use Throwable;

trait DispatchesSafely
{
    /**
     * Fired once the job's status says it finished: a listener that throws (a mail server down) is reported,
     * it doesn't turn the finished job into a failed one nor take its file away.
     */
    public static function dispatchSafely(mixed ...$arguments): void
    {
        try {
            event(new static(...$arguments));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
