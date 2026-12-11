<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Closure;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BaseAction;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

uses(TestCase::class);

/**
 * @return array<string, array{Closure(): BaseAction, string, string, string, string, ?string}>
 */
dataset('presets', fn () => [
    'show' => [Action::show(...), 'show', 'Show', 'eye', 'filled', null],
    'edit' => [Action::edit(...), 'edit', 'Edit', 'pencil', 'info', null],
    'delete' => [Action::delete(...), 'delete', 'Delete', 'trash', 'danger', "This action can't be undone."],
    'bulk delete' => [BulkAction::delete(...), 'delete', 'Delete selected', 'trash', 'danger', "This action can't be undone."],
]);

test('the presets come configured', function (Closure $make, string $name, string $label, string $icon, string $variant, ?string $confirm) {
    $action = $make();
    $subject = $action instanceof BulkAction ? collect() : 'row';

    expect($action->getName())->toBe($name);
    expect($action->getLabel())->toBe($label);
    expect($action->getIcon())->toBe($icon);
    expect($action->getAttributes()['variant'])->toBe($variant);
    expect($action->isDanger())->toBe($variant === 'danger');
    expect($action->getConfirmMessage($subject))->toBe($confirm);
})->with('presets');

test('confirm null takes the delete presets question off', function () {
    expect(Action::delete()->confirm(null)->getConfirmMessage('row'))->toBeNull();
    expect(BulkAction::delete()->confirm(null)->getConfirmMessage(collect()))->toBeNull();
});

test('another variant takes the danger look off', function () {
    expect(Action::delete()->variant('info')->isDanger())->toBeFalse();
});

test('a fixed confirm message is translated', function () {
    app()->setLocale('pt_BR');

    expect(Action::delete()->getConfirmMessage('row'))->toBe('Esta ação não pode ser desfeita.');
    expect(Action::make('approve')->confirm('Are you sure?')->getConfirmMessage('row'))->toBe('Tem certeza?');
});

test('a closure confirm message is left as it is and blank means none', function () {
    app()->setLocale('pt_BR');

    expect(Action::make('approve')->confirm(fn () => 'Are you sure?')->getConfirmMessage('row'))->toBe('Are you sure?');
    expect(Action::make('approve')->confirm(fn () => null)->getConfirmMessage('row'))->toBeNull();
    expect(Action::make('approve')->confirm(fn () => '')->getConfirmMessage('row'))->toBeNull();
    expect(Action::make('approve')->confirm('')->getConfirmMessage('row'))->toBeNull();
});

/**
 * @return array<string, array{Closure(Action): Action, bool, ?string, ?string}>
 */
dataset('behaviorReplacements', fn () => [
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
]);

test('route url call and handle using replace each other', function (Closure $configure, bool $hasUrl, ?string $invoked, ?string $url) {
    $component = new class
    {
        public function approve(mixed $row): string
        {
            return "called {$row}";
        }
    };

    $action = $configure(Action::make('approve'));

    expect($action->hasUrl())->toBe($hasUrl);
    expect($action->invoke($component, 'row'))->toBe($invoked);
    expect($action->getUrl('row'))->toBe($url);
})->with('behaviorReplacements');

test('an action with nothing to do is left out when not debugging', function () {
    config(['app.debug' => false]);

    expect(Action::show()->isRunnable())->toBeFalse();
    expect(BulkAction::delete()->isRunnable())->toBeFalse();
});

/**
 * @return array<string, array{Closure(): BaseAction}>
 */
dataset('runnableActions', fn () => [
    'url' => [fn () => Action::show()->url('https://example.com')],
    'route' => [fn () => Action::show()->route(fn () => '/posts')],
    'call' => [fn () => Action::show()->call('show')],
    'bulk handleUsing' => [fn () => BulkAction::delete()->handleUsing(fn () => null)],
]);

test('an action with something to do is runnable', function (Closure $make) {
    config(['app.debug' => false]);

    expect($make()->isRunnable())->toBeTrue();
})->with('runnableActions');

test('an action with nothing to do is refused while debugging', function () {
    config(['app.debug' => true]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table action [show] has nothing to do');

    Action::show()->isRunnable();
});

test('label and icon can be worked out from the row', function () {
    $action = Action::make('publish', icon: 'eye')
        ->label(fn (array $row, Action $action) => $row['published'] ? 'Unpublish' : "Publish via {$action->getName()}")
        ->icon(fn (array $row) => $row['published'] ? 'eye-off' : null);

    expect($action->getLabel(['published' => true]))->toBe('Unpublish');
    expect($action->getLabel(['published' => false]))->toBe('Publish via publish');
    expect($action->getIcon(['published' => true]))->toBe('eye-off');
    expect($action->getIcon(['published' => false]))->toBeNull();
});

test('without a row or once fixed the label and icon are the actions own', function () {
    $action = Action::make('publish', icon: 'eye')
        ->label(fn (array $row) => 'Unpublish')
        ->icon(fn (array $row) => 'eye-off');

    expect($action->getLabel())->toBe('Publish');
    expect($action->getIcon())->toBe('eye');
    expect($action->label('Toggle')->getLabel(['published' => true]))->toBe('Toggle');
    expect($action->icon('check')->getIcon(['published' => true]))->toBe('check');
});

test('a label closure that gives none falls back to the actions label', function () {
    $action = Action::make('publish')->label(fn (array $row) => $row['label']);

    expect($action->getLabel(['label' => null]))->toBe('Publish');
    expect($action->getLabel(['label' => '']))->toBe('Publish');
    expect($action->getLabel(['label' => 'Unpublish']))->toBe('Unpublish');
});

/**
 * @return array<string, array{Closure(): BulkAction, bool}>
 */
dataset('bulkConfirmations', fn () => [
    'no confirm' => [fn () => BulkAction::make('archive'), false],
    'a fixed message' => [fn () => BulkAction::make('archive')->confirm('Sure?'), false],
    'a closure message' => [fn () => BulkAction::make('archive')->confirm(fn ($records) => "Archive {$records->count()}?"), true],
    'an authorize() check' => [fn () => BulkAction::make('archive')->confirm('Sure?')->authorize(fn () => true), true],
]);

test('a bulk action loads the selected records to confirm only when a closure looks at them', function (Closure $make, bool $needsRecords) {
    expect($make()->needsRecordsToConfirm())->toBe($needsRecords);
})->with('bulkConfirmations');
