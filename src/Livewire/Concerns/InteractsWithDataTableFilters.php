<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Livewire\Attributes\Url;

trait InteractsWithDataTableFilters
{
    #[Url(as: 'filters', history: true)]
    public ?array $filters = null;

    protected function syncFiltersFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $name ? "{$name}.filters" : 'filters', null);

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
