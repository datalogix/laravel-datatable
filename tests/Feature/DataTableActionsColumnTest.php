<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithActionsColumn;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

class DataTableActionsColumnTest extends TestCase
{
    use ComparesTallKitColumnAttributes;

    public function test_the_actions_column_is_pinned_to_the_right_edge_in_the_header_the_rows_and_the_filter_row(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        Livewire::test(PostsTableWithActionsColumn::class)
            ->assertSeeHtml('<tk:table.column label="Actions" class="w-0" sticky />')
            ->assertSeeHtml('<tk:table.cell align="right" sticky>')
            ->assertSeeHtml('<td class="tk-table-sticky-column">&nbsp;</td>');
    }

    public function test_a_table_without_actions_renders_no_pinned_column(): void
    {
        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('label="Actions"')
            ->assertDontSeeHtml('tk-table-sticky-column');
    }

    public function test_the_actions_column_takes_no_part_in_the_order_the_visibility_or_the_resizing(): void
    {
        $html = Livewire::test(PostsTableWithActionsColumn::class)->html();

        $this->assertStringNotContainsString($this->tallKitColumnAttributeName('column-key').'="actions"', $html);
        // A col of its own, with no key: it only keeps the width it had.
        $this->assertStringContainsString('<tk:table.col fixed="actions" />', $html);
        $this->assertStringContainsString('<tk:table.column label="Actions" class="w-0" sticky />', $html);
    }

    public function test_each_action_route_is_built_once_per_row(): void
    {
        Post::create(['title' => 'A']);
        Post::create(['title' => 'B']);
        Post::create(['title' => 'C']);

        RoutedActionsPostsTable::$routes = 0;

        Livewire::test(RoutedActionsPostsTable::class);

        $this->assertSame(3, RoutedActionsPostsTable::$routes);
    }
}

class RoutedActionsPostsTable extends Component
{
    use InteractsWithDataTable;

    public static int $routes = 0;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->action(Action::make('open')->route(function (Post $post) {
                static::$routes++;

                return "/posts/{$post->id}";
            }));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
