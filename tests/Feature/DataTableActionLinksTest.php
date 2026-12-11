<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

afterEach(function () {
    ConfiguredActionsPostsTable::$actions = [];

});

test('an action whose route is not registered is left out', function () {
    config(['app.debug' => false]);
    Post::create(['title' => 'A']);

    ConfiguredActionsPostsTable::$actions = [Action::make('show')->route('posts.missing'), Action::make('approve')->call('approve')];

    $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

    $this->assertStringNotContainsString('label="Show"', $html);
    $this->assertStringContainsString('label="Approve"', $html);
});

test('a link action shows no loading state and a call action does', function () {
    $post = Post::create(['title' => 'A']);

    ConfiguredActionsPostsTable::$actions = [Action::make('open')->url(fn (Post $post) => "/posts/{$post->id}"), Action::make('approve')->call('approve')];

    $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

    $this->assertStringContainsString('<tk:button size="sm" href="/posts/'.$post->id.'" label="Open"', $html);
    $this->assertStringContainsString('<tk:button size="sm" loading="loading" label="Approve"', $html);
});

test('a bulk confirmation asks through tallkit and runs the action once confirmed', function () {
    $this->assertStringContainsString('window.tallkit.confirm({ message, danger }).then((confirmed) => confirmed && run())', DataTableScript::contents());
    $this->assertStringNotContainsString('confirmMessage', DataTableScript::contents());
    $this->assertStringNotContainsString("'confirm'", Livewire::test(ConfiguredActionsPostsTable::class)->html());
});

test('a confirmed action runs on the component through tallkit confirm', function () {
    Post::create(['title' => 'A']);

    ConfiguredActionsPostsTable::$actions = [Action::delete()->call('delete'), Action::make('archive')->call('archive')->confirm('Archive?')];

    $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

    // The question itself is tallkit's (the array `confirm` the stub leaves out): the click is the plain call.
    $this->assertStringContainsString("x-on:click=\"\$wire.runDataTableAction('posts', 'delete', 1)\"", html_entity_decode($html, ENT_QUOTES));
    $this->assertStringNotContainsString('askConfirm', $html);
});

test('an action with nothing to do is left out', function () {
    config(['app.debug' => false]);
    Post::create(['title' => 'A']);

    ConfiguredActionsPostsTable::$actions = [Action::show(), Action::make('approve')->call('approve')];

    $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

    $this->assertStringNotContainsString('label="Show"', $html);
    $this->assertStringContainsString('label="Approve"', $html);
});

test('an action label and icon follow the row', function () {
    Post::create(['title' => 'Draft']);
    Post::create(['title' => 'Live']);

    ConfiguredActionsPostsTable::$actions = [
        Action::make('toggle')
            ->call('toggle')
            ->label(fn (Post $post) => $post->title === 'Live' ? 'Unpublish' : 'Publish')
            ->icon(fn (Post $post) => $post->title === 'Live' ? 'eye-off' : 'eye'),
    ];

    $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

    $this->assertStringContainsString('label="Publish"', $html);
    $this->assertStringContainsString('label="Unpublish"', $html);
    $this->assertStringContainsString('icon="eye-off"', $html);
});

class ConfiguredActionsPostsTable extends Component
{
    use InteractsWithDataTable;

    /** @var array<int, Action> */
    public static array $actions = [];

    public function posts(): DataTableBuilder
    {
        $builder = DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        foreach (static::$actions as $action) {
            $builder->action($action);
        }

        return $builder;
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
