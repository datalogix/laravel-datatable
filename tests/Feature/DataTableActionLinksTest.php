<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

class DataTableActionLinksTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_a_confirmed_link_follows_its_own_target_instead_of_always_navigating(): void
    {
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::make('invoice')->url('/invoices/1.pdf')->confirm('Download?')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        $this->assertStringContainsString("el.target === '_blank' ? window.open(el.href, '_blank', 'noopener')", $html);
        $this->assertStringContainsString('window.location.assign(el.href)', $html);
        $this->assertStringNotContainsString('Livewire.navigate(&quot;/invoices', $html);
        $this->assertStringNotContainsString("Livewire.navigate('/invoices", $html);
    }

    public function test_a_link_waiting_for_its_confirmation_gets_no_wire_navigate(): void
    {
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::make('archive')->url('/posts/1/archive')->confirm('Archive?')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        // Livewire runs wire:navigate on mousedown, before the click could ask: the confirmed callback navigates.
        // (navigate: false itself is left out by the stub, which drops false attributes.)
        $this->assertStringContainsString('(true && el.origin === window.location.origin ? Livewire.navigate(el.href)', $html);
    }

    public function test_an_action_whose_route_is_not_registered_is_left_out(): void
    {
        config(['app.debug' => false]);
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::make('show')->route('posts.missing'), Action::make('approve')->call('approve')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        $this->assertStringNotContainsString('label="Show"', $html);
        $this->assertStringContainsString('label="Approve"', $html);
    }

    public function test_the_confirm_modal_shows_the_message_and_is_opened_by_tallkit_event(): void
    {
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::delete()->call('delete')];

        $test = Livewire::test(ConfiguredActionsPostsTable::class);
        $html = $test->html();
        $message = $test->instance()->dataTableModalName('confirm', $test->instance()->posts()).'-message';

        // tk:text renders nothing without content of its own: the message needs an element in its slot.
        $this->assertStringContainsString('<span id="'.$message.'" x-text="confirmMessage"></span>', $html);
        $this->assertStringContainsString('aria-describedby="'.$message.'"', $html);
        $this->assertStringContainsString("this.\$dispatch('tallkit:modal-show'", $html);
    }

    public function test_a_danger_action_asks_its_confirmation_with_a_danger_look(): void
    {
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::delete()->call('delete'), Action::make('archive')->call('archive')->confirm('Archive?')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        $this->assertStringContainsString("askConfirm('This action can\\u0027t be undone.', () => \$wire.runDataTableAction('posts', 'delete', 1), true)", $html);
        $this->assertStringContainsString("askConfirm('Archive?', () => \$wire.runDataTableAction('posts', 'archive', 1), false)", $html);
    }

    public function test_an_action_with_nothing_to_do_is_left_out(): void
    {
        config(['app.debug' => false]);
        Post::create(['title' => 'A']);

        ConfiguredActionsPostsTable::$actions = [Action::show(), Action::make('approve')->call('approve')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        $this->assertStringNotContainsString('label="Show"', $html);
        $this->assertStringContainsString('label="Approve"', $html);
    }

    public function test_an_action_label_and_icon_follow_the_row(): void
    {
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
    }
}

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
