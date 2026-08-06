<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\WithoutUrlPagination;

trait InteractsWithDataTablePagination
{
    use WithoutUrlPagination;

    #[Url(as: 'perPage', history: true)]
    public null|array|int $perPage = null;

    #[Url(as: 'page', history: true)]
    public null|array|int $page = null;

    public function resolveDataTableRows(DataTableBuilder $builder, DataTableState $state): LengthAwarePaginator|EloquentCollection|Collection|array
    {
        $rows = $builder->paginate($state);

        if ($rows instanceof LengthAwarePaginator && $rows->currentPage() !== $state->page) {
            $this->setNamedDataTablePage($builder->name, $rows->currentPage());
        }

        return $rows;
    }

    public function pageNamedDataTableBy(string $key, mixed $page): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $this->setNamedDataTablePage($builder->name, $page);
    }

    protected function setNamedDataTablePage(?string $name, mixed $page): void
    {
        data_set($this->dataTableStates, $name ? "{$name}.page" : 'page', max(1, (int) $page));

        $this->syncPageFromState($name);
    }

    protected function resetNamedDataTablePage(?string $name = null): void
    {
        $this->setNamedDataTablePage($name, 1);
    }

    protected function syncPageFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $name ? "{$name}.page" : 'page', null);

        if (! is_numeric($value) || (int) $value < 1) {
            if (is_array($this->page)) {
                data_forget($this->page, $name);
            } else {
                $this->page = null;
            }

            return;
        }

        $page = max(1, (int) $value);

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
        $value = data_get($this->dataTableStates, $name ? "{$name}.perPage" : 'perPage', null);

        if (! is_numeric($value) || (int) $value < 1) {
            if (is_array($this->perPage)) {
                data_forget($this->perPage, $name);
            } else {
                $this->perPage = null;
            }

            return;
        }

        $perPage = max(1, (int) $value);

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
