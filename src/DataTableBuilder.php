<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Concerns\InteractsWithActions;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithBulkActions;
use Datalogix\DataTable\Concerns\InteractsWithColumns;
use Datalogix\DataTable\Concerns\InteractsWithEmptyMessage;
use Datalogix\DataTable\Concerns\InteractsWithExpandableRows;
use Datalogix\DataTable\Concerns\InteractsWithFilters;
use Datalogix\DataTable\Concerns\InteractsWithLoading;
use Datalogix\DataTable\Concerns\InteractsWithPagination;
use Datalogix\DataTable\Concerns\InteractsWithQuery;
use Datalogix\DataTable\Concerns\InteractsWithRecords;
use Datalogix\DataTable\Concerns\InteractsWithSearch;
use Datalogix\DataTable\Concerns\InteractsWithSort;
use Datalogix\DataTable\View\Components\DataTable;
use Illuminate\Contracts\Support\Htmlable;
use LogicException;
use Stringable;

class DataTableBuilder implements Htmlable, Stringable
{
    use InteractsWithActions;
    use InteractsWithAttributes;
    use InteractsWithBulkActions;
    use InteractsWithColumns;
    use InteractsWithEmptyMessage;
    use InteractsWithExpandableRows;
    use InteractsWithFilters;
    use InteractsWithLoading;
    use InteractsWithPagination;
    use InteractsWithQuery;
    use InteractsWithRecords;
    use InteractsWithSearch;
    use InteractsWithSort;

    public readonly string $key;

    private function __construct(public readonly ?string $name = null, ?string $key = null)
    {
        $function = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['function'] ?? null;

        $this->key = $key ?? $this->deriveKey($function, $name);
        $this->perPage((int) config('datatable.per_page', 15));
        $this->perPageOptions(array_values((array) config('datatable.per_page_options', [5, 10, 15, 20, 30, 50, 100])));
        $this->emptyMessage((string) config('datatable.empty_message', 'No records found.'));
        $this->loading(config('datatable.loading', true));
        $this->setAttributes(config('datatable.table', []));
    }

    public static function make(?string $name = null, ?string $key = null): static
    {
        return new static($name, $key);
    }

    protected function deriveKey(?string $function, ?string $name): string
    {
        if ($function === null || str_starts_with($function, '{closure')) {
            return $name ?? throw new LogicException(
                'Unable to automatically determine a unique key for this data table. Pass an explicit key via DataTableBuilder::make(key: ...).'
            );
        }

        return $function;
    }

    public function toHtml(): string
    {
        return (new DataTable($this))->toHtml();
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }
}
