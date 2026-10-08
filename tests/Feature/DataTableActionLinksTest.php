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

        ConfiguredActionsPostsTable::$actions = [Action::make('show')->route('posts.missing'), Action::make('approve')];

        $html = Livewire::test(ConfiguredActionsPostsTable::class)->html();

        $this->assertStringNotContainsString('label="Show"', $html);
        $this->assertStringContainsString('label="Approve"', $html);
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
