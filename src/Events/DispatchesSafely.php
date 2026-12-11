<?php

namespace Datalogix\DataTable\Events;

use Throwable;

trait DispatchesSafely
{
    /**
     * Fired once the job's status says it finished: a listener that throws (a mail server down) is reported,
     * it doesn't turn the finished job into a failed one nor take its file away. Built outside the try: wrong
     * arguments are a bug at the call site, not a listener failing.
     */
    public static function dispatchSafely(mixed ...$arguments): void
    {
        $event = new static(...$arguments);

        try {
            event($event);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
