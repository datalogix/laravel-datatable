<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class);

test('running an action invokes the configured component method', function () {
    $post = Post::create(['title' => 'First post', 'is_admin' => false]);

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'approve', $post->id);

    expect($post->refresh()->slug)->toBe('approved');
});

test('running an action with a string key finds the record', function () {
    $post = Post::create(['title' => 'First post']);

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'approve', (string) $post->id);

    expect($post->refresh()->slug)->toBe('approved');
});

test('running an action returns what its handler returns', function () {
    $post = Post::create(['title' => 'First post']);

    Livewire::test(TitleActionPostsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'title', $post->id)
        ->assertReturned('First post');
});

test('an action is found by its whole name only', function () {
    $post = Post::create(['title' => 'First post']);
    $test = Livewire::test(PostsActionsTable::class);

    // Every name begins with '', and "approve" with 'appr': neither is the name of an action.
    foreach (['', 'appr'] as $name) {
        try {
            $test->call('runDataTableAction', 'actionsTable', $name, $post->id);
            $this->fail("[{$name}] ran an action.");
        } catch (LogicException $e) {
            expect($e->getMessage())->toBe("Data table [actionsTable] has no action named [{$name}].");
        }

        try {
            $test->call('runDataTableBulkAction', 'actionsTable', $name, [$post->id]);
            $this->fail("[{$name}] ran a bulk action.");
        } catch (LogicException $e) {
            expect($e->getMessage())->toBe("Data table [actionsTable] has no bulk action named [{$name}].");
        }
    }

    expect($post->refresh()->slug)->toBeNull();
    expect(Post::count())->toBe(1);
});

test('running an action with a key that is not a plain one is not found', function () {
    $post = Post::create(['title' => 'First post', 'is_admin' => false]);

    foreach ([[$post->id], null, '', ['id' => $post->id]] as $recordKey) {
        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableAction', 'actionsTable', 'approve', $recordKey)
            ->assertNotFound();
    }

    expect($post->refresh()->slug)->toBeNull();
});

test('running an action against a record that does not exist is not found', function () {
    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'approve', 999)
        ->assertNotFound();
});

test('running an action that is not visible for the record is forbidden server side even if forged', function () {
    $post = Post::make(['title' => 'Admin post']);
    $post->forceFill(['is_admin' => true])->save();

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'approve', $post->id)
        ->assertForbidden();

    expect($post->refresh()->slug)->toBeNull();
});

test('an action hidden from the ui is still rejected when invoked directly', function () {
    $post = Post::create(['title' => 'First post']);

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'forbidden', $post->id)
        ->assertForbidden();

    expect($post->refresh()->slug)->toBeNull();
});

class TitleActionPostsTable extends PostsActionsTable
{
    public function actionsTable(): DataTableBuilder
    {
        return parent::actionsTable()->action(Action::make('title')->handleUsing(fn (Post $post) => $post->title));
    }
}
