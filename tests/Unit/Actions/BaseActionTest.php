<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('make derives a default label from the name', function () {
    $action = Action::make('approve_post');

    expect($action->getName())->toBe('approve_post');
    expect($action->getLabel())->toBe('Approve Post');
    expect($action->getIcon())->toBeNull();
});

test('authorize receives the subject and the action', function () {
    $received = null;
    $action = Action::make('publish')->authorize(function ($row, $action) use (&$received) {
        $received = [$row, $action];

        return true;
    });

    expect($action->isAuthorized('row'))->toBeTrue();
    expect($received)->toBe(['row', $action]);
    expect(BulkAction::make('archive')->isAuthorized(collect()))->toBeTrue();
});

test('resolve confirm message invokes a closure with the subject and action', function () {
    $action = Action::make('approve')->confirm(fn ($row, $action) => "Confirm for {$row} via ".$action->getName());

    expect($action->getConfirmMessage('my-row'))->toBe('Confirm for my-row via approve');
});

test('invoke with calls the handler when one is set', function () {
    $calls = [];

    $action = Action::make('approve')->handleUsing(function ($subject, $action, $component) use (&$calls) {
        $calls[] = [$subject, $action, $component];

        return 'handled';
    });

    $component = new class {};

    expect($action->invoke($component, 'the-row'))->toBe('handled');
    expect($calls)->toHaveCount(1);
    expect($calls[0][0])->toBe('the-row');
    expect($calls[0][1])->toBe($action);
    expect($calls[0][2])->toBe($component);
});

test('invoke with returns null when no handler or component method is configured', function () {
    $action = Action::make('approve');

    expect($action->invoke(new class {}, 'the-row'))->toBeNull();
});

test('invoke with calls the component method with the subject when no arguments are configured', function () {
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

    expect($action->invoke($component, 'the-row'))->toBe('called');
    expect($component->received)->toBe(['the-row']);
});

test('invoke with spreads an array of arguments onto the component method', function () {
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

    expect($component->received)->toBe(['one', 'two']);
});

test('invoke with wraps a non array argument value into an array', function () {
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

    expect($component->received)->toBe(['solo-argument']);
});

test('invoke with resolves a closure of arguments', function () {
    $action = Action::make('approve')->call('doSomething', fn ($subject, $action, $component) => [$subject, $action->getName()]);

    $component = new class
    {
        public array $received = [];

        public function doSomething(...$arguments)
        {
            $this->received = $arguments;
        }
    };

    $action->invoke($component, 'the-row');

    expect($component->received)->toBe(['the-row', 'approve']);
});

test('invoke with passes the subject when the arguments closure gives an empty array', function () {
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

    expect($component->received)->toBe(['the-row']);
});

test('invoke with passes null when the arguments closure gives null', function () {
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

    expect($component->received)->toBe([null]);
});
