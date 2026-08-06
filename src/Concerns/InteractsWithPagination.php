<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

trait InteractsWithPagination
{
    protected array $perPageOptions;

    protected int $perPage;

    protected bool $withoutPagination = false;

    public function perPage(int $perPage): static
    {
        $this->perPage = max(1, $perPage);

        return $this;
    }

    public function perPageOptions(?array $options): static
    {
        $this->perPageOptions = array_values(array_filter(
            array_map(static fn (mixed $option): int => max(1, (int) $option), $options ?? []),
        ));

        return $this;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function availablePerPageOptions(): array
    {
        return $this->perPageOptions;
    }

    public function hasPerPageOptions(): bool
    {
        $availablePerPageOptions = $this->availablePerPageOptions();

        return $this->hasPagination() && count($availablePerPageOptions) > 1;
    }

    public function hasPagination(): bool
    {
        return ! $this->withoutPagination;
    }

    public function withoutPagination(): static
    {
        $this->withoutPagination = true;

        return $this;
    }

    public function withPagination(): static
    {
        $this->withoutPagination = false;

        return $this;
    }

    public function paginate(DataTableState $state): LengthAwarePaginator|EloquentCollection|Collection|array
    {
        if (! $this->hasPagination()) {
            return $this->apply($state)->get();
        }

        $perPage = $this->normalizePerPage($state->perPage);

        $query = $this->apply($state);

        $total = $query->toBase()->getCountForPagination();

        $page = $total > 0
            ? min($state->page, (int) ceil($total / $perPage))
            : 1;

        return $query->paginate(
            perPage: $perPage,
            columns: ['*'],
            pageName: $state->pageName,
            page: $page,
            total: $total,
        );
    }

    protected function normalizePerPage(int $perPage): int
    {
        if ($perPage === $this->perPage) {
            return $perPage;
        }

        $availablePerPageOptions = $this->availablePerPageOptions();

        if ($availablePerPageOptions === []) {
            return $this->perPage;
        }

        return in_array($perPage, $availablePerPageOptions, true)
            ? $perPage
            : $availablePerPageOptions[0];
    }
}
