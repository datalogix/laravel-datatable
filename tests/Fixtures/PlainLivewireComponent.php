<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Livewire\Component;

/**
 * A Livewire component that deliberately does NOT use
 * Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable, used to
 * exercise the "must use InteractsWithDataTable" guard in
 * Datalogix\DataTable\View\Components\DataTable::makeView().
 */
class PlainLivewireComponent extends Component
{
    public function render()
    {
        return view('fixtures::plain-livewire-component');
    }
}
