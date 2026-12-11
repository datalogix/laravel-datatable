<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsAuthorizedActionsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('an action runs when authorize allows the row', function () {
    $post = Post::create(['title' => 'Open']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'publish', $post->id)
        ->assertOk();

    expect($post->fresh()->slug)->toBe('published');
});

test('an action is forbidden server side when authorize denies the row', function () {
    $post = Post::create(['title' => 'Locked']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableAction', 'actionsTable', 'publish', $post->id)
        ->assertForbidden();

    expect($post->fresh()->slug)->toBeNull();
});

test('an action the row is not authorized for is not rendered', function () {
    Post::create(['title' => 'Open']);
    Post::create(['title' => 'Locked']);

    $html = Livewire::test(PostsAuthorizedActionsTable::class)->html();

    expect(substr_count($html, 'label="Publish"'))->toBe(1);
});

test('an action is rendered only on the rows it is visible for', function () {
    Post::create(['title' => 'Open']);
    Post::make(['title' => 'Admin'])->forceFill(['is_admin' => true])->save();

    $html = Livewire::test(PostsActionsTable::class)->html();

    expect(substr_count($html, 'label="Approve"'))->toBe(1);
    $this->assertStringNotContainsString('label="Forbidden"', $html);
});

test('a bulk action runs when authorize allows the selection', function () {
    $first = Post::create(['title' => 'Open']);
    $second = Post::create(['title' => 'Also open']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$first->id, $second->id])
        ->assertReturned(2);
});

test('a bulk action is forbidden when authorize denies the selection', function () {
    $open = Post::create(['title' => 'Open']);
    $locked = Post::create(['title' => 'Locked']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$open->id, $locked->id])
        ->assertForbidden();

    expect(Post::where('slug', 'archived')->count())->toBe(0);
});

test('the bulk confirm message is forbidden too when authorize denies the selection', function () {
    $locked = Post::create(['title' => 'Locked']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [$locked->id])
        ->assertForbidden();
});

test('a selection over the limit is refused instead of trimmed', function () {
    $posts = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title]));

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'archive', $posts->pluck('id')->all())
        ->assertStatus(422);

    expect(Post::where('slug', 'archived')->count())->toBe(0);
});

test('duplicate and malformed keys do not count towards the limit', function () {
    $first = Post::create(['title' => 'A']);
    $second = Post::create(['title' => 'B']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'archive', [$first->id, $first->id, (string) $second->id, ['nested'], null, ''])
        ->assertReturned(2);
});
