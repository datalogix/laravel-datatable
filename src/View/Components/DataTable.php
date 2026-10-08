<?php

namespace Datalogix\DataTable\View\Components;

use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Contracts\View\View;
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

        return view('datatable::datatable', [
            'builder' => $builder,
            'rows' => $livewire->resolveDataTableRows($builder, $state),
            'state' => $state,
            'livewire' => $livewire,
        ]);
    }
}
