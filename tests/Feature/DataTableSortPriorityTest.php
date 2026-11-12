<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefaultSort;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class DataTableSortPriorityTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_a_header_click_tells_the_server_whether_shift_was_held(): void
    {
        $html = html_entity_decode(Livewire::test(PostsTableWithDefaultSort::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("sortableAction=\"sortDataTableBy('posts', 'slug', \$event.shiftKey)\"", $html);
    }

    public function test_with_one_sort_no_header_shows_a_priority(): void
    {
        $this->assertStringNotContainsString('container:suffix', Livewire::test(PostsTableWithDefaultSort::class)->html());
    }

    public function test_with_several_sorts_each_sorted_header_shows_its_place(): void
    {
        $html = Livewire::test(PostsTableWithDefaultSort::class)
            ->call('sortDataTableBy', 'posts', 'slug', true)
            ->html();

        $this->assertMatchesRegularExpression('/name="title"[^>]*container:suffix="1"/', $html);
        $this->assertMatchesRegularExpression('/name="slug"[^>]*container:suffix="2"/', $html);
    }

    public function test_with_several_sorts_each_sorted_header_is_named_with_its_place(): void
    {
        $html = Livewire::test(PostsTableWithDefaultSort::class)
            ->call('sortDataTableBy', 'posts', 'slug', true)
            ->html();

        $this->assertMatchesRegularExpression('/name="title"[^>]*container:aria-label="Title \(sort 1\)"/', $html);
        $this->assertMatchesRegularExpression('/name="slug"[^>]*container:aria-label="Slug \(sort 2\)"/', $html);
    }

    public function test_with_one_sort_a_header_is_named_by_its_label_alone(): void
    {
        $this->assertStringNotContainsString('container:aria-label', Livewire::test(PostsTableWithDefaultSort::class)->html());
    }

    public function test_the_sort_place_in_a_headers_name_is_translated(): void
    {
        app()->setLocale('pt_BR');

        $html = Livewire::test(PostsTableWithDefaultSort::class)
            ->call('sortDataTableBy', 'posts', 'slug', true)
            ->html();

        $this->assertMatchesRegularExpression('/name="slug"[^>]*container:aria-label="Slug \(ordenação 2\)"/', $html);
    }
}
