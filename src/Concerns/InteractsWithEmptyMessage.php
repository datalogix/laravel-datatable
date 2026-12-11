<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;

/**
 * What the table says when it has no rows: one message when it has none at all, another (with a button that clears
 * the search and filters) when a search or a filter left none. The <x-datatable> slots "empty" and "empty-search"
 * take the place of either.
 */
trait InteractsWithEmptyMessage
{
    protected string $emptyMessage;

    protected string $emptySearchMessage;

    public function emptyMessage(string $message): static
    {
        $this->emptyMessage = $message;

        return $this;
    }

    public function getEmptyMessage(): string
    {
        return $this->emptyMessage;
    }

    public function emptySearchMessage(string $message): static
    {
        $this->emptySearchMessage = $message;

        return $this;
    }

    public function getEmptySearchMessage(): string
    {
        return $this->emptySearchMessage;
    }

    /**
     * Whether $state narrows the rows: a search, or a filter away from its default value.
     */
    public function isFiltered(DataTableState $state): bool
    {
        if ($state->search !== '') {
            return true;
        }

        foreach ($this->getAllFilters() as $filter) {
            if ($filter->differsFromDefault($state)) {
                return true;
            }
        }

        return false;
    }
}
