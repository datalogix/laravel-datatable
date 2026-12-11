<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\MountStateSnapshot;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

uses(TestCase::class);

test('a model goes to the job as its identifier and comes back fresh', function () {
    $post = Post::create(['title' => 'Before', 'slug' => 'before']);
    $component = new class
    {
        public ?Post $post = null;
    };
    $component->post = $post;

    $snapshot = MountStateSnapshot::capture($component, ['post']);

    expect($snapshot['post'])->toBeInstanceOf(ModelIdentifier::class);
    expect($snapshot['post']->id)->toBe($post->getKey());
    $this->assertStringNotContainsString('Before', serialize($snapshot));

    $post->update(['title' => 'After']);
    $component->post = null;

    MountStateSnapshot::replay($component, $snapshot);

    expect($component->post)->toBeInstanceOf(Post::class);
    expect($component->post->title)->toBe('After');
});

test('a collection of models goes as their identifiers', function () {
    Post::create(['title' => 'One', 'slug' => 'one']);
    Post::create(['title' => 'Two', 'slug' => 'two']);
    $component = new class
    {
        public ?Collection $posts = null;
    };
    $component->posts = Post::all();

    $snapshot = MountStateSnapshot::capture($component, ['posts']);
    $component->posts = null;

    MountStateSnapshot::replay($component, $snapshot);

    expect($snapshot['posts'])->toBeInstanceOf(ModelIdentifier::class);
    expect($component->posts->pluck('title')->all())->toBe(['One', 'Two']);
});

test('replaying a model deleted since the capture fails', function () {
    $post = Post::create(['title' => 'Gone', 'slug' => 'gone']);
    $component = new class
    {
        public ?Post $post = null;
    };
    $component->post = $post;

    $snapshot = MountStateSnapshot::capture($component, ['post']);
    $post->delete();

    $this->expectException(ModelNotFoundException::class);

    MountStateSnapshot::replay($component, $snapshot);
});
