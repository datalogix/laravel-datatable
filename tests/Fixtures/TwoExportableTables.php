<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

class TwoExportableTables extends Component
{
    use InteractsWithDataTable;

    public function drafts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->async(1))
            ->importable();
    }

    public function published(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->async(1))
            ->importable();
    }

    public function render()
    {
        return '<div>{{ $this->drafts() }}{{ $this->published() }}</div>';
    }
}
