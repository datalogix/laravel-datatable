<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Livewire\Attributes\Computed;
use LogicException;
use ReflectionClass;
use ReflectionException;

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
            $method = (new ReflectionClass($this))->getMethod($key);
        } catch (ReflectionException) {
            throw new LogicException("Livewire data table [{$key}] is not defined on the component.");
        }

        $builder = $method->getAttributes(Computed::class) !== []
            ? $this->{$key}
            : $this->{$key}();

        if (! $builder instanceof DataTableBuilder) {
            throw new LogicException("Livewire data table [{$key}] is not defined on the component.");
        }

        return $builder;
    }
}
