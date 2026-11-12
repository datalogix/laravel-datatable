<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use LogicException;

class InteractsWithDataTableActionsTest extends TestCase
{
    public function test_running_an_action_invokes_the_configured_component_method(): void
    {
        $post = Post::create(['title' => 'First post', 'is_admin' => false]);

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'approve', $post->id);

        $this->assertSame('approved', $post->refresh()->slug);
    }

    public function test_running_an_unknown_action_throws_a_logic_exception(): void
    {
        $post = Post::create(['title' => 'First post']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [actionsTable] has no action named [missing].');

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'missing', $post->id);
    }

    public function test_running_an_action_with_a_key_that_is_not_a_plain_one_is_not_found(): void
    {
        $post = Post::create(['title' => 'First post', 'is_admin' => false]);

        foreach ([[$post->id], null, '', ['id' => $post->id]] as $recordKey) {
            Livewire::test(PostsActionsTable::class)
                ->call('runDataTableAction', 'actionsTable', 'approve', $recordKey)
                ->assertNotFound();
        }

        $this->assertNull($post->refresh()->slug);
    }

    public function test_running_an_action_against_a_record_that_does_not_exist_is_not_found(): void
    {
        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'approve', 999)
            ->assertNotFound();
    }

    public function test_running_an_action_that_is_not_visible_for_the_record_is_forbidden_server_side_even_if_forged(): void
    {
        $post = Post::make(['title' => 'Admin post']);
        $post->forceFill(['is_admin' => true])->save();

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'approve', $post->id)
            ->assertForbidden();

        $this->assertNull($post->refresh()->slug);
    }

    public function test_an_action_hidden_from_the_ui_is_still_rejected_when_invoked_directly(): void
    {
        $post = Post::create(['title' => 'First post']);

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'forbidden', $post->id)
            ->assertForbidden();

        $this->assertNull($post->refresh()->slug);
    }
}
