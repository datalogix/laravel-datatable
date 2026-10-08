<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class ActionTest extends TestCase
{
    /**
     * Route name lookups are only refreshed when the router actually
     * dispatches a request (or on `route:cache`) - registering a route
     * with ->name() in a test never triggers that on its own, so we
     * refresh it manually to make Route::has()/route() see it immediately.
     */
    protected function registerNamedRoute(string $uri, string $name): void
    {
        Route::get($uri, fn () => 'ok')->name($name);
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_show_edit_and_delete_are_preconfigured_factories(): void
    {
        $this->assertSame('show', Action::show()->name());
        $this->assertSame('eye', Action::show()->iconName());

        $this->assertSame('edit', Action::edit()->name());
        $this->assertSame('pencil', Action::edit()->iconName());

        $this->assertSame('delete', Action::delete()->name());
        $this->assertSame('trash', Action::delete()->iconName());
    }

    public function test_is_route_is_false_when_no_route_is_configured(): void
    {
        $action = Action::make('show');

        $this->assertFalse($action->isRoute());
    }

    public function test_is_route_is_true_when_the_route_is_a_closure(): void
    {
        $action = Action::make('show')->route(fn ($row) => "/posts/{$row}");

        $this->assertTrue($action->isRoute());
    }

    public function test_is_route_checks_the_router_for_a_string_route_name(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $existing = Action::make('show')->route('posts.show');
        $missing = Action::make('show')->route('posts.missing');

        $this->assertTrue($existing->isRoute());
        $this->assertFalse($missing->isRoute());
    }

    public function test_generate_route_returns_null_when_no_route_is_configured(): void
    {
        $action = Action::make('show');

        $this->assertNull($action->generateRoute('row'));
    }

    public function test_generate_route_resolves_a_closure_route(): void
    {
        $action = Action::make('show')->route(fn ($row, $action) => "/posts/{$row}/{$action->name()}");

        $this->assertSame('/posts/42/show', $action->generateRoute(42));
    }

    public function test_generate_route_returns_null_when_the_named_route_does_not_exist(): void
    {
        $action = Action::make('show')->route('posts.missing');

        $this->assertNull($action->generateRoute(42));
    }

    public function test_generate_route_resolves_a_named_route(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $action = Action::make('show')->route('posts.show');

        $this->assertSame(route('posts.show', 42), $action->generateRoute(42));
    }

    public function test_visible_and_hidden_accept_a_plain_boolean(): void
    {
        $visible = Action::make('show')->visible(false);
        $hidden = Action::make('show')->hidden(true);
        $shown = Action::make('show')->hidden(false);

        $this->assertFalse($visible->isVisible('row'));
        $this->assertFalse($hidden->isVisible('row'));
        $this->assertTrue($shown->isVisible('row'));
    }

    public function test_visible_accepts_a_closure_evaluated_per_row(): void
    {
        $action = Action::make('approve')->visible(fn ($row, $action) => $row === 'approvable' && $action->name() === 'approve');

        $this->assertTrue($action->isVisible('approvable'));
        $this->assertFalse($action->isVisible('other'));
    }

    public function test_hidden_accepts_a_closure_that_inverts_the_result(): void
    {
        $action = Action::make('approve')->hidden(fn ($row, $action) => $row === 'blocked');

        $this->assertFalse($action->isVisible('blocked'));
        $this->assertTrue($action->isVisible('anything-else'));
    }

    public function test_get_confirm_message_is_null_without_a_confirm_or_a_route(): void
    {
        $action = Action::make('approve');

        $this->assertNull($action->getConfirmMessage('row'));
    }

    public function test_get_confirm_message_warns_when_the_configured_route_does_not_exist(): void
    {
        $action = Action::make('show')->route('posts.missing');

        $this->assertSame('Route not found. Are you sure you want to proceed?', $action->getConfirmMessage('row'));
    }

    public function test_get_confirm_message_falls_back_to_the_configured_confirm_message(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $action = Action::make('show')->route('posts.show')->confirm('Sure?');

        $this->assertSame('Sure?', $action->getConfirmMessage('row'));
    }

    public function test_invoke_delegates_to_the_configured_component_method(): void
    {
        $action = Action::make('approve')->call('doSomething');

        $component = new class
        {
            public $received;

            public function doSomething($row)
            {
                $this->received = $row;

                return 'done';
            }
        };

        $this->assertSame('done', $action->invoke($component, 'the-row'));
        $this->assertSame('the-row', $component->received);
    }
}
