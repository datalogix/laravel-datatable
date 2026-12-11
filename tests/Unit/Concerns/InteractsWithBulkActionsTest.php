<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

uses(TestCase::class);

test('bulk actions all hidden from the user leave nothing to select rows for', function () {
    $builder = DataTableBuilder::make(key: 'bulk-actions-hidden')
        ->for(Post::class)
        ->bulkAction(BulkAction::delete()->call('deleteSelected')->hidden());

    expect($builder->hasBulkActions())->toBeFalse();

    $builder->bulkAction(BulkAction::make('archive')->call('archive')->visible(fn () => true));

    expect($builder->hasBulkActions())->toBeTrue();
});

test('a bulk action with nothing to do leaves nothing to select rows for', function () {
    config(['app.debug' => false]);

    $builder = DataTableBuilder::make(key: 'bulk-actions-noop')
        ->for(Post::class)
        ->bulkAction(BulkAction::make('noop'));

    expect($builder->getVisibleBulkActions())->toBe([]);
    expect($builder->hasBulkActions())->toBeFalse();
});

test('visible bulk actions lists the ones the user can run in their order', function () {
    $builder = DataTableBuilder::make(key: 'bulk-actions-visible')
        ->for(Post::class)
        ->bulkAction($archive = BulkAction::make('archive')->call('archive'))
        ->bulkAction(BulkAction::make('hidden')->call('hidden')->hidden())
        ->bulkAction($publish = BulkAction::make('publish')->call('publish'));

    expect($builder->getVisibleBulkActions())->toBe([$archive, $publish]);
});

test('find bulk action returns the matching action', function () {
    $delete = BulkAction::delete();

    $builder = DataTableBuilder::make(key: 'bulk-actions-find')
        ->for(Post::class)
        ->bulkAction($delete);

    expect($builder->findBulkAction('delete'))->toBe($delete);
});

test('find bulk action returns null when not found', function () {
    $builder = DataTableBuilder::make(key: 'bulk-actions-find-missing')
        ->for(Post::class)
        ->bulkAction(BulkAction::delete());

    expect($builder->findBulkAction('missing'))->toBeNull();
});

test('two bulk actions by the same name are refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has a bulk action named [delete]. Give each bulk action its own name.');

    DataTableBuilder::make(key: 'bulk-duplicate')->bulkAction(BulkAction::delete())->bulkAction(BulkAction::make('delete'));
});

test('a bulk action can be hidden with a boolean or a closure', function () {
    expect(BulkAction::make('archive')->isVisible())->toBeTrue();
    expect(BulkAction::make('archive')->hidden()->isVisible())->toBeFalse();
    expect(BulkAction::make('archive')->hidden()->visible()->isVisible())->toBeTrue();
    expect(BulkAction::make('archive')->visible(fn (BulkAction $action) => $action->getName() !== 'archive')->isVisible())->toBeFalse();
    expect(BulkAction::make('archive')->hidden(fn (BulkAction $action) => true)->isVisible())->toBeFalse();
});

test('a bulk action clears the selection unless told to keep it', function () {
    expect(BulkAction::make('archive')->shouldKeepSelection())->toBeFalse();
    expect(BulkAction::make('archive')->keepSelection()->shouldKeepSelection())->toBeTrue();
});

test('has bulk actions works out the visible closures once until an action is added', function () {
    $calls = 0;

    $builder = DataTableBuilder::make(key: 'bulk-actions-memo')
        ->for(Post::class)
        ->bulkAction(BulkAction::make('archive')->call('archive')->visible(function () use (&$calls) {
            $calls++;

            return false;
        }));

    expect($builder->hasBulkActions())->toBeFalse();
    expect($builder->hasBulkActions())->toBeFalse();
    expect($builder->hasBulkActions())->toBeFalse();
    expect($calls)->toBe(1);

    $builder->bulkAction(BulkAction::make('publish')->call('publish'));

    expect($builder->hasBulkActions())->toBeTrue();
    expect($calls)->toBe(2);
});

test('bulk action adds several bulk actions in order', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->bulkAction(BulkAction::make('archive'), BulkAction::delete());

    expect(array_map(fn ($action) => $action->getName(), $builder->getBulkActions()))->toBe(['archive', 'delete']);
});
