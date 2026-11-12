<?php

namespace Datalogix\DataTable\View\Components;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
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

        if (! in_array(InteractsWithDataTable::class, class_uses_recursive($livewire), true)) {
            throw new LogicException('The Livewire component must use InteractsWithDataTable to render <x-datatable>.');
        }

        $builder = $this->builder;
        $state = $livewire->resolveDataTableState($builder);
        $rows = $livewire->resolveDataTableRows($builder, $state);

        // A page past the last one was clamped: the view shows the page the rows are from.
        if ($rows instanceof LengthAwarePaginator && $rows->currentPage() !== $state->page) {
            $state = $state->withPage($rows->currentPage());
        }

        return view('datatable::datatable', [
            'builder' => $builder,
            'rows' => $rows,
            'state' => $state,
            'livewire' => $livewire,
            // Blade replaces it with the tag's attributes after render(); DataTableBuilder::toHtml() has none.
            'attributes' => new ComponentAttributeBag,
        ]);
    }
}
