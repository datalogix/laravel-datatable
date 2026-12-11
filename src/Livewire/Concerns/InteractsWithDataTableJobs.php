<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\JobPoller;

/**
 * What the export and the import share about each table's job: its status, cancelling it and forgetting it.
 * $type is "export" (in $dataTableExportJobs) or "import" (in $dataTableImportJobs).
 */
trait InteractsWithDataTableJobs
{
    /**
     * Reads the status of $key's job again, or of every table's when no key is given. One gone from the cache
     * (expired, evicted, or never picked up by a worker) fails with $goneMessage, instead of polling forever.
     *
     * @param  array{0: string, 1: array<string, mixed>}  $goneMessage
     */
    protected function refreshDataTableJobStatus(string $type, ?string $key, array $goneMessage): void
    {
        $jobs = &$this->{$this->dataTableJobsProperty($type)};

        foreach ($key === null ? array_keys($jobs) : [$key] as $tableKey) {
            if (! isset($jobs[$tableKey])) {
                continue;
            }

            $jobs[$tableKey]['status'] = DataTableStatusStore::get($type, $jobs[$tableKey]['id'])
                ?? ['status' => 'failed', 'message' => $goneMessage];
        }
    }

    /**
     * $key's job as its modal shows it while it runs: where it is at ("processing", "finished"... null once it is
     * forgotten) and its progress message. Read by the modal every couple of seconds without rendering the
     * component: only once the job stops running is the modal (and the table) rendered again.
     *
     * @param  array{0: string, 1: array<string, mixed>}  $goneMessage
     * @return array{status: string|null, message: string}
     */
    protected function pollDataTableJob(string $type, string $key, array $goneMessage): array
    {
        $this->refreshDataTableJobStatus($type, $key, $goneMessage);

        $jobs = $this->{$this->dataTableJobsProperty($type)};
        $status = $jobs[$key]['status'] ?? null;

        return [
            'status' => isset($jobs[$key]) ? (string) ($status['status'] ?? 'processing') : null,
            'message' => JobPoller::progressMessage($type, $status),
        ];
    }

    /**
     * The status of $builder's job: null right after it started, until it is first read.
     *
     * @return array<string, mixed>|null
     */
    protected function dataTableJobStatus(string $type, DataTableBuilder $builder): ?array
    {
        return $this->{$this->dataTableJobsProperty($type)}[$builder->key]['status'] ?? null;
    }

    /**
     * Asks $key's running job to stop at its next chunk.
     */
    protected function cancelDataTableJob(string $type, string $key): void
    {
        if (($id = $this->{$this->dataTableJobsProperty($type)}[$key]['id'] ?? null) !== null) {
            DataTableStatusStore::cancel($type, $id);
        }
    }

    /**
     * Forgets $key's job (the job itself goes on), or every table's when no key is given.
     */
    protected function forgetDataTableJob(string $type, ?string $key): void
    {
        $property = $this->dataTableJobsProperty($type);

        if ($key === null) {
            $this->{$property} = [];
        } else {
            unset($this->{$property}[$key]);
        }
    }

    protected function dataTableJobsProperty(string $type): string
    {
        return $type === 'export' ? 'dataTableExportJobs' : 'dataTableImportJobs';
    }
}
