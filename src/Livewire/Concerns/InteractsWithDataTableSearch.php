<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Livewire\Attributes\Url;

trait InteractsWithDataTableSearch
{
    #[Url(as: 'search', history: true)]
    public null|array|string $search = null;

    protected function syncSearchFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $name ? "{$name}.search" : 'search', null);

        if ($value === null || $value === '') {
            if (is_array($this->search)) {
                data_forget($this->search, $name);
            } else {
                $this->search = null;
            }

            return;
        }

        if (! $name) {
            $this->search = $value;

            return;
        }

        if (! is_array($this->search)) {
            $this->search = [];
        }

        data_set($this->search, $name, $value);
    }

    protected function parseSearchQuery(?string $name = null): ?string
    {
        if ($name) {
            if (! is_array($this->search)) {
                return null;
            }

            $value = data_get($this->search, $name);

            return is_string($value) && $value !== '' ? $value : null;
        }

        if (is_string($this->search) && $this->search !== '') {
            return $this->search;
        }

        return null;
    }
}
