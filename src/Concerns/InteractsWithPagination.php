<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

trait InteractsWithPagination
{
    protected array $perPageOptions;

    protected int $perPage;

    protected bool $paginated = true;

    protected bool $simplePagination = false;

    public function perPage(int $perPage): static
    {
        $this->perPage = max(1, $perPage);

        return $this;
    }

    public function perPageOptions(?array $options): static
    {
        // Only whole numbers of at least 1: anything else (0, "abc") is dropped, not turned into a 1.
        $this->perPageOptions = array_values(array_map(intval(...), array_filter(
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
    public function getPerPageOptions(): array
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
        return $this->isPaginated() && count($this->getPerPageOptions()) > 1;
    }

    /**
     * False lists every row on one page, with no pagination under the table.
     */
    public function paginated(bool $paginated = true): static
    {
        $this->paginated = $paginated;

        return $this;
    }

    public function isPaginated(): bool
    {
        return $this->paginated;
    }

    /**
     * Previous and next only, without a total: the rows aren't counted, which is slow on a big table.
     */
    public function simplePagination(bool $simplePagination = true): static
    {
        $this->simplePagination = $simplePagination;

        return $this;
    }

    public function hasSimplePagination(): bool
    {
        return $this->simplePagination;
    }

    /**
     * The page of rows $state asks for, clamped to the last page. The page is read first: when it isn't full, it
     * is the last one, and how many rows there are follows from it without a COUNT. A table with summaries takes
     * the count from their query, which goes over every row anyway (see summaries()). With simplePagination(), one row more
     * than the page says whether there is a next one, and only a page past the last one takes a COUNT, to find the last.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function paginate(DataTableState $state): LengthAwarePaginator|Paginator|EloquentCollection|Collection|array
    {
        if (! $this->isPaginated()) {
            return $this->apply($state)->get();
        }

        $perPage = $this->allowedPerPage($state->perPage);
        $page = max(1, $state->page);
        $query = $this->apply($state);
        $limit = $this->simplePagination ? $perPage + 1 : $perPage;

        // A page whose offset doesn't fit in an integer (a URL can carry any number) is past the last one: read
        // as it is, the offset would wrap around to the first rows.
        $items = $page > intdiv(PHP_INT_MAX, $perPage)
            ? $query->getModel()->newCollection()
            : (clone $query)->offset(($page - 1) * $perPage)->limit($limit)->get();

        if ($this->simplePagination && ($items->isNotEmpty() || $page === 1)) {
            return $this->simplePaginator($items, $perPage, $page, $state);
        }

        if ($items->count() < $perPage && ($items->isNotEmpty() || $page === 1)) {
            $total = ($page - 1) * $perPage + $items->count();
        } else {
            $total = $this->hasSummaries() ? $this->summaryTotal($state) : $query->toBase()->getCountForPagination();
            $lastPage = max(1, (int) ceil($total / $perPage));

            if ($page > $lastPage) {
                $page = $lastPage;
                $items = (clone $query)->forPage($page, $perPage)->get();
            }
        }

        // Only a page past the last one gets here: what it is clamped to has no next one.
        if ($this->simplePagination) {
            return $this->simplePaginator($items, $perPage, $page, $state);
        }

        return Container::getInstance()->makeWith(LengthAwarePaginator::class, [
            'items' => $items,
            'total' => $total,
            'perPage' => $perPage,
            'currentPage' => $page,
            'options' => ['path' => Paginator::resolveCurrentPath(), 'pageName' => $state->pageName],
        ]);
    }

    protected function simplePaginator(EloquentCollection $items, int $perPage, int $page, DataTableState $state): Paginator
    {
        return Container::getInstance()->makeWith(Paginator::class, [
            'items' => $items,
            'perPage' => $perPage,
            'currentPage' => $page,
            'options' => ['path' => Paginator::resolveCurrentPath(), 'pageName' => $state->pageName],
        ]);
    }

    /**
     * $perPage if the table offers it, else its default page size: a URL can carry any number.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function allowedPerPage(int $perPage): int
    {
        if ($perPage === $this->perPage) {
            return $perPage;
        }

        return in_array($perPage, $this->getPerPageOptions(), true) ? $perPage : $this->perPage;
    }
}
