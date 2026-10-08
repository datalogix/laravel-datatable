<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;
use Livewire\WithFileUploads;

class PostsTable extends Component
{
    use InteractsWithDataTable;
    use WithFileUploads;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('slug'))
            ->exportable()
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required()->label('Título')));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
