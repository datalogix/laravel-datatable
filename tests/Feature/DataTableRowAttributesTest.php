<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('row attributes are worked out from each record', function () {
    $draft = Post::create(['title' => 'Draft', 'slug' => 'draft']);
    $done = Post::create(['title' => 'Done', 'slug' => 'done']);

    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->rowAttributes(fn (Post $post) => ['class' => $post->slug === 'draft' ? 'opacity-50' : null, 'data-slug' => $post->slug]);

    expect($builder->rowAttributesFor($draft)->getAttributes())->toBe(['class' => 'opacity-50', 'data-slug' => 'draft'])
        ->and($builder->rowAttributesFor($done)->getAttributes())->toBe(['data-slug' => 'done'])
        ->and(DataTableBuilder::make(name: 'posts')->for(Post::class)->rowAttributes(['data-row' => true])->rowAttributesFor($done)->getAttributes())->toBe(['data-row' => true]);
});

test('a record url makes the row open it, leaving its links and buttons alone', function () {
    $post = Post::create(['title' => 'Hello']);

    $attributes = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->rowAttributes(['class' => 'font-bold'])
        ->recordUrl(fn (Post $post) => "/posts/{$post->id}")
        ->rowAttributesFor($post)
        ->getAttributes();

    expect($attributes['class'])->toBe('cursor-pointer font-bold')
        ->and($attributes['data-record-url'])->toBe('/posts/1')
        ->and($attributes['x-on:click'])->toBe("if (! \$event.target.closest('a, button, input, select, textarea, label, summary, [role=button], [data-row-click=off]')) { \$event.ctrlKey || \$event.metaKey ? window.open('\\/posts\\/1', '_blank') : window.location.assign('\\/posts\\/1') }");
});

test('a record url can always open a new tab', function () {
    $post = Post::create(['title' => 'Hello']);

    $attributes = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->recordUrl(fn () => 'https://example.com', newTab: true)
        ->rowAttributesFor($post)
        ->getAttributes();

    expect($attributes['x-on:click'])->toEndWith("{ window.open('https:\\/\\/example.com', '_blank') }");
});

test('a row whose url is unsafe or null is not clickable', function (mixed $url) {
    $post = Post::create(['title' => 'Hello']);

    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->recordUrl(fn () => $url);

    expect($builder->recordUrlFor($post))->toBeNull()
        ->and($builder->rowAttributesFor($post)->getAttributes())->toBe([]);
})->with(['javascript' => ['javascript:alert(1)'], 'null' => [null]]);

test('the rows render with their attributes', function () {
    Post::create(['title' => 'Hello']);

    $html = html_entity_decode(Livewire::test(RowAttributesPostsTable::class)->html(), ENT_QUOTES);

    expect($html)->toContain('data-record-url="/posts/1"')
        ->and($html)->toContain('data-slug="hello"');
});

class RowAttributesPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->rowAttributes(['data-slug' => 'hello'])
            ->recordUrl(fn (Post $post) => "/posts/{$post->id}");
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
