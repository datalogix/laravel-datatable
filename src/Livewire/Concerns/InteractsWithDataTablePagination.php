<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Livewire\WithoutUrlPagination;

trait InteractsWithDataTablePagination
{
    // Only acts on a component that also uses WithPagination: keeps its own ?page= off the URL, where the
    // tables' page already is.
    use WithoutUrlPagination;

    public null|array|int $perPage = null;

    public null|array|int $page = null;

    protected function queryStringInteractsWithDataTablePagination(): array
    {
        return [
            'perPage' => ['as' => $this->dataTableQueryStringKey('perPage'), 'history' => true],
            'page' => ['as' => $this->dataTableQueryStringKey('page'), 'history' => true],
        ];
    }

    public function resolveDataTableRows(DataTableBuilder $builder, DataTableState $state): LengthAwarePaginator|Paginator|EloquentCollection|Collection|array
    {
        $rows = $builder->paginate($state);

        // A page past the last one (fewer rows since) was clamped: the session remembers the page shown.
        if ($rows instanceof AbstractPaginator && $rows->currentPage() !== $state->page) {
            $this->setNamedDataTablePage($builder->name, $rows->currentPage());
            $this->persistDataTableState($builder);
        }

        return $rows;
    }

    /**
     * Only the browser sets $page and $perPage itself: Back/Forward puts back the URL's value from history,
     * which each table takes like updatedSearch().
     */
    public function updatedPage(): void
    {
        foreach ($this->resolvedDataTableStateNames() as $name) {
            data_set($this->dataTableStates, $this->dataTableStatePath($name, 'page'), $this->parsePageQuery($name) ?? 1);
        }
    }

    public function updatedPerPage(): void
    {
        foreach ($this->resolvedDataTableStateNames() as $name) {
            data_set($this->dataTableStates, $this->dataTableStatePath($name, 'perPage'), $this->parsePerPageQuery($name));
        }
    }

    public function pageDataTableTo(string $key, mixed $page): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $this->setNamedDataTablePage($builder->name, $page);
    }

    protected function setNamedDataTablePage(?string $name, mixed $page): void
    {
        data_set($this->dataTableStates, $this->dataTableStatePath($name, 'page'), max(1, (int) $page));

        $this->syncPageFromState($name);
    }

    protected function resetNamedDataTablePage(?string $name = null): void
    {
        $this->setNamedDataTablePage($name, 1);
    }

    protected function syncPageFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $this->dataTableStatePath($name, 'page'));

        // The first page is what no page in the URL means already.
        if (! is_numeric($value) || (int) $value <= 1) {
            if ($name && is_array($this->page)) {
                data_forget($this->page, $name);
            } else {
                $this->page = null;
            }

            return;
        }

        $page = (int) $value;

        if (! $name) {
            $this->page = $page;

            return;
        }

        if (! is_array($this->page)) {
            $this->page = [];
        }

        data_set($this->page, $name, $page);
    }

    protected function syncPerPageFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $this->dataTableStatePath($name, 'perPage'));

        if (! is_numeric($value) || (int) $value < 1) {
            if ($name && is_array($this->perPage)) {
                data_forget($this->perPage, $name);
            } else {
                $this->perPage = null;
            }

            return;
        }

        $perPage = (int) $value;

        if (! $name) {
            $this->perPage = $perPage;

            return;
        }

        if (! is_array($this->perPage)) {
            $this->perPage = [];
        }

        data_set($this->perPage, $name, $perPage);
    }

    protected function parsePageQuery(?string $name = null): ?int
    {
        if ($name) {
            if (! is_array($this->page)) {
                return null;
            }

            $value = data_get($this->page, $name);

            return is_numeric($value) ? max(1, (int) $value) : null;
        }

        if (is_numeric($this->page)) {
            return max(1, (int) $this->page);
        }

        return null;
    }

    protected function parsePerPageQuery(?string $name = null): ?int
    {
        if ($name) {
            if (! is_array($this->perPage)) {
                return null;
            }

            $value = data_get($this->perPage, $name);

            return is_numeric($value) ? max(1, (int) $value) : null;
        }

        if (is_numeric($this->perPage)) {
            return max(1, (int) $this->perPage);
        }

        return null;
    }
}
