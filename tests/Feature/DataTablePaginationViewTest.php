<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

/**
 * The footer's pagination and the search input, with the tk: tags' attributes evaluated.
 */
class DataTablePaginationViewTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_the_pagination_is_a_named_navigation_landmark(): void
    {
        Livewire::test(PaginatedPostsTable::class)
            ->assertSeeHtml('<nav aria-label="Table pagination" class="flex flex-wrap items-center justify-between gap-2">');
    }

    public function test_the_page_number_is_sent_on_change_not_while_it_is_typed(): void
    {
        Livewire::test(PaginatedPostsTable::class)
            ->assertSeeHtml('wire:model.live.change="dataTableStates.posts.page"')
            ->assertDontSeeHtml('wire:model.live="dataTableStates.posts.page"');
    }

    public function test_a_disabled_page_button_stays_visible_to_assistive_technology(): void
    {
        $html = Livewire::test(PaginatedPostsTable::class)
            ->assertSeeHtml('<tk:button disabled="disabled" action="pageDataTableTo(\'posts\', 0)" icon="chevron-left" tooltip="Previous page" />')
            ->html();

        $this->assertStringNotContainsString('aria-hidden="aria-hidden"', $html);
        $this->assertStringNotContainsString('rel="prev"', $html);
        $this->assertStringNotContainsString('rel="next"', $html);
    }

    public function test_the_total_is_written_like_any_other_count(): void
    {
        config(['datatable.number.thousands_separator' => '.']);

        $now = now();

        foreach (array_chunk(range(1, 1234), 500) as $chunk) {
            Post::insert(array_map(fn (int $i) => ['title' => "Post {$i}", 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        Livewire::test(PaginatedPostsTable::class)->assertSeeHtml('<span>1.234 results</span>');
    }

    public function test_the_search_input_stops_at_the_length_the_search_keeps(): void
    {
        Livewire::test(PaginatedPostsTable::class)->assertSeeHtml('aria-label="Search" maxlength="255"');

        config(['datatable.max_search_length' => null]);

        Livewire::test(PaginatedPostsTable::class)
            ->assertSeeHtml('aria-label="Search"')
            ->assertDontSeeHtml('maxlength=');
    }
}

class PaginatedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
