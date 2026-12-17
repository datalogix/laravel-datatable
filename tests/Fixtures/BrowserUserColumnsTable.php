<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The table the browser tests check tallkit's avatars on: the same user, with an image, in logo mode ("title") and
 * cropped as usual ("slug").
 */
class BrowserUserColumnsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        $user = fn (mixed $value, Post $post) => [
            'name' => $post->title,
            'image' => 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="16" height="8"><rect width="16" height="8" fill="#2563eb"/></svg>'),
        ];

        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(UserColumn::make('title')->logo()->formatUsing($user))
            ->column(UserColumn::make('slug')->formatUsing($user));
    }

    public function render(): View
    {
        return view('fixtures::posts-table');
    }
}
