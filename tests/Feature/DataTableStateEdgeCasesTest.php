<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

class DataTableStateEdgeCasesTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_a_filter_emptied_against_its_default_stays_in_the_url(): void
    {
        Livewire::test(PostsTableWithDefaultFilter::class)
            ->set('dataTableStates.posts.filters.title', '')
            ->assertSet('filters', ['posts' => ['title' => '']]);
    }

    public function test_a_filter_without_a_default_leaves_the_url_once_emptied(): void
    {
        $test = Livewire::test(PostsTableWithDefaultFilter::class)
            ->set('dataTableStates.posts.filters.slug', 'a')
            ->set('dataTableStates.posts.filters.slug', '');

        $this->assertEmpty($test->get('filters'));
    }

    public function test_a_filter_emptied_against_its_default_survives_a_reload(): void
    {
        Livewire::withQueryParams(['filters' => ['posts' => ['title' => '']]])
            ->test(PostsTableWithDefaultFilter::class)
            ->assertSet('dataTableStates.posts.filters', ['title' => '']);
    }

    public function test_a_link_that_brings_any_state_of_the_table_ignores_what_the_session_remembers(): void
    {
        session([$this->dataTableSessionKey(PostsTable::class) => ['search' => 'remembered', 'filters' => ['slug' => 'x']]]);

        Livewire::withQueryParams(['sort' => ['posts' => 'title~desc']])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.search', '')
            ->assertSet('dataTableStates.posts.filters', [])
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
    }

    public function test_a_table_name_that_is_not_a_javascript_identifier_is_watched_by_index(): void
    {
        $html = html_entity_decode(Livewire::test(PostsTableWithDashedName::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("\$watch(() => \$wire.dataTableStates['my-table'], () => resetSelection())", $html);
    }

    public function test_the_view_gets_the_page_the_rows_were_clamped_to(): void
    {
        Post::create(['title' => 'Only one']);

        Livewire::test(PostsTable::class)
            ->set('dataTableStates.posts.page', 9)
            ->assertDontSeeHtml('tooltip="Clear filters"');
    }

    public function test_the_table_events_only_reach_their_own_data_table(): void
    {
        $html = Livewire::test(PostsTable::class)->html();

        $this->assertStringContainsString('x-on:table-ready.stop="ready = true"', $html);
        $this->assertStringContainsString('x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"', $html);
    }
}

class PostsTableWithDefaultFilter extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->filter(SelectFilter::make('title')->options(['A' => 'A', 'B' => 'B'])->defaultValue('A'))
            ->filter(SelectFilter::make('slug')->options(['a' => 'A']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTableWithDashedName extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'my-table')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
