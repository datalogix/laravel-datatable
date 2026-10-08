<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\DataTableBuilderResolver;

trait InteractsWithDataTable
{
    use InteractsWithDataTableActions;
    use InteractsWithDataTableBulkActions;
    use InteractsWithDataTableExport;
    use InteractsWithDataTableFilters;
    use InteractsWithDataTableImport;
    use InteractsWithDataTablePagination;
    use InteractsWithDataTableRowExpansion;
    use InteractsWithDataTableSearch;
    use InteractsWithDataTableSort;
    use InteractsWithDataTableState;

    /**
     * The name a table's modal (confirm, export, import) is opened by. Modals listen for it on the whole
     * document, so it carries the component's id: two components on one page, each with a table() of its
     * own, would otherwise open each other's.
     */
    public function dataTableModalName(string $modal, DataTableBuilder $builder): string
    {
        return "datatable-{$modal}-{$this->getId()}-{$builder->key}";
    }

    protected function resolveDataTableBuilder(string $key): DataTableBuilder
    {
        return DataTableBuilderResolver::resolve($this, $key);
    }
}
