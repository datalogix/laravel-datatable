<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\View\ComponentAttributeBag;

uses(TestCase::class);

test('attributes defaults to the configured table attributes', function () {
    $builder = DataTableBuilder::make(key: 'attributes-default')->for(Post::class);

    expect($builder->getAttributes())->toBe(config('datatable.table'));
});

test('attributes replaces the whole attributes bag', function () {
    $builder = DataTableBuilder::make(key: 'attributes-set')
        ->for(Post::class)
        ->attributes(['class' => 'foo']);

    expect($builder->getAttributes())->toBe(['class' => 'foo']);
});

test('with attribute adds one attribute and keeps the others', function () {
    $builder = DataTableBuilder::make(key: 'attributes-with')
        ->for(Post::class)
        ->attributes([])
        ->withAttribute('class', 'foo')
        ->withAttribute('id', 'bar')
        ->withAttribute('disabled');

    expect($builder->getAttributes())->toBe(['class' => 'foo', 'id' => 'bar', 'disabled' => true]);
});

test('a null attribute is left out of the tag', function () {
    $builder = DataTableBuilder::make(key: 'attributes-null')
        ->for(Post::class)
        ->attributes([])
        ->withAttribute('disabled', null);

    expect((string) $builder->getAttributesBag())->toBe('');
});

test('a method that does not exist is an error, never an attribute', function () {
    expect(fn () => DataTableBuilder::make(key: 'attributes-no-magic')->sortabel())
        ->toThrow(\Error::class, 'Call to undefined method');
});

test('attributes bag returns a component attribute bag', function () {
    $builder = DataTableBuilder::make(key: 'attributes-bag')
        ->for(Post::class)
        ->attributes(['class' => 'foo']);

    $bag = $builder->getAttributesBag();

    expect($bag)->toBeInstanceOf(ComponentAttributeBag::class);
    expect($bag->get('class'))->toBe('foo');
});

test('when, unless and tap run their callback instead of becoming attributes', function (object $target) {
    $calls = [];

    $result = $target
        ->when(true, function ($self) use (&$calls) {
            $calls[] = 'when';
        })
        ->when(false, function () use (&$calls) {
            $calls[] = 'skipped';
        })
        ->unless(false, function ($self) use (&$calls) {
            $calls[] = 'unless';
        })
        ->tap(function ($self) use (&$calls, $target) {
            $calls[] = $self === $target ? 'tap' : 'other';
        });

    expect($result)->toBe($target)
        ->and($calls)->toBe(['when', 'unless', 'tap'])
        ->and($target->getAttributes())->not->toHaveKeys(['when', 'unless', 'tap']);
})->with([
    'builder' => fn () => DataTableBuilder::make(name: 'posts')->for(Post::class),
    'column' => fn () => TextColumn::make('title'),
    'filter' => fn () => InputFilter::make('title'),
    'action' => fn () => Action::make('edit'),
]);

test('when adds to the builder only when the condition holds', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->when(false, fn (DataTableBuilder $builder) => $builder->column(TextColumn::make('slug')))
        ->when(true, fn (DataTableBuilder $builder) => $builder->column(TextColumn::make('title')));

    expect(array_map(fn ($column) => $column->getName(), $builder->getColumns()))->toBe(['title']);
});
