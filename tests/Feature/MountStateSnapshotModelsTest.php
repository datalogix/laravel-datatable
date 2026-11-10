<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\MountStateSnapshot;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Database\Eloquent\Collection;

class MountStateSnapshotModelsTest extends TestCase
{
    public function test_a_model_goes_to_the_job_as_its_identifier_and_comes_back_fresh(): void
    {
        $post = Post::create(['title' => 'Before', 'slug' => 'before']);
        $component = new class
        {
            public ?Post $post = null;
        };
        $component->post = $post;

        $snapshot = MountStateSnapshot::capture($component, ['post']);

        $this->assertInstanceOf(ModelIdentifier::class, $snapshot['post']);
        $this->assertSame($post->getKey(), $snapshot['post']->id);
        $this->assertStringNotContainsString('Before', serialize($snapshot));

        $post->update(['title' => 'After']);
        $component->post = null;

        MountStateSnapshot::replay($component, $snapshot);

        $this->assertInstanceOf(Post::class, $component->post);
        $this->assertSame('After', $component->post->title);
    }

    public function test_a_collection_of_models_goes_as_their_identifiers(): void
    {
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

        $this->assertInstanceOf(ModelIdentifier::class, $snapshot['posts']);
        $this->assertSame(['One', 'Two'], $component->posts->pluck('title')->all());
    }
}
