<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;

trait InteractsWithColumns
{
    protected array $columns = [];

    public function column(Column $column): static
    {
        $this->columns[] = $column;

        return $this;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function hasColumns(): bool
    {
        return $this->columns() !== [];
    }

    public function colspan(): int
    {
        return count($this->columns())
            + ($this->hasActions() ? 1 : 0)
            + ($this->hasBulkActions() ? 1 : 0)
            + ($this->hasRowExpansion() ? 1 : 0);
    }
}
