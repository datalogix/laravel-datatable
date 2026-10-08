<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Livewire\Attributes\Locked;
use LogicException;

trait InteractsWithDataTableRowExpansion
{
    protected const MAX_EXPANDED_DATA_TABLE_ROWS = 100;

    /**
     * The rows open in each table, by table key: only these get their expansion built, instead of every row
     * of the page on every request (the expanded row is only hidden until opened), and a request no longer
     * closes them.
     *
     * @var array<string, array<int, string>>
     */
    #[Locked]
    public array $dataTableExpandedRows = [];

    public function toggleDataTableRow(string $key, string|int $recordKey): void
    {
        $builder = $this->resolveDataTableBuilder($key);

        if (! $builder->hasRowExpansion()) {
            throw new LogicException("Data table [{$key}] has no expandable rows.");
        }

        $open = $this->dataTableExpandedRows[$builder->key] ?? [];
        $recordKey = (string) $recordKey;

        $open = in_array($recordKey, $open, true)
            ? array_values(array_diff($open, [$recordKey]))
            // Newest last, and a bounded list: the oldest one closes past the limit.
            : array_slice([...$open, $recordKey], -self::MAX_EXPANDED_DATA_TABLE_ROWS);

        $this->dataTableExpandedRows[$builder->key] = $open;
    }

    public function isDataTableRowExpanded(string $key, mixed $recordKey): bool
    {
        return in_array((string) $recordKey, $this->dataTableExpandedRows[$key] ?? [], true);
    }
}
