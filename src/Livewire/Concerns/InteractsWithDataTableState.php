<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use LogicException;

trait InteractsWithDataTableState
{
    public array $dataTableStates = [];

    /**
     * @var array<string, array<int, string>>
     */
    #[Locked]
    public array $dataTableFilterDefaults = [];

    /**
     * The names of the tables whose state has resolved ('' for a table without one). Kept apart from
     * dataTableStates, which the browser can change: a key it adds there is no table.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $dataTableResolvedNames = [];

    public function updatedDataTableStates(mixed $value, ?string $key = null): void
    {
        $fields = ['sorts', 'page', 'perPage', 'search', 'filters'];

        // The whole of it, or a named table's whole state: each field it brings, as if set one by one.
        if (! $key || (Str::doesntContain($key, '.') && ! in_array($key, $fields, true))) {
            $states = match (true) {
                (bool) $key => [$key => $value],
                // The fields of a table without a name sit at the root ('' stands for no name).
                array_intersect(array_keys((array) $value), $fields) !== [] => ['' => $value],
                default => (array) $value,
            };

            foreach ($states as $name => $state) {
                // Fields at the root with no table without a name to take them: the browser's, left alone.
                if ($name === '' && ! in_array(null, $this->resolvedDataTableStateNames(), true)) {
                    continue;
                }

                $stateFields = is_array($state) ? array_map(strval(...), array_keys($state)) : [];
                // A page that comes along is the page: it is taken last, after the fields that would reset it.
                $bringsPage = in_array('page', $stateFields, true);

                foreach (array_diff($stateFields, ['page']) as $field) {
                    $this->syncDataTableStateField($name === '' ? null : (string) $name, $field, ! $bringsPage);
                }

                if ($bringsPage) {
                    $this->syncDataTableStateField($name === '' ? null : (string) $name, 'page');
                }
            }

            return;
        }

        if (Str::doesntContain($key, '.') || Str::startsWith($key, ['filters.', 'sorts.'])) {
            if (in_array(null, $this->resolvedDataTableStateNames(), true)) {
                $this->syncDataTableStateField(null, $key);
            }

            return;
        }

        [$name, $field] = explode('.', $key, 2);

        $this->syncDataTableStateField($name, $field);
    }

    protected function syncDataTableStateField(?string $name, string $field, bool $resetPage = true): void
    {
        if ($field === 'sorts' || Str::startsWith($field, 'sorts.')) {
            $this->syncSortFromState($name);
        }

        if ($field === 'perPage') {
            $this->syncPerPageFromState($name);
        }

        if ($field === 'page') {
            $this->syncPageFromState($name);
        }

        if ($field === 'search') {
            $this->syncSearchFromState($name);
        }

        if ($field === 'filters' || Str::startsWith($field, 'filters.')) {
            $this->syncFiltersFromState($name);
        }

        if ($resetPage && (in_array($field, ['perPage', 'search', 'filters'], true) || Str::startsWith($field, 'filters.'))) {
            $this->resetNamedDataTablePage($name);
        }
    }

    /**
     * Puts sorts, page, per-page, search and filters back to what the builder declares. Explicit, like
     * pageDataTableTo()/sortDataTableBy(): dataTableStates changing under an action method isn't
     * reliably the same "update" updatedDataTableStates() reacts to, so each sync method is called directly.
     * The session is not touched here on purpose: resolveDataTableState() overwrites it with this cleared
     * state on its very next resolve, the same way any other change already flows into the session.
     */
    public function resetDataTableState(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $name = $builder->name;

        $cleared = [
            'sorts' => [],
            'page' => 1,
            // No page size of its own: resolveDataTableState() falls back to the builder's, and the URL drops it.
            'perPage' => null,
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
        $this->assertDataTableNamesDontMix($name);
        $this->dataTableResolvedNames = array_values(array_unique([...$this->dataTableResolvedNames, $name ?: '']));
        $state = (array) ($name ? data_get($this->dataTableStates, $name, []) : $this->dataTableStates);

        // An empty $state means this is the first time this table resolves in this browser tab: nothing
        // in memory yet to have already won over the session. Once it has run once, $state keeps whatever
        // this tab did (an explicit clear included) for the rest of the tab's life, session or not.
        $isFreshState = $state === [];
        // Only for a visit that brings nothing of this table in the URL: a link that does (a shared one) shows
        // what it says, not that mixed with what the session remembers.
        $urlBringsState = $this->parseSortQuery($name) !== [] || $this->parsePageQuery($name) !== null
            || $this->parsePerPageQuery($name) !== null || $this->parseSearchQuery($name) !== null || $this->parseFiltersQuery($name) !== null;
        $sessionState = $builder->hasPersistState() && $isFreshState && ! $urlBringsState ? (array) session($this->dataTableSessionKey($builder), []) : [];

        // What the URL doesn't carry comes from the session on a fresh state, from this tab's own state after that.
        $previous = $isFreshState ? $sessionState : $state;

        // A column that is no longer sortable (or never was: a URL can name any) is dropped, so it neither
        // hides the default sort nor counts as a change for "Clear filters".
        $sorts = $builder->allowedSorts($this->parseSortQuery($name));

        if ($sorts === [] && ! empty($previous['sorts']) && is_array($previous['sorts'])) {
            $sorts = $builder->allowedSorts($this->normalizeSorts($previous['sorts']));
        }

        if ($sorts === []) {
            $sorts = $builder->getSorts();
        }

        $state['sorts'] = $sorts;
        // Its place in the state, before perPage; what it is waits for the search and filters, below.
        $state['page'] ??= 1;

        $urlPerPage = $this->parsePerPageQuery($name);
        $previousPerPage = is_numeric($previous['perPage'] ?? null) ? (int) $previous['perPage'] : null;
        $state['perPage'] = $builder->allowedPerPage($urlPerPage ?? $previousPerPage ?? $builder->getPerPage());

        $search = $this->parseSearchQuery($name);

        if ($search !== null) {
            $state['search'] = $search;
        } elseif (is_string($sessionState['search'] ?? null) && $sessionState['search'] !== '') {
            $state['search'] = $sessionState['search'];
        }

        $filters = $this->parseFiltersQuery($name);

        if ($filters !== null) {
            $state['filters'] = $filters;
        } elseif (! empty($sessionState['filters'])) {
            $state['filters'] = $sessionState['filters'];
        }

        // Keys must exist before the first interaction: Livewire reports a newly added
        // key as an update to its parent, which wire:target on the inputs never matches. A type the browser
        // could have sent instead is dropped here, before the session keeps it.
        $search = is_string($state['search'] ?? null) ? $state['search'] : '';
        // Cut where the query would cut it, like the input's maxlength: a longer one (typed into the URL) is kept
        // neither in the URL nor in the session.
        $state['search'] = DataTableState::limitSearch($search);
        $state['filters'] = is_array($state['filters'] ?? null) ? $state['filters'] : [];

        // A page only means something for the rows it was taken from: a search or filters other than the ones
        // it was remembered with (a shared link over the session's state) start over from the first page.
        $samePreviousRows = ($previous['search'] ?? '') === $state['search'] && ($previous['filters'] ?? []) == $state['filters'];
        $page = $this->parsePageQuery($name) ?? ($samePreviousRows && is_numeric($previous['page'] ?? null) ? max(1, (int) $previous['page']) : null);

        $state['page'] = $page ?? 1;

        if ($name) {
            data_set($this->dataTableStates, $name, $state);
        } else {
            $this->dataTableStates = $state;
        }

        // A page size the table doesn't offer (typed into the URL) was replaced: the URL says so too.
        if ($urlPerPage !== null && $urlPerPage !== $state['perPage']) {
            $this->syncPerPageFromState($name);
        }

        if ($state['search'] !== $search) {
            $this->syncSearchFromState($name);
        }

        $this->rememberDataTableFilterDefaults($builder);
        $this->persistDataTableState($builder);

        return DataTableState::fromArray($state);
    }

    /**
     * The filters with a default value, by table: emptied, they stay in the URL as '' (see syncFiltersFromState()).
     */
    protected function rememberDataTableFilterDefaults(DataTableBuilder $builder): void
    {
        $names = [];

        foreach ($builder->getAllFilters() as $filter) {
            // Emptied ('') is only a change against a default.
            if ($filter->differsFromDefault(DataTableState::fromArray(['filters' => [$filter->getName() => '']]))) {
                $names[] = $filter->getName();
            }
        }

        if ($names === []) {
            unset($this->dataTableFilterDefaults[$builder->name ?: '']);
        } else {
            $this->dataTableFilterDefaults[$builder->name ?: ''] = $names;
        }
    }

    protected function persistDataTableState(DataTableBuilder $builder): void
    {
        if (! $builder->hasPersistState()) {
            return;
        }

        $name = $builder->name;
        $state = (array) ($name ? data_get($this->dataTableStates, $name, []) : $this->dataTableStates);

        session()->put($this->dataTableSessionKey($builder), Arr::only($state, ['sorts', 'page', 'perPage', 'search', 'filters']));
    }

    /**
     * The tables whose state has resolved at least once: their names, or null for a table without one.
     *
     * @return array<int, string|null>
     */
    protected function resolvedDataTableStateNames(): array
    {
        return array_map(static fn (string $name): ?string => $name === '' ? null : $name, $this->dataTableResolvedNames);
    }

    /**
     * Where a table keeps what it remembers: its state in the session, its column layout (order, widths,
     * visibility, pins) in the browser. Scoped by component: the builder key alone is just the method name,
     * so two pages each declaring a posts() table would otherwise restore each other's. Two instances of one
     * component are told apart by the builder's persistKey().
     */
    public function dataTableStorageKey(DataTableBuilder $builder): string
    {
        $key = "datatable.{$this->getName()}.{$builder->key}";

        // One more segment for an instance with a key of its own (see persistKey()).
        return ($persistKey = $builder->getPersistKey()) === null ? $key : "{$key}.{$persistKey}";
    }

    /**
     * The URL keys (sort, page, perPage, search, filters) are the same for every component, so two components
     * on one page share them. Returning a prefix ("orders_") from dataTableQueryStringPrefix() gives this
     * component keys of its own (?orders_sort=...). Read once, as the component mounts: keep it fixed.
     */
    protected function dataTableQueryStringKey(string $key): string
    {
        return ($this->dataTableQueryStringPrefix() ?? '').$key;
    }

    /**
     * Part of the API: a component overrides it to put its tables' URL keys under a prefix of its own ("orders_"),
     * so it can share a page with another component that has tables. Null (the default) keeps the plain keys.
     */
    protected function dataTableQueryStringPrefix(): ?string
    {
        return null;
    }

    protected function dataTableSessionKey(DataTableBuilder $builder): string
    {
        return $this->dataTableStorageKey($builder).'.state';
    }

    protected function dataTableStatePath(?string $name, string $field): string
    {
        return $name ? "{$name}.{$field}" : $field;
    }

    /**
     * A table without a name keeps its state, and its URL keys, at the root, where a named table's would be
     * read as its own: the two can't share a component.
     */
    protected function assertDataTableNamesDontMix(?string $name): void
    {
        $resolved = $this->resolvedDataTableStateNames();

        if ($resolved !== [] && ($resolved === [null]) !== ! $name) {
            throw new LogicException('A component can hold either one data table without a name or named ones, not both.');
        }
    }
}
