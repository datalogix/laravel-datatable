<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Support\Js;
use TALLKit\TALLKit;

/**
 * The Alpine component of a running export or import in its modal: every two seconds (while the modal shows and
 * the tab is in front) it asks the component for the job's progress through $method, a #[Renderless] action, so
 * the table isn't rendered again on each poll. Once the job stops running, the component is refreshed for the
 * modal to show how it ended.
 */
class JobPoller
{
    /**
     * What a running job of $type has done so far, as its modal says it.
     *
     * @param  array<string, mixed>|null  $status
     */
    public static function progressMessage(string $type, ?array $status): string
    {
        $processed = $status['processed'] ?? null;

        if ($type === 'export') {
            return $processed === null
                ? __('Preparing your export in the background...')
                : trans_choice(':count row exported so far...|:count rows exported so far...', $processed, ['count' => app(TALLKit::class)->formatNumber($processed)]);
        }

        return trans_choice(':count row processed so far...|:count rows processed so far...', $processed ?? 0, ['count' => app(TALLKit::class)->formatNumber($processed ?? 0)]);
    }

    public static function xData(string $method, string $key, string $message): string
    {
        $call = 'this.$wire.'.$method.'('.Js::from($key).')';

        return '{
            jobMessage: '.Js::from($message).',
            jobTimer: null,
            jobPolling: false,
            init() {
                this.jobTimer = setInterval(() => this.pollJob(), 2000)
            },
            destroy() {
                clearInterval(this.jobTimer)
            },
            async pollJob() {
                if (this.jobPolling || document.hidden || this.$el.offsetParent === null) return
                this.jobPolling = true
                try {
                    const job = await '.$call.'
                    if (job?.status === \'processing\') {
                        this.jobMessage = job.message
                        return
                    }
                    clearInterval(this.jobTimer)
                    this.$wire.$refresh()
                } finally {
                    this.jobPolling = false
                }
            },
        }';
    }
}
