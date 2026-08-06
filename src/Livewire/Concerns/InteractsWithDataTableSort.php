<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Livewire\Attributes\Url;

trait InteractsWithDataTableSort
{
    #[Url(as: 'sort', history: true)]
    public null|array|string $sort = null;

    public function sortNamedDataTableBy(string $key, string $column): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $name = $builder->name;

        $sorts = $this->parseSortQuery($name);

        if ($sorts === []) {
            $sorts = $builder->sorts();
        }

        if (array_key_exists($column, $sorts)) {
            if ($sorts[$column] === 'asc') {
                unset($sorts[$column]);
                $sorts = [$column => 'desc'] + $sorts;
            } else {
                unset($sorts[$column]);
            }
        } else {
            $sorts = [$column => 'asc'] + $sorts;
        }

        data_set($this->dataTableStates, $name ? "{$name}.sorts" : 'sorts', $sorts);

        $this->syncSortFromState($name);
    }

    protected function syncSortFromState(?string $name = null): void
    {
        $sorts = $this->normalizeSorts((array) data_get($this->dataTableStates, $name ? "{$name}.sorts" : 'sorts', []));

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

        if (is_array($this->sort) && $name) {
            $value = trim((string) data_get($this->sort, $name, ''));
        } elseif (is_string($this->sort)) {
            $value = trim((string) $this->sort);
        }

        if ($value === '') {
            return [];
        }

        $sorts = [];

        foreach (explode(',', $value) as $segment) {
            $segment = trim($segment);

            if ($segment === '') {
                continue;
            }

            $lastSeparatorPosition = strrpos($segment, '~');

            if ($lastSeparatorPosition === false) {
                $lastSeparatorPosition = strrpos($segment, ':');
            }

            if ($lastSeparatorPosition === false) {
                $lastSeparatorPosition = strrpos($segment, '.');
            }

            if ($lastSeparatorPosition === false) {
                $column = $segment;
                $direction = 'asc';
            } else {
                $column = trim(substr($segment, 0, $lastSeparatorPosition));
                $direction = strtolower(trim(substr($segment, $lastSeparatorPosition + 1)));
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

            if ($column === '') {
                continue;
            }

            $normalized[$column] = strtolower((string) $direction) === 'desc' ? 'desc' : 'asc';
        }

        return $normalized;
    }
}
