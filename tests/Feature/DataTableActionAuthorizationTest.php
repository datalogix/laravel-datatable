<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsAuthorizedActionsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class DataTableActionAuthorizationTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_an_action_runs_when_authorize_allows_the_row(): void
    {
        $post = Post::create(['title' => 'Open']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'publish', $post->id)
            ->assertOk();

        $this->assertSame('published', $post->fresh()->slug);
    }

    public function test_an_action_is_forbidden_server_side_when_authorize_denies_the_row(): void
    {
        $post = Post::create(['title' => 'Locked']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'publish', $post->id)
            ->assertForbidden();

        $this->assertNull($post->fresh()->slug);
    }

    public function test_an_action_the_row_is_not_authorized_for_is_not_rendered(): void
    {
        Post::create(['title' => 'Open']);
        Post::create(['title' => 'Locked']);

        $html = Livewire::test(PostsAuthorizedActionsTable::class)->html();

        $this->assertSame(1, substr_count($html, 'label="Publish"'));
    }

    public function test_a_bulk_action_runs_when_authorize_allows_the_selection(): void
    {
        $first = Post::create(['title' => 'Open']);
        $second = Post::create(['title' => 'Also open']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$first->id, $second->id])
            ->assertReturned(2);
    }

    public function test_a_bulk_action_is_forbidden_when_authorize_denies_the_selection(): void
    {
        $open = Post::create(['title' => 'Open']);
        $locked = Post::create(['title' => 'Locked']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$open->id, $locked->id])
            ->assertForbidden();

        $this->assertSame(0, Post::where('slug', 'archived')->count());
    }

    public function test_the_bulk_confirm_message_is_forbidden_too_when_authorize_denies_the_selection(): void
    {
        $locked = Post::create(['title' => 'Locked']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [$locked->id])
            ->assertForbidden();
    }

    public function test_authorize_receives_the_subject_and_the_action(): void
    {
        $received = null;
        $action = Action::make('publish')->authorize(function ($row, $action) use (&$received) {
            $received = [$row, $action];

            return true;
        });

        $this->assertTrue($action->isAuthorized('row'));
        $this->assertSame(['row', $action], $received);
        $this->assertTrue(BulkAction::make('archive')->isAuthorized(collect()));
    }

    public function test_a_selection_over_the_limit_is_refused_instead_of_trimmed(): void
    {
        $posts = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title]));

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'archive', $posts->pluck('id')->all())
            ->assertStatus(422);

        $this->assertSame(0, Post::where('slug', 'archived')->count());
    }

    public function test_duplicate_and_malformed_keys_do_not_count_towards_the_limit(): void
    {
        $first = Post::create(['title' => 'A']);
        $second = Post::create(['title' => 'B']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$first->id, $first->id, (string) $second->id, ['nested'], null, ''])
            ->assertReturned(2);
    }
}
