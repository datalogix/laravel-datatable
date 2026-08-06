<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Support\Str;

trait InteractsWithDataTableState
{
    public array $dataTableStates = [];

    public function updatedDataTableStates(mixed $value, ?string $key = null): void
    {
        if (is_array($value) && ! $key) {
            foreach ($value as $name => $fieldValue) {
                if ($name === 'perPage') {
                    $this->syncPerPageFromState();
                    $this->resetNamedDataTablePage();
                }

                if ($name === 'search') {
                    $this->syncSearchFromState();
                    $this->resetNamedDataTablePage();
                }

                if ($name === 'page') {
                    $this->syncPageFromState();
                }

                if ($name === 'filters' || Str::startsWith($name, 'filters.')) {
                    $this->syncFiltersFromState();
                    $this->resetNamedDataTablePage();
                }
            }

            return;
        }

        if (! $key) {
            return;
        }

        if (Str::doesntContain($key, '.') || Str::startsWith($key, 'filters.')) {
            $name = null;
            $field = $key;
        } else {
            [$name, $field] = explode('.', $key, 2);
        }

        if ($field === 'perPage') {
            $this->syncPerPageFromState($name);
            $this->resetNamedDataTablePage($name);
        }

        if ($field === 'page') {
            $this->syncPageFromState($name);
        }

        if ($field === 'search') {
            $this->syncSearchFromState($name);
            $this->resetNamedDataTablePage($name);
        }

        if ($field === 'filters' || Str::startsWith($field, 'filters.')) {
            $this->syncFiltersFromState($name);
            $this->resetNamedDataTablePage($name);
        }
    }

    public function resolveDataTableState(DataTableBuilder $builder): DataTableState
    {
        $name = $builder->name;
        $state = (array) ($name ? data_get($this->dataTableStates, $name, []) : $this->dataTableStates);
        $sorts = $this->parseSortQuery($name);

        if ($sorts === []) {
            $sorts = $builder->sorts();
        }

        $state['sorts'] = $sorts;

        $page = $this->parsePageQuery($name);

        if ($page !== null) {
            $state['page'] = $page;
        } else {
            $state['page'] = 1;
        }

        $perPage = $this->parsePerPageQuery($name) ?? $builder->getPerPage();

        if ($perPage !== null) {
            $state['perPage'] = $perPage;
        }

        $search = $this->parseSearchQuery($name);

        if ($search !== null) {
            $state['search'] = $search;
        }

        $filters = $this->parseFiltersQuery($name);

        if ($filters !== null) {
            $state['filters'] = $filters;
        }

        if ($name) {
            data_set($this->dataTableStates, $name, $state);
        } else {
            $this->dataTableStates = $state;
        }

        return DataTableState::fromArray($state);
    }
}
