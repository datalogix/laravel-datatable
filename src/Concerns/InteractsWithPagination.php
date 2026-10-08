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
        // Only whole numbers of at least 1: anything else (0, "abc") is dropped, not turned into a 1.
        $this->perPageOptions = array_values(array_map('intval', array_filter(
            $options ?? [],
            static fn (mixed $option): bool => filter_var($option, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false,
        )));

        return $this;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * The options, each once and smallest first, with the default page size among them: the selector would
     * otherwise show none of its options selected on the first visit.
     *
     * @return array<int, int>
     */
    public function availablePerPageOptions(): array
    {
        if ($this->perPageOptions === []) {
            return [];
        }

        $options = array_values(array_unique([...$this->perPageOptions, $this->perPage]));
        sort($options);

        return $options;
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

        $perPage = $this->allowedPerPage($state->perPage);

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

    /**
     * $perPage if the table offers it, else its default page size: a URL can carry any number.
     */
    public function allowedPerPage(int $perPage): int
    {
        if ($perPage === $this->perPage) {
            return $perPage;
        }

        return in_array($perPage, $this->availablePerPageOptions(), true) ? $perPage : $this->perPage;
    }
}
