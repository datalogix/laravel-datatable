<?php

namespace Datalogix\DataTable;

class DataTableState
{
    public function __construct(
        public readonly string $search = '',
        public readonly array $sorts = [],
        public readonly int $perPage = 15,
        public readonly int $page = 1,
        public readonly string $pageName = 'page',
        public readonly array $filters = [],
    ) {}

    public static function fromArray(array $state): static
    {
        return new static(
            search: trim((string) ($state['search'] ?? '')),
            sorts: is_array($state['sorts'] ?? null) ? $state['sorts'] : [],
            perPage: max(1, (int) ($state['perPage'] ?? config('datatable.per_page', 15))),
            page: max(1, (int) ($state['page'] ?? 1)),
            pageName: (string) ($state['pageName'] ?? 'page'),
            filters: is_array($state['filters'] ?? null) ? $state['filters'] : [],
        );
    }
}
