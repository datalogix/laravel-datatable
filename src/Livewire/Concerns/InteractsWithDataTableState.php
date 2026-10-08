<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Support\Arr;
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

    /**
     * Puts sorts, page, per-page, search and filters back to what the builder declares. Explicit, like
     * pageNamedDataTableBy()/sortNamedDataTableBy(): dataTableStates changing under an action method isn't
     * reliably the same "update" updatedDataTableStates() reacts to, so each sync method is called directly.
     * The session is not touched here on purpose: resolveDataTableState() overwrites it with this cleared
     * state on its very next resolve, the same way any other change already flows into the session.
     */
    public function resetNamedDataTableFilters(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $name = $builder->name;

        $cleared = [
            'sorts' => [],
            'page' => 1,
            'perPage' => $builder->getPerPage(),
            'search' => '',
            'filters' => [],
        ];

        if ($name) {
            data_set($this->dataTableStates, $name, $cleared);
        } else {
            $this->dataTableStates = $cleared;
        }

        $this->syncSortFromState($name);
        $this->syncPageFromState($name);
        $this->syncPerPageFromState($name);
        $this->syncSearchFromState($name);
        $this->syncFiltersFromState($name);
    }

    public function resolveDataTableState(DataTableBuilder $builder): DataTableState
    {
        $name = $builder->name;
        $state = (array) ($name ? data_get($this->dataTableStates, $name, []) : $this->dataTableStates);

        // An empty $state means this is the first time this table resolves in this browser tab: nothing
        // in memory yet to have already won over the session. Once it has run once, $state keeps whatever
        // this tab did (an explicit clear included) for the rest of the tab's life, session or not.
        $isFreshState = $state === [];
        $persistState = $builder->hasPersistState();
        $sessionKey = $this->dataTableSessionKey($builder);
        $sessionState = $persistState && $isFreshState ? (array) session($sessionKey, []) : [];

        $sorts = $this->parseSortQuery($name);

        if ($sorts === [] && ! empty($sessionState['sorts'])) {
            $sorts = $this->normalizeSorts((array) $sessionState['sorts']);
        }

        if ($sorts === []) {
            $sorts = $builder->sorts();
        }

        $state['sorts'] = $sorts;

        $page = $this->parsePageQuery($name) ?? (isset($sessionState['page']) ? (int) $sessionState['page'] : null);

        $state['page'] = $page ?? 1;

        $urlPerPage = $this->parsePerPageQuery($name);
        $state['perPage'] = $builder->allowedPerPage($urlPerPage ?? (isset($sessionState['perPage']) ? (int) $sessionState['perPage'] : $builder->getPerPage()));

        $search = $this->parseSearchQuery($name);

        if ($search !== null) {
            $state['search'] = $search;
        } elseif (! empty($sessionState['search'])) {
            $state['search'] = $sessionState['search'];
        }

        $filters = $this->parseFiltersQuery($name);

        if ($filters !== null) {
            $state['filters'] = $filters;
        } elseif (! empty($sessionState['filters'])) {
            $state['filters'] = $sessionState['filters'];
        }

        // Keys must exist before the first interaction: Livewire reports a newly added
        // key as an update to its parent, which wire:target on the inputs never matches.
        $state['search'] ??= '';
        $state['filters'] ??= [];

        if ($name) {
            data_set($this->dataTableStates, $name, $state);
        } else {
            $this->dataTableStates = $state;
        }

        // A page size the table doesn't offer (typed into the URL) was replaced: the URL says so too.
        if ($urlPerPage !== null && $urlPerPage !== $state['perPage']) {
            $this->syncPerPageFromState($name);
        }

        if ($persistState) {
            session()->put($sessionKey, Arr::only($state, ['sorts', 'page', 'perPage', 'search', 'filters']));
        }

        return DataTableState::fromArray($state);
    }

    /**
     * Where a table keeps what it remembers: its state in the session, its column layout (order, widths,
     * visibility, pins) in the browser. Scoped by component: the builder key alone is just the method name,
     * so two pages each declaring a posts() table would otherwise restore each other's.
     */
    public function dataTableStorageKey(DataTableBuilder $builder): string
    {
        return "datatable.{$this->getName()}.{$builder->key}";
    }

    protected function dataTableSessionKey(DataTableBuilder $builder): string
    {
        return $this->dataTableStorageKey($builder).'.state';
    }
}
