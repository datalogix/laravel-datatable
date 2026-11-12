<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithSlotsAndAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class DataTableComponentTest extends TestCase
{
    public function test_the_component_attributes_go_on_the_wrapper_with_its_class_merged(): void
    {
        Livewire::test(PostsTableWithSlotsAndAttributes::class)
            ->assertSeeHtml('class="relative space-y-4 mt-4"')
            ->assertSeeHtml('data-testid="posts-table"');
    }

    public function test_the_wrapper_keeps_its_own_class_without_component_attributes(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml('class="relative space-y-4"')
            ->assertDontSeeHtml('data-testid=');
    }

    public function test_the_header_and_actions_slots_are_rendered_with_their_attributes(): void
    {
        Livewire::test(PostsTableWithSlotsAndAttributes::class)
            ->assertSeeHtml('<div class="mb-4"><h2>Posts header</h2></div>')
            ->assertSeeHtml('<div class="ms-auto"><a href="/posts/create">New post</a></div>');
    }

    public function test_an_x_data_on_the_tag_is_dropped_so_the_tables_own_stays_the_only_one(): void
    {
        $html = Livewire::test(PostsTableWithOwnXData::class)
            ->assertSeeHtml('data-testid="posts-table"')
            ->html();

        $this->assertStringNotContainsString('mine: 1', $html);
        $this->assertSame(1, substr_count($html, 'x-data="{'."\n".'            // The columns'));
    }
}

class PostsTableWithOwnXData extends PostsTable
{
    public function render()
    {
        return <<<'BLADE'
            <div><x-datatable :builder="$this->posts()" x-data="{ mine: 1 }" data-testid="posts-table" /></div>
        BLADE;
    }
}
