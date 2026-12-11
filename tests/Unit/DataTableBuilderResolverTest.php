<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Datalogix\DataTable\Tests\Fixtures\ComputedPostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use LogicException;
use RuntimeException;

class DataTableBuilderResolverSubBuilder extends DataTableBuilder {}

class DataTableBuilderResolverNotABuilder
{
    public bool $mounted = false;

    public function posts(): string
    {
        return 'not-a-data-table-builder';
    }

    public function mount(): void
    {
        $this->mounted = true;
    }

    public function untyped()
    {
        return DataTableBuilder::make(key: 'untyped');
    }

    public function union(): DataTableBuilder|string
    {
        return DataTableBuilder::make(key: 'union');
    }

    public function nullable(): ?DataTableBuilder
    {
        return null;
    }

    public static function staticTable(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'static');
    }

    public function withParameter(string $type): DataTableBuilder
    {
        return DataTableBuilder::make(key: $type);
    }

    public function withOptionalParameter(string $type = 'optional'): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'withOptionalParameter');
    }

    public function subclass(): DataTableBuilderResolverSubBuilder
    {
        return DataTableBuilderResolverSubBuilder::make(key: 'subclass');
    }

    public function other(): Collection
    {
        throw new RuntimeException('other() must never run.');
    }

    protected function hidden(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'hidden');
    }
}

uses(TestCase::class);

test('it resolves the builder returned by a plain public method matching the key', function () {
    $builder = DataTableBuilderResolver::resolve(new PostsTable, 'posts');

    expect($builder)->toBeInstanceOf(DataTableBuilder::class);
    expect($builder->key)->toBe('posts');
});

test('it throws when the key names a method that does not exist on the component', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [missing] is not defined on the component.');

    DataTableBuilderResolver::resolve(new PostsTable, 'missing');
});

test('a key spelled in another case than the method is refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [POSTS] is not defined on the component.');

    DataTableBuilderResolver::resolve(new PostsTable, 'POSTS');
});

test('a key spelled in another case than a computed method is refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [POSTS] is not defined on the component.');

    DataTableBuilderResolver::resolve(new ComputedPostsTable, 'POSTS');
});

test('the browser cant call a method taking a builder', function () {
    $this->expectException(BindingResolutionException::class);

    Livewire::test(PostsTable::class)->call('resolveDataTableState');
});

test('it throws when the method exists but does not return a data table builder', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] must be a public method without required parameters declaring a DataTableBuilder return type.');

    DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'posts');
});

test('a key naming another method never runs it', function () {
    $component = new DataTableBuilderResolverNotABuilder;

    try {
        DataTableBuilderResolver::resolve($component, 'mount');
        $this->fail('mount() should have been refused.');
    } catch (LogicException) {
        expect($component->mounted)->toBeFalse();
    }
});

test('only a public instance method declaring a builder return type is accepted', function (string $key) {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("Data table [{$key}] must be a public method without required parameters declaring a DataTableBuilder return type.");

    DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, $key);
})->with('refusedMethods');

dataset('refusedMethods', fn () => [
    'no return type' => ['untyped'],
    'a union return type' => ['union'],
    'a nullable return type' => ['nullable'],
    'a static method' => ['staticTable'],
    'a protected method' => ['hidden'],
    'a required parameter' => ['withParameter'],
    'another class return type' => ['other'],
]);

test('a method declaring a subclass of the builder is accepted', function () {
    $builder = DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'subclass');

    expect($builder)->toBeInstanceOf(DataTableBuilderResolverSubBuilder::class);
    expect($builder->key)->toBe('subclass');
});

test('a method whose parameters are all optional is accepted', function () {
    $builder = DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'withOptionalParameter');

    expect($builder->key)->toBe('withOptionalParameter');
});

test('it reads a computed method as a property instead of calling it directly', function () {
    $component = Livewire::test(ComputedPostsTable::class)->instance();

    $builder = DataTableBuilderResolver::resolve($component, 'posts');

    expect($builder)->toBeInstanceOf(DataTableBuilder::class);
    expect($builder->key)->toBe('posts');
});

test('a computed builder is built once per request even when an action resolves it too', function () {
    $test = Livewire::test(ComputedPostsTable::class);

    ComputedPostsTable::$builds = 0;

    try {
        // The action resolves the table, then the render reads it again: both get the same computed builder.
        $test->call('sortDataTableBy', 'posts', 'title');

        expect(ComputedPostsTable::$builds)->toBe(1);
    } finally {
        ComputedPostsTable::$builds = 0;
    }
});
