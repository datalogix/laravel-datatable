<?php

namespace Datalogix\DataTable\Export;

use Closure;

class ExportConfiguration
{
    protected array $only = [];

    protected array $except = [];

    protected int $chunkSize;

    protected ?Closure $authorizeUsing = null;

    protected ?int $asyncThreshold = null;

    protected array $mountState = [];

    public function __construct()
    {
        $this->chunkSize = max(1, (int) config('datatable.export.chunk_size', 500));
    }

    public function only(array $columns): static
    {
        $this->only = $columns;

        return $this;
    }

    public function except(array $columns): static
    {
        $this->except = $columns;

        return $this;
    }

    public function chunkSize(int $chunkSize): static
    {
        $this->chunkSize = max(1, $chunkSize);

        return $this;
    }

    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    /**
     * Queues an export of $thresholdRows rows or more, and writes a smaller one right away, in the request.
     * Without it, every export runs in the request.
     */
    public function async(int $thresholdRows): static
    {
        $this->asyncThreshold = max(1, $thresholdRows);

        return $this;
    }

    public function withMountState(array $properties): static
    {
        $this->mountState = $properties;

        return $this;
    }

    public function getChunkSize(): int
    {
        return $this->chunkSize;
    }

    public function asyncThreshold(): ?int
    {
        return $this->asyncThreshold;
    }

    public function mountStateProperties(): array
    {
        return $this->mountState;
    }

    public function isColumnExportable(string $columnName): bool
    {
        if ($this->only !== [] && ! in_array($columnName, $this->only, true)) {
            return false;
        }

        return ! in_array($columnName, $this->except, true);
    }

    public function authorized(mixed ...$arguments): bool
    {
        if ($this->authorizeUsing === null) {
            return true;
        }

        return (bool) ($this->authorizeUsing)(...$arguments);
    }
}
