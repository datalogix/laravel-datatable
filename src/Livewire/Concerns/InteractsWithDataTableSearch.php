<?php

namespace Datalogix\DataTable\Livewire\Concerns;

trait InteractsWithDataTableSearch
{
    public null|array|string $search = null;

    protected function queryStringInteractsWithDataTableSearch(): array
    {
        return [
            'search' => ['as' => $this->dataTableQueryStringKey('search'), 'history' => true],
        ];
    }

    /**
     * Only the browser sets $search itself: Back/Forward puts back the URL's value from history. Each table
     * takes it, or none, instead of keeping the term the URL no longer has (resolveDataTableState() falls
     * back to the table's own state when the URL is empty, which is right for every other request).
     */
    public function updatedSearch(): void
    {
        foreach ($this->resolvedDataTableStateNames() as $name) {
            data_set($this->dataTableStates, $this->dataTableStatePath($name, 'search'), $this->parseSearchQuery($name) ?? '');
        }
    }

    protected function syncSearchFromState(?string $name = null): void
    {
        $value = data_get($this->dataTableStates, $this->dataTableStatePath($name, 'search'), null);

        if (! is_string($value) || $value === '') {
            if ($name && is_array($this->search)) {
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
