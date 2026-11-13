<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Tests\TestCase;

class BaseActionTest extends TestCase
{
    public function test_make_derives_a_default_label_from_the_name(): void
    {
        $action = Action::make('approve_post');

        $this->assertSame('approve_post', $action->name());
        $this->assertSame('Approve Post', $action->getLabel());
        $this->assertNull($action->getIcon());
    }

    public function test_make_accepts_an_explicit_label_and_icon(): void
    {
        $action = Action::make('approve', 'Approve now', 'check');

        $this->assertSame('Approve now', $action->getLabel());
        $this->assertSame('check', $action->getIcon());
    }

    public function test_icon_overrides_the_icon_name(): void
    {
        $action = Action::make('approve')->icon('thumbs-up');

        $this->assertSame('thumbs-up', $action->getIcon());
    }

    public function test_resolve_confirm_message_returns_null_when_no_confirm_is_configured(): void
    {
        $action = Action::make('approve');

        $this->assertNull($action->getConfirmMessage('row'));
    }

    public function test_resolve_confirm_message_returns_the_plain_string(): void
    {
        $action = Action::make('approve')->confirm('Are you sure?');

        $this->assertSame('Are you sure?', $action->getConfirmMessage('row'));
    }

    public function test_resolve_confirm_message_invokes_a_closure_with_the_subject_and_action(): void
    {
        $action = Action::make('approve')->confirm(function ($row, $action) {
            return "Confirm for {$row} via ".$action->name();
        });

        $this->assertSame('Confirm for my-row via approve', $action->getConfirmMessage('my-row'));
    }

    public function test_invoke_with_calls_the_handler_when_one_is_set(): void
    {
        $calls = [];

        $action = Action::make('approve')->handleUsing(function ($subject, $action, $component) use (&$calls) {
            $calls[] = [$subject, $action, $component];

            return 'handled';
        });

        $component = new class {};

        $this->assertSame('handled', $action->invoke($component, 'the-row'));
        $this->assertCount(1, $calls);
        $this->assertSame('the-row', $calls[0][0]);
        $this->assertSame($action, $calls[0][1]);
        $this->assertSame($component, $calls[0][2]);
    }

    public function test_invoke_with_returns_null_when_no_handler_or_component_method_is_configured(): void
    {
        $action = Action::make('approve');

        $this->assertNull($action->invoke(new class {}, 'the-row'));
    }

    public function test_invoke_with_calls_the_component_method_with_the_subject_when_no_arguments_are_configured(): void
    {
        $action = Action::make('approve')->call('doSomething');

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;

                return 'called';
            }
        };

        $this->assertSame('called', $action->invoke($component, 'the-row'));
        $this->assertSame(['the-row'], $component->received);
    }

    public function test_invoke_with_spreads_an_array_of_arguments_onto_the_component_method(): void
    {
        $action = Action::make('approve')->call('doSomething', ['one', 'two']);

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;
            }
        };

        $action->invoke($component, 'the-row');

        $this->assertSame(['one', 'two'], $component->received);
    }

    public function test_invoke_with_wraps_a_non_array_argument_value_into_an_array(): void
    {
        $action = Action::make('approve')->call('doSomething', fn () => 'solo-argument');

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;
            }
        };

        $action->invoke($component, 'the-row');

        $this->assertSame(['solo-argument'], $component->received);
    }

    public function test_invoke_with_resolves_a_closure_of_arguments(): void
    {
        $action = Action::make('approve')->call('doSomething', function ($subject, $action, $component) {
            return [$subject, $action->name()];
        });

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;
            }
        };

        $action->invoke($component, 'the-row');

        $this->assertSame(['the-row', 'approve'], $component->received);
    }

    public function test_invoke_with_passes_the_subject_when_the_arguments_closure_gives_an_empty_array(): void
    {
        $action = Action::make('approve')->call('doSomething', fn () => []);

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;
            }
        };

        $action->invoke($component, 'the-row');

        $this->assertSame(['the-row'], $component->received);
    }

    public function test_invoke_with_passes_null_when_the_arguments_closure_gives_null(): void
    {
        $action = Action::make('approve')->call('doSomething', fn () => null);

        $component = new class
        {
            public array $received = [];

            public function doSomething(...$arguments)
            {
                $this->received = $arguments;
            }
        };

        $action->invoke($component, 'the-row');

        $this->assertSame([null], $component->received);
    }
}
