<?php

namespace Datalogix\DataTable\Concerns;

use Closure;

/**
 * What an export and an import are configured with alike: chunk size, queue threshold, authorization and
 * the component properties a queued job gets back.
 */
trait ConfiguresTransfer
{
    protected int $chunkSize;

    protected ?Closure $authorizeUsing = null;

    protected ?int $asyncThreshold = null;

    protected array $mountState = [];

    public function chunkSize(int $chunkSize): static
    {
        $this->chunkSize = max(1, $chunkSize);

        return $this;
    }

    public function getChunkSize(): int
    {
        return $this->chunkSize;
    }

    /**
     * Queues a run of $thresholdRows rows or more, and runs a smaller one right away, in the request. Null runs
     * every one in the request: nothing waits on a queue worker the app may not run. Defaults to the
     * export.async_threshold/import.async_threshold config.
     */
    public function async(?int $thresholdRows): static
    {
        $this->asyncThreshold = $thresholdRows === null ? null : max(1, $thresholdRows);

        return $this;
    }

    protected function asyncThresholdFromConfig(string $type): ?int
    {
        $threshold = config("datatable.{$type}.async_threshold");

        return $threshold === null ? null : max(1, (int) $threshold);
    }

    public function getAsyncThreshold(): ?int
    {
        return $this->asyncThreshold;
    }

    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function isAuthorized(mixed ...$arguments): bool
    {
        if ($this->authorizeUsing === null) {
            return true;
        }

        return (bool) ($this->authorizeUsing)(...$arguments);
    }

    public function withMountState(array $properties): static
    {
        $this->mountState = $properties;

        return $this;
    }

    public function getMountStateProperties(): array
    {
        return $this->mountState;
    }
}
