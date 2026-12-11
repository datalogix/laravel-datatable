<?php

namespace Datalogix\DataTable\Export;

use Datalogix\DataTable\Concerns\ConfiguresTransfer;

class ExportConfiguration
{
    use ConfiguresTransfer;

    protected array $only = [];

    protected array $except = [];

    public function __construct()
    {
        $this->chunkSize = max(1, (int) config('datatable.export.chunk_size', 500));
        $this->asyncThreshold = $this->asyncThresholdFromConfig('export');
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

    public function isColumnExportable(string $columnName): bool
    {
        if ($this->only !== [] && ! in_array($columnName, $this->only, true)) {
            return false;
        }

        return ! in_array($columnName, $this->except, true);
    }
}
