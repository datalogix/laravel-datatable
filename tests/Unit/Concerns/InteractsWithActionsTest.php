<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

uses(TestCase::class);

test('an action with nothing to do does not make an action column', function () {
    config(['app.debug' => false]);

    $builder = DataTableBuilder::make(key: 'actions-not-runnable')
        ->for(Post::class)
        ->action(Action::make('noop'));

    expect($builder->hasActions())->toBeFalse();
    expect($builder->fixedColumnsCount())->toBe(0);

    $builder->action(Action::make('archive')->call('archive'));

    expect($builder->hasActions())->toBeTrue();
});

test('actions display defaults to inline', function () {
    $builder = DataTableBuilder::make(key: 'actions-default-display')
        ->for(Post::class);

    expect($builder->shouldUseActionsDropdownForCount(10))->toBeFalse();
});

test('actions as dropdown switches the display mode', function () {
    $builder = DataTableBuilder::make(key: 'actions-dropdown')
        ->for(Post::class)
        ->actionsAsDropdown();

    expect($builder->shouldUseActionsDropdownForCount(3))->toBeTrue();
});

test('actions inline switches back to inline', function () {
    $builder = DataTableBuilder::make(key: 'actions-inline')
        ->for(Post::class)
        ->actionsAsDropdown()
        ->actionsInline();

    expect($builder->shouldUseActionsDropdownForCount(10))->toBeFalse();
});

test('dropdown threshold boundary is respected', function () {
    $builder = DataTableBuilder::make(key: 'actions-threshold')
        ->for(Post::class)
        ->actionsAsDropdown(threshold: 3);

    expect($builder->shouldUseActionsDropdownForCount(2))->toBeFalse();
    expect($builder->shouldUseActionsDropdownForCount(3))->toBeTrue();
    expect($builder->shouldUseActionsDropdownForCount(4))->toBeTrue();
});

test('dropdown threshold is clamped to a minimum of one', function () {
    $builder = DataTableBuilder::make(key: 'actions-threshold-clamp')
        ->for(Post::class)
        ->actionsAsDropdown(threshold: 0);

    expect($builder->shouldUseActionsDropdownForCount(0))->toBeFalse();
    expect($builder->shouldUseActionsDropdownForCount(1))->toBeTrue();
});

test('find action returns the matching action', function () {
    $show = Action::show();

    $builder = DataTableBuilder::make(key: 'actions-find')
        ->for(Post::class)
        ->action($show)
        ->action(Action::edit());

    expect($builder->findAction('show'))->toBe($show);
});

test('find action returns null when not found', function () {
    $builder = DataTableBuilder::make(key: 'actions-find-missing')
        ->for(Post::class)
        ->action(Action::show());

    expect($builder->findAction('missing'))->toBeNull();
});

test('two actions by the same name are refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has an action named [edit]. Give each action its own name.');

    DataTableBuilder::make(key: 'actions-duplicate')->action(Action::edit())->action(Action::make('edit'));
});

test('action adds several actions in order', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->action(Action::edit(), Action::delete());

    expect(array_map(fn ($action) => $action->getName(), $builder->getActions()))->toBe(['edit', 'delete']);
});
