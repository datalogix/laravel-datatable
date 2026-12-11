<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Concerns\Configurable;
use Datalogix\DataTable\Concerns\InteractsWithActions;
use Datalogix\DataTable\Concerns\InteractsWithAppearance;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithBulkActions;
use Datalogix\DataTable\Concerns\InteractsWithColumns;
use Datalogix\DataTable\Concerns\InteractsWithEmptyMessage;
use Datalogix\DataTable\Concerns\InteractsWithExpandableRows;
use Datalogix\DataTable\Concerns\InteractsWithExport;
use Datalogix\DataTable\Concerns\InteractsWithFilters;
use Datalogix\DataTable\Concerns\InteractsWithImport;
use Datalogix\DataTable\Concerns\InteractsWithLoading;
use Datalogix\DataTable\Concerns\InteractsWithPagination;
use Datalogix\DataTable\Concerns\InteractsWithQuery;
use Datalogix\DataTable\Concerns\InteractsWithRecords;
use Datalogix\DataTable\Concerns\InteractsWithRowAttributes;
use Datalogix\DataTable\Concerns\InteractsWithSearch;
use Datalogix\DataTable\Concerns\InteractsWithSessionPersistence;
use Datalogix\DataTable\Concerns\InteractsWithSort;
use Datalogix\DataTable\Concerns\InteractsWithSummaries;
use Datalogix\DataTable\View\Components\DataTable;
use Illuminate\Contracts\Support\Htmlable;
use LogicException;
use Stringable;

class DataTableBuilder implements Htmlable, Stringable
{
    use Configurable;
    use InteractsWithActions;
    use InteractsWithAppearance;
    use InteractsWithAttributes;
    use InteractsWithBulkActions;
    use InteractsWithColumns;
    use InteractsWithEmptyMessage;
    use InteractsWithExpandableRows;
    use InteractsWithExport;
    use InteractsWithFilters;
    use InteractsWithImport;
    use InteractsWithLoading;
    use InteractsWithPagination;
    use InteractsWithQuery;
    use InteractsWithRecords;
    use InteractsWithRowAttributes;
    use InteractsWithSearch;
    use InteractsWithSessionPersistence;
    use InteractsWithSort;
    use InteractsWithSummaries;

    /**
     * The keys of a table's own state (dataTableStates.<name>.<key>), which a table name can't be.
     */
    public const RESERVED_NAMES = ['sorts', 'sort', 'page', 'perPage', 'search', 'filters'];

    public readonly string $key;

    public readonly string $name;

    // Private on purpose: Livewire lets the browser call any public component method and builds its
    // class-typed arguments from the container, so resolveDataTableState() & co. must never get one that way.
    // Final so no subclass can change its signature: that is what makes make()'s new static() safe.
    final private function __construct(?string $name = null, ?string $key = null)
    {
        $function = $this->resolveCallingFunction();

        $this->key = $key ?? $this->deriveKey($function, $name);
        $this->name = $name ?? $this->key;

        // The name is a path in the component's state (dataTableStates.<name>.search) and in the URL: a dot
        // would nest it one level deeper, where nothing that syncs the state looks for it.
        if (str_contains($this->name, '.')) {
            throw new LogicException("The data table name [{$this->name}] can't contain a dot: name it like [".str_replace('.', '_', $this->name).'] instead.');
        }

        // Nor be one of the keys a table's state holds: "filters.search" would read as the filters of a table
        // without a name, not as the search of a table named "filters".
        if (in_array($this->name, static::RESERVED_NAMES, true)) {
            throw new LogicException("The data table name [{$this->name}] is reserved (".implode(', ', static::RESERVED_NAMES).'): name the method or pass make(name: ...) another way.');
        }

        $this->perPage((int) config('datatable.per_page', 15));
        $this->perPageOptions(array_values((array) config('datatable.per_page_options', [5, 10, 15, 20, 30, 50, 100])));
        $this->emptyMessage((string) config('datatable.empty_message', 'No records found.'));
        $this->emptySearchMessage((string) config('datatable.empty_search_message', 'No records match the search or filters.'));
        $this->loading(config('datatable.loading', true));
        $this->toggleableColumns((bool) config('datatable.toggleable_columns', false));
        $this->draggableColumns((bool) config('datatable.draggable_columns', false));
        $this->resizableColumns((bool) config('datatable.resizable_columns', false));
        $this->pinnableColumns((bool) config('datatable.pinnable_columns', false));
        $this->persistState((bool) config('datatable.persist_state', true));

        $maxSelection = config('datatable.max_selection', 1000);
        $this->maxSelection($maxSelection === null ? null : (int) $maxSelection);

        $minWidthCap = config('datatable.column_min_width_cap', 400);
        $this->columnMinWidthCap($minWidthCap === null ? null : (int) $minWidthCap);
        $this->attributes((array) config('datatable.table', []));
    }

    public static function make(?string $name = null, ?string $key = null): static
    {
        return (new static($name, $key))->applyConfigurations();
    }

    protected function resolveCallingFunction(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['class'] ?? null) === self::class && in_array($frame['function'], ['__construct', 'make', 'resolveCallingFunction'], true)) {
                continue;
            }

            return $frame['function'] ?? null;
        }

        return null;
    }

    protected function deriveKey(?string $function, ?string $name): string
    {
        // PHP 8.4 names a closure {closure:file:line}; before it, Namespace\{closure} inside a namespace.
        if ($function === null || str_contains($function, '{closure')) {
            return $name ?? throw new LogicException(
                'Unable to automatically determine a unique key for this data table. Pass an explicit key via DataTableBuilder::make(key: ...).'
            );
        }

        return $function;
    }

    /**
     * Whether the resolved state (sorts, page, per-page, search, filters) differs from what this builder
     * declares as the default, so the "Clear filters" action has something to offer.
     */
    public function hasNonDefaultState(DataTableState $state): bool
    {
        // Compared as the table applies them: a per-page or a sort it wouldn't accept from the URL changes nothing.
        return $state->page !== 1
            || $this->allowedPerPage($state->perPage) !== $this->getPerPage()
            || ($this->allowedSorts($state->sorts) ?: $this->getSorts()) !== $this->getSorts()
            || $this->isFiltered($state);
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
