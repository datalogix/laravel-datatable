<?php

namespace Datalogix\DataTable\Livewire\Concerns;

trait InteractsWithDataTableSort
{
    public null|array|string $sort = null;

    protected function queryStringInteractsWithDataTableSort(): array
    {
        return [
            'sort' => ['as' => $this->dataTableQueryStringKey('sort'), 'history' => true],
        ];
    }

    /**
     * Only the browser sets $sort itself: Back/Forward puts back the URL's value from history, which each
     * table takes like updatedSearch() (no sort there means the table's default).
     */
    public function updatedSort(): void
    {
        foreach ($this->resolvedDataTableStateNames() as $name) {
            data_set($this->dataTableStates, $this->dataTableStatePath($name, 'sorts'), $this->parseSortQuery($name));
        }
    }

    /**
     * A click sorts by $column alone (asc, then desc, then back to the table's default); with $multiple (a
     * shift-click) it is added after the sorts already there, or flipped in its place among them.
     */
    public function sortDataTableBy(string $key, string $column, bool $multiple = false): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $name = $builder->name;

        // Only a header the table renders as sortable can be clicked: anything else is left alone.
        if ($builder->allowedSorts([$column => 'asc']) === []) {
            return;
        }

        // What the table shows now, a sort restored from the session included: the URL only has what was clicked.
        $current = $this->normalizeSorts((array) data_get($this->dataTableStates, $this->dataTableStatePath($name, 'sorts'), []));

        // A URL can name any column: one the table can't sort by stays out of the click's sorts.
        if ($current === []) {
            $current = $builder->allowedSorts($this->parseSortQuery($name)) ?: $builder->getSorts();
        }

        $sorts = $multiple ? $current : array_intersect_key($current, [$column => true]);

        $sorts = match ($sorts[$column] ?? null) {
            'asc' => array_replace($sorts, [$column => 'desc']),
            'desc' => array_diff_key($sorts, [$column => true]),
            default => $sorts + [$column => 'asc'],
        };

        // No sort at all means the builder's default, so taking the last one off the default itself would
        // bring it straight back: a default "title desc" could never become "title asc". The column flips
        // instead; taken off any other sort, the table goes back to its default.
        if ($sorts === [] && $current === $builder->getSorts() && $current !== []) {
            $sorts = [$column => $current[$column] === 'asc' ? 'desc' : 'asc'];
        }

        data_set($this->dataTableStates, $this->dataTableStatePath($name, 'sorts'), $sorts);

        $this->syncSortFromState($name);
    }

    protected function syncSortFromState(?string $name = null): void
    {
        $sorts = $this->normalizeSorts((array) data_get($this->dataTableStates, $this->dataTableStatePath($name, 'sorts'), []));

        if ($sorts === []) {
            if ($name && is_array($this->sort)) {
                data_forget($this->sort, $name);
            } else {
                $this->sort = null;
            }

            return;
        }

        $value = collect($sorts)
            ->map(static fn (string $direction, string $column): string => $column.'~'.$direction)
            ->implode(',');

        if (! $name) {
            $this->sort = $value;

            return;
        }

        if (! is_array($this->sort)) {
            $this->sort = [];
        }

        data_set($this->sort, $name, $value);
    }

    protected function parseSortQuery(?string $name = null): array
    {
        $value = '';

        if ($name) {
            $value = is_array($this->sort) ? data_get($this->sort, $name, '') : '';
        } elseif (is_string($this->sort)) {
            $value = $this->sort;
        }

        // Anything else (?sort[posts][]=a) is not a sort a click could have written.
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            return [];
        }

        $sorts = [];

        foreach (explode(',', $value) as $segment) {
            $segment = trim($segment);

            if ($segment === '') {
                continue;
            }

            $column = $segment;
            $direction = 'asc';

            // "~" is what syncSortFromState() writes. ":" and "." are older spellings, only taken as a
            // separator when a direction follows: otherwise "users.name" is a column, not "users" + "name".
            if (($position = strrpos($segment, '~')) !== false) {
                $column = trim(substr($segment, 0, $position));
                $direction = strtolower(trim(substr($segment, $position + 1)));
            } elseif (preg_match('/^(.*)[:.](asc|desc)$/i', $segment, $matches) === 1) {
                $column = trim($matches[1]);
                $direction = strtolower($matches[2]);
            }

            if ($column === '') {
                continue;
            }

            $sorts[$column] = $direction === 'desc' ? 'desc' : 'asc';
        }

        return $this->normalizeSorts($sorts);
    }

    protected function normalizeSorts(array $sorts): array
    {
        $normalized = [];

        foreach ($sorts as $column => $direction) {
            $column = trim((string) $column);

            if ($column === '' || ! is_string($direction)) {
                continue;
            }

            $normalized[$column] = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        }

        return $normalized;
    }
}
