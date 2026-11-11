<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

class ActionBehaviorTest extends TestCase
{
    public function test_the_delete_presets_ask_before_running(): void
    {
        $this->assertSame("This action can't be undone.", Action::delete()->getConfirmMessage('row'));
        $this->assertSame("This action can't be undone.", BulkAction::delete()->getConfirmMessage(collect()));
        $this->assertNull(Action::delete()->confirm(null)->getConfirmMessage('row'));
        $this->assertNull(BulkAction::delete()->confirm(null)->getConfirmMessage(collect()));
    }

    public function test_a_fixed_confirm_message_is_translated(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('Esta ação não pode ser desfeita.', Action::delete()->getConfirmMessage('row'));
        $this->assertSame('Tem certeza?', Action::make('approve')->confirm('Are you sure?')->getConfirmMessage('row'));
    }

    public function test_a_closure_confirm_message_is_left_as_it_is_and_blank_means_none(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('Are you sure?', Action::make('approve')->confirm(fn () => 'Are you sure?')->getConfirmMessage('row'));
        $this->assertNull(Action::make('approve')->confirm(fn () => null)->getConfirmMessage('row'));
        $this->assertNull(Action::make('approve')->confirm(fn () => '')->getConfirmMessage('row'));
        $this->assertNull(Action::make('approve')->confirm('')->getConfirmMessage('row'));
    }

    public function test_route_url_call_and_handle_using_replace_each_other(): void
    {
        $component = new class
        {
            public function approve(mixed $row): string
            {
                return "called {$row}";
            }
        };

        $action = Action::make('approve')->handleUsing(fn ($row) => "handled {$row}")->call('approve');
        $this->assertSame('called row', $action->invoke($component, 'row'));

        $action->handleUsing(fn ($row) => "handled {$row}");
        $this->assertSame('handled row', $action->invoke($component, 'row'));

        $action->url('https://example.com');
        $this->assertTrue($action->hasUrl());
        $this->assertNull($action->invoke($component, 'row'));

        $action->call('approve');
        $this->assertFalse($action->hasUrl());
        $this->assertSame('called row', $action->invoke($component, 'row'));

        $action->url('https://example.com')->route('posts.show', ['post' => 'id'])->url(fn () => 'https://example.org');
        $this->assertSame('https://example.org', $action->resolveUrl('row'));
    }

    public function test_an_action_with_nothing_to_do_is_left_out_or_refused_while_debugging(): void
    {
        config(['app.debug' => false]);

        $this->assertFalse(Action::show()->isRunnable());
        $this->assertFalse(BulkAction::delete()->isRunnable());
        $this->assertTrue(Action::show()->url('https://example.com')->isRunnable());
        $this->assertTrue(Action::show()->route(fn () => '/posts')->isRunnable());
        $this->assertTrue(Action::show()->call('show')->isRunnable());
        $this->assertTrue(BulkAction::delete()->handleUsing(fn () => null)->isRunnable());

        config(['app.debug' => true]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table action [show] has nothing to do');

        Action::show()->isRunnable();
    }

    public function test_label_and_icon_can_be_worked_out_from_the_row(): void
    {
        $action = Action::make('publish', icon: 'eye')
            ->label(fn (array $row, Action $action) => $row['published'] ? 'Unpublish' : "Publish via {$action->name()}")
            ->icon(fn (array $row) => $row['published'] ? 'eye-off' : null);

        $this->assertSame('Unpublish', $action->getLabel(['published' => true]));
        $this->assertSame('Publish via publish', $action->getLabel(['published' => false]));
        $this->assertSame('eye-off', $action->getIcon(['published' => true]));
        $this->assertNull($action->getIcon(['published' => false]));

        // Without a row (and once a fixed one replaces the closure): the label and icon the action was made with.
        $this->assertSame('Publish', $action->getLabel());
        $this->assertSame('eye', $action->getIcon());
        $this->assertSame('Toggle', $action->label('Toggle')->getLabel(['published' => true]));
        $this->assertSame('check', $action->icon('check')->getIcon(['published' => true]));
    }

    public function test_a_label_closure_that_gives_none_falls_back_to_the_actions_label(): void
    {
        $action = Action::make('publish')->label(fn (array $row) => $row['label']);

        $this->assertSame('Publish', $action->getLabel(['label' => null]));
        $this->assertSame('Publish', $action->getLabel(['label' => '']));
        $this->assertSame('Unpublish', $action->getLabel(['label' => 'Unpublish']));
    }

    public function test_the_delete_presets_look_dangerous(): void
    {
        $this->assertTrue(Action::delete()->isDanger());
        $this->assertTrue(BulkAction::delete()->isDanger());
        $this->assertSame('danger', Action::delete()->attributes()['variant']);
        $this->assertFalse(Action::show()->isDanger());
        $this->assertFalse(Action::delete()->variant('info')->isDanger());
    }
}
