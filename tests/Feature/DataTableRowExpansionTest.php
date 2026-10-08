<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithExpandableRows;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;

class DataTableRowExpansionTest extends TestCase
{
    use RendersTallKitStubs;

    protected function setUp(): void
    {
        parent::setUp();

        PostsTableWithExpandableRows::$built = 0;
    }

    public function test_no_expansion_is_built_until_a_row_is_opened(): void
    {
        foreach (range(1, 10) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        Livewire::test(PostsTableWithExpandableRows::class)
            ->assertDontSee('Details of');

        $this->assertSame(0, PostsTableWithExpandableRows::$built);
    }

    public function test_opening_a_row_builds_only_its_expansion_and_keeps_it_open_across_requests(): void
    {
        $post = Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        $test = Livewire::test(PostsTableWithExpandableRows::class)
            ->call('toggleDataTableRow', 'posts', $post->id)
            ->assertSee('Details of First')
            ->assertDontSee('Details of Second')
            ->assertSeeHtml('data-expanded="open"');

        $this->assertSame(1, PostsTableWithExpandableRows::$built);

        // Any other request (here, a page change) renders it open again instead of closing it.
        $test->call('pageNamedDataTableBy', 'posts', 1)->assertSee('Details of First');
    }

    public function test_toggling_an_open_row_closes_it(): void
    {
        $post = Post::create(['title' => 'First']);

        Livewire::test(PostsTableWithExpandableRows::class)
            ->call('toggleDataTableRow', 'posts', $post->id)
            ->call('toggleDataTableRow', 'posts', (string) $post->id)
            ->assertSet('dataTableExpandedRows', ['posts' => []])
            ->assertDontSee('Details of First');
    }

    public function test_each_row_has_the_toggle_call_on_its_open_and_close_buttons(): void
    {
        $post = Post::create(['title' => 'First']);

        $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("open:x-on:click=\"\$wire.toggleDataTableRow('posts', {$post->id})\"", $html);
        $this->assertStringContainsString("close:x-on:click=\"\$wire.toggleDataTableRow('posts', {$post->id})\"", $html);
    }

    public function test_the_list_of_open_rows_is_bounded(): void
    {
        $test = Livewire::test(PostsTableWithExpandableRows::class);

        foreach (range(1, 101) as $key) {
            $test->instance()->toggleDataTableRow('posts', $key);
        }

        $open = $test->instance()->dataTableExpandedRows['posts'];

        $this->assertCount(100, $open);
        $this->assertSame('2', $open[0]);
        $this->assertSame('101', $open[99]);
    }

    public function test_a_table_without_expandable_rows_refuses_the_toggle(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] has no expandable rows.');

        Livewire::test(PostsTable::class)->call('toggleDataTableRow', 'posts', 1);
    }

    public function test_the_client_cannot_set_the_open_rows_directly(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTableWithExpandableRows::class)->set('dataTableExpandedRows', ['posts' => ['1']]);
    }

    public function test_a_closed_row_shows_a_loading_indicator_while_its_expansion_is_built(): void
    {
        $post = Post::create(['title' => 'First']);

        $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("wire:target=\"toggleDataTableRow('posts', {$post->id})\"", $html);

        $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->call('toggleDataTableRow', 'posts', $post->id)->html(), ENT_QUOTES);

        $this->assertStringNotContainsString("wire:target=\"toggleDataTableRow('posts', {$post->id})\"", $html);
    }
}
