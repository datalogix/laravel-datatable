<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Closure;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BaseAction;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

class ActionBehaviorTest extends TestCase
{
    /**
     * @return array<string, array{Closure(): BaseAction, string, string, string, string, ?string}>
     */
    public static function presets(): array
    {
        return [
            'show' => [fn () => Action::show(), 'show', 'Show', 'eye', 'filled', null],
            'edit' => [fn () => Action::edit(), 'edit', 'Edit', 'pencil', 'info', null],
            'delete' => [fn () => Action::delete(), 'delete', 'Delete', 'trash', 'danger', "This action can't be undone."],
            'bulk delete' => [fn () => BulkAction::delete(), 'delete', 'Delete Selected', 'trash', 'danger', "This action can't be undone."],
        ];
    }

    #[DataProvider('presets')]
    public function test_the_presets_come_configured(Closure $make, string $name, string $label, string $icon, string $variant, ?string $confirm): void
    {
        $action = $make();
        $subject = $action instanceof BulkAction ? collect() : 'row';

        $this->assertSame($name, $action->name());
        $this->assertSame($label, $action->getLabel());
        $this->assertSame($icon, $action->getIcon());
        $this->assertSame($variant, $action->attributes()['variant']);
        $this->assertSame($variant === 'danger', $action->isDanger());
        $this->assertSame($confirm, $action->getConfirmMessage($subject));
    }

    public function test_confirm_null_takes_the_delete_presets_question_off(): void
    {
        $this->assertNull(Action::delete()->confirm(null)->getConfirmMessage('row'));
        $this->assertNull(BulkAction::delete()->confirm(null)->getConfirmMessage(collect()));
    }

    public function test_another_variant_takes_the_danger_look_off(): void
    {
        $this->assertFalse(Action::delete()->variant('info')->isDanger());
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

    /**
     * @return array<string, array{Closure(Action): Action, bool, ?string, ?string}>
     */
    public static function behaviorReplacements(): array
    {
        return [
            'call replaces handleUsing' => [fn (Action $action) => $action->handleUsing(fn ($row) => "handled {$row}")->call('approve'), false, 'called row', null],
            'handleUsing replaces call' => [fn (Action $action) => $action->call('approve')->handleUsing(fn ($row) => "handled {$row}"), false, 'handled row', null],
            'url replaces call' => [fn (Action $action) => $action->call('approve')->url('https://example.com'), true, null, 'https://example.com'],
            'url replaces handleUsing' => [fn (Action $action) => $action->handleUsing(fn ($row) => "handled {$row}")->url('https://example.com'), true, null, 'https://example.com'],
            'route replaces handleUsing' => [fn (Action $action) => $action->handleUsing(fn ($row) => "handled {$row}")->route(fn () => '/posts'), true, null, '/posts'],
            'call replaces url' => [fn (Action $action) => $action->url('https://example.com')->call('approve'), false, 'called row', null],
            'call replaces route' => [fn (Action $action) => $action->route(fn () => '/posts')->call('approve'), false, 'called row', null],
            'handleUsing replaces route' => [fn (Action $action) => $action->route(fn () => '/posts')->handleUsing(fn ($row) => "handled {$row}"), false, 'handled row', null],
            'the last url wins over a route' => [fn (Action $action) => $action->url('https://example.com')->route('posts.show', ['post' => 'id'])->url(fn () => 'https://example.org'), true, null, 'https://example.org'],
            'route replaces url' => [fn (Action $action) => $action->url('https://example.com')->route(fn () => '/posts'), true, null, '/posts'],
        ];
    }

    #[DataProvider('behaviorReplacements')]
    public function test_route_url_call_and_handle_using_replace_each_other(Closure $configure, bool $hasUrl, ?string $invoked, ?string $url): void
    {
        $component = new class
        {
            public function approve(mixed $row): string
            {
                return "called {$row}";
            }
        };

        $action = $configure(Action::make('approve'));

        $this->assertSame($hasUrl, $action->hasUrl());
        $this->assertSame($invoked, $action->invoke($component, 'row'));
        $this->assertSame($url, $action->resolveUrl('row'));
    }

    public function test_an_action_with_nothing_to_do_is_left_out_when_not_debugging(): void
    {
        config(['app.debug' => false]);

        $this->assertFalse(Action::show()->isRunnable());
        $this->assertFalse(BulkAction::delete()->isRunnable());
    }

    /**
     * @return array<string, array{Closure(): BaseAction}>
     */
    public static function runnableActions(): array
    {
        return [
            'url' => [fn () => Action::show()->url('https://example.com')],
            'route' => [fn () => Action::show()->route(fn () => '/posts')],
            'call' => [fn () => Action::show()->call('show')],
            'bulk handleUsing' => [fn () => BulkAction::delete()->handleUsing(fn () => null)],
        ];
    }

    #[DataProvider('runnableActions')]
    public function test_an_action_with_something_to_do_is_runnable(Closure $make): void
    {
        config(['app.debug' => false]);

        $this->assertTrue($make()->isRunnable());
    }

    public function test_an_action_with_nothing_to_do_is_refused_while_debugging(): void
    {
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
    }

    public function test_without_a_row_or_once_fixed_the_label_and_icon_are_the_actions_own(): void
    {
        $action = Action::make('publish', icon: 'eye')
            ->label(fn (array $row) => 'Unpublish')
            ->icon(fn (array $row) => 'eye-off');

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

    /**
     * @return array<string, array{Closure(): BulkAction, bool}>
     */
    public static function bulkConfirmations(): array
    {
        return [
            'no confirm' => [fn () => BulkAction::make('archive'), false],
            'a fixed message' => [fn () => BulkAction::make('archive')->confirm('Sure?'), false],
            'a closure message' => [fn () => BulkAction::make('archive')->confirm(fn ($records) => "Archive {$records->count()}?"), true],
            'an authorize() check' => [fn () => BulkAction::make('archive')->confirm('Sure?')->authorize(fn () => true), true],
        ];
    }

    #[DataProvider('bulkConfirmations')]
    public function test_a_bulk_action_loads_the_selected_records_to_confirm_only_when_a_closure_looks_at_them(Closure $make, bool $needsRecords): void
    {
        $this->assertSame($needsRecords, $make()->needsRecordsToConfirm());
    }
}
