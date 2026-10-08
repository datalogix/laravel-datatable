<?php

namespace Datalogix\DataTable\Livewire\Concerns;

trait InteractsWithDataTableFilters
{
    public ?array $filters = null;

    protected function queryStringInteractsWithDataTableFilters(): array
    {
        return [
            'filters' => ['as' => $this->dataTableQueryStringKey('filters'), 'history' => true],
        ];
    }

    /**
     * Only the browser sets $filters itself: Back/Forward puts back the URL's value from history. Each table
     * takes it, or none, like updatedSearch().
     */
    public function updatedFilters(): void
    {
        foreach ($this->resolvedDataTableStateNames() as $name) {
            data_set($this->dataTableStates, $name ? "{$name}.filters" : 'filters', $this->parseFiltersQuery($name) ?? []);
        }
    }

    protected function syncFiltersFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $name ? "{$name}.filters" : 'filters', null);

        // A cleared filter ('', [] or a range with empty ends) stays in the state, but has nothing to say in the URL.
        $value = is_array($value) ? $this->withoutBlankDataTableFilters($value) : $value;

        if (blank($value)) {
            if ($name && is_array($this->filters)) {
                data_forget($this->filters, $name);
            } else {
                $this->filters = null;
            }

            return;
        }

        if (! $name) {
            $this->filters = $value;

            return;
        }

        if (! is_array($this->filters)) {
            $this->filters = [];
        }

        data_set($this->filters, $name, $value);
    }

    protected function withoutBlankDataTableFilters(array $filters): array
    {
        $isList = array_is_list($filters);

        foreach ($filters as $key => $value) {
            $value = is_array($value) ? $this->withoutBlankDataTableFilters($value) : $value;

            if (blank($value)) {
                unset($filters[$key]);
            } else {
                $filters[$key] = $value;
            }
        }

        return $isList ? array_values($filters) : $filters;
    }

    protected function parseFiltersQuery(?string $name = null): ?array
    {
        if ($name) {
            if (! is_array($this->filters)) {
                return null;
            }

            $value = data_get($this->filters, $name);

            return is_array($value) ? $value : null;
        }

        return is_array($this->filters) ? $this->filters : null;
    }
}
