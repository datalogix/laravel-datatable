<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Livewire\Attributes\Computed;
use LogicException;
use ReflectionClass;

trait InteractsWithDataTable
{
    use InteractsWithDataTableActions;
    use InteractsWithDataTableBulkActions;
    use InteractsWithDataTableFilters;
    use InteractsWithDataTablePagination;
    use InteractsWithDataTableSearch;
    use InteractsWithDataTableSort;
    use InteractsWithDataTableState;

    protected function resolveDataTableBuilder(string $key): DataTableBuilder
    {
        try {
            $reflection = new ReflectionClass($this);
            $method = $reflection->getMethod($key);
            $builder = $method->getAttributes(Computed::class) !== []
                ? $this->{$key}
                : $this->{$key}();

            if ($builder instanceof DataTableBuilder) {
                return $builder;
            }
        } catch (\Throwable $e) {
            //
        }

        throw new LogicException("Livewire data table [{$key}] is not defined on the component.");
    }
}
