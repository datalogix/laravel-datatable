<?php

namespace Datalogix\DataTable\View\Components;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;
use Livewire\Livewire;
use LogicException;

class DataTable extends Component
{
    public function __construct(
        public DataTableBuilder $builder,
    ) {}

    public function render(): View
    {
        return $this->makeView();
    }

    public function toHtml(): string
    {
        return $this->makeView()->render();
    }

    protected function makeView(): View
    {
        $livewire = Livewire::current();

        if (! $livewire) {
            throw new LogicException('The <x-datatable> component must be rendered inside a Livewire component.');
        }

        if (! method_exists($livewire, 'resolveDataTableState') || ! method_exists($livewire, 'resolveDataTableRows')) {
            throw new LogicException('The Livewire component must use InteractsWithDataTable to render <x-datatable>.');
        }

        $builder = $this->builder;
        $state = $livewire->resolveDataTableState($builder);
        $rows = $livewire->resolveDataTableRows($builder, $state);

        // A page past the last one was clamped: the view shows the page the rows are from.
        if ($rows instanceof LengthAwarePaginator && $rows->currentPage() !== $state->page) {
            $state = DataTableState::fromArray(['page' => $rows->currentPage()] + $state->toArray());
        }

        return view('datatable::datatable', [
            'builder' => $builder,
            'rows' => $rows,
            'state' => $state,
            'livewire' => $livewire,
        ]);
    }
}
