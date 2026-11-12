<?php

namespace Datalogix\DataTable;

/**
 * @phpstan-consistent-constructor
 */
class DataTableState
{
    public readonly int $perPage;

    public function __construct(
        public readonly string $search = '',
        public readonly array $sorts = [],
        ?int $perPage = null,
        public readonly int $page = 1,
        public readonly string $pageName = 'page',
        public readonly array $filters = [],
    ) {
        $this->perPage = $perPage ?? static::defaultPerPage();
    }

    public static function fromArray(array $state): static
    {
        return new static(
            search: static::limitSearch(trim((string) ($state['search'] ?? ''))),
            sorts: is_array($state['sorts'] ?? null) ? $state['sorts'] : [],
            perPage: isset($state['perPage']) ? max(1, (int) $state['perPage']) : null,
            page: max(1, (int) ($state['page'] ?? 1)),
            pageName: (string) ($state['pageName'] ?? 'page'),
            filters: is_array($state['filters'] ?? null) ? $state['filters'] : [],
        );
    }

    public function withPage(int $page): static
    {
        return static::fromArray(['page' => $page] + $this->toArray());
    }

    protected static function defaultPerPage(): int
    {
        return max(1, (int) config('datatable.per_page', 15));
    }

    /**
     * The search runs as a LIKE against every searchable column, so an unbounded one is an unbounded query.
     */
    protected static function limitSearch(string $search): string
    {
        $maxLength = config('datatable.max_search_length', 255);

        return $maxLength === null ? $search : mb_substr($search, 0, max(1, (int) $maxLength));
    }

    public function toArray(): array
    {
        return [
            'search' => $this->search,
            'sorts' => $this->sorts,
            'perPage' => $this->perPage,
            'page' => $this->page,
            'pageName' => $this->pageName,
            'filters' => $this->filters,
        ];
    }
}
