<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use LogicException;
use ReflectionMethod;

uses(TestCase::class);

test('it throws when no key can be derived from a closure call site', function () {
    $fn = (fn () => DataTableBuilder::make());

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Unable to automatically determine a unique key for this data table.');

    $fn();
});

test('an explicit key avoids the closure derivation exception', function () {
    $builder = makeFromClosure();

    expect($builder->key)->toBe('explicit-key');
    expect($builder->name)->toBe('explicit-key');
});

test('a name with a dot is refused with a name that works instead', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table name [admin.users] can\'t contain a dot: name it like [admin_users] instead.');

    DataTableBuilder::make(name: 'admin.users', key: 'users');
});

test('a key with a dot and no name is refused too since the name comes from it', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table name [admin.users] can\'t contain a dot');

    DataTableBuilder::make(key: 'admin.users');
});

test('a name gives the key when the call site is a closure', function () {
    $fn = fn () => DataTableBuilder::make(name: 'users');

    expect($fn()->key)->toBe('users');
});

test('a calling method named make still gives the key', function () {
    expect((new KeyedTables)->make()->key)->toBe('make');
});

function makeFromClosure(): DataTableBuilder
{
    $fn = fn () => DataTableBuilder::make(key: 'explicit-key');

    return $fn();
}

test('resolve calling function returns null when the call stack is exhausted', function () {
    // debug_backtrace() can never actually return an empty array from any
    // real call site reachable in a test (there is always at least a
    // PHPUnit-internal frame above make()/__construct()), so this forces
    // it via a namespaced override - see tests/Support/OverrideFlags.php.
    $builder = DataTableBuilder::make(key: 'reflection-target');
    $method = new ReflectionMethod($builder, 'resolveCallingFunction');

    OverrideFlags::$emptyBacktrace = true;

    try {
        expect($method->invoke($builder))->toBeNull();
    } finally {
        OverrideFlags::$emptyBacktrace = false;
    }
});

test('a closure named the way php before 8 4 names it gets no key', function () {
    // PHP 8.2 and 8.3 name a closure in a namespace Namespace\{closure}; 8.4 names it {closure:file:line}.
    $builder = DataTableBuilder::make(key: 'reflection-target');
    $method = new ReflectionMethod($builder, 'deriveKey');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Unable to automatically determine a unique key for this data table.');

    $method->invoke($builder, 'App\Livewire\{closure}', null);
});

test('to html throws outside of a livewire render cycle', function () {
    $builder = DataTableBuilder::make(key: 'unit-builder-no-livewire')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('must be rendered inside a Livewire component');

    $builder->toHtml();
});

test('to html renders inside a livewire render cycle', function () {
    $html = renderInsideLivewire(fn (DataTableBuilder $builder) => $builder->toHtml());

    $this->assertStringContainsString('<tk:table.columns.row>', $html);
});

test('to string renders inside a livewire render cycle', function () {
    $html = renderInsideLivewire(fn (DataTableBuilder $builder) => (string) $builder);

    $this->assertStringContainsString('<tk:table.columns.row>', $html);
});

/**
 * Pushes a component using InteractsWithDataTable onto Livewire's component stack, the way Livewire does
 * around mount()/render(), so Livewire::current() resolves to it.
 *
 * @param  callable(DataTableBuilder): string  $render
 */
function renderInsideLivewire(callable $render): string
{
    HandleComponents::$componentStack[] = Livewire::test(PostsTable::class)->instance();

    try {
        return $render(DataTableBuilder::make(key: 'unit-builder-with-livewire')
            ->for(Post::class)
            ->column(TextColumn::make('title')));
    } finally {
        array_pop(HandleComponents::$componentStack);
    }
}

test('max selection defaults to 1000', function () {
    expect(DataTableBuilder::make(key: 'max-selection-default')->getMaxSelection())->toBe(1000);
});

test('max selection can be turned off through config', function () {
    config(['datatable.max_selection' => null]);

    expect(DataTableBuilder::make(key: 'max-selection-off')->getMaxSelection())->toBeNull();
});

test('max selection can be set per table', function (?int $maxSelection, ?int $expected) {
    expect(DataTableBuilder::make(key: 'max-selection-custom')->maxSelection($maxSelection)->getMaxSelection())->toBe($expected);
})->with('maxSelections');

dataset('maxSelections', fn () => [
    'a limit' => [50, 50],
    'zero, clamped to one' => [0, 1],
    'null, no limit' => [null, null],
]);

test('two columns with the same name are refused', function () {
    $builder = DataTableBuilder::make(key: 'duplicate-columns')->column(TextColumn::make('title'));

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has a column named [title]. Give each column its own name.');

    $builder->column(TextColumn::make('title', 'Another label'));
});

test('unnamed builders get a unique name derived from their key', function () {
    $first = (new KeyedTables)->firstTable();
    $second = (new KeyedTables)->secondTable();

    expect($first->name)->toBe($first->key);
    expect($second->name)->toBe($second->key);
    expect($first->key)->toBe('firstTable');
    expect($second->key)->toBe('secondTable');
});

test('an explicit name is kept as is', function () {
    $builder = DataTableBuilder::make(name: 'custom', key: 'irrelevant')->for(Post::class);

    expect($builder->name)->toBe('custom');
});

test('every name the state or the query string uses is reserved', function () {
    // Spelled out, not read back from DataTableBuilder::RESERVED_NAMES: a name dropped from it must fail here.
    foreach (['sorts', 'sort', 'page', 'perPage', 'search', 'filters'] as $name) {
        try {
            DataTableBuilder::make(name: $name, key: 'reserved');
            $this->fail("[{$name}] should have been refused.");
        } catch (LogicException $exception) {
            $this->assertStringContainsString("The data table name [{$name}] is reserved", $exception->getMessage());
        }
    }
});

/**
 * Stands in for a component: a builder's key is the name of the method that makes it.
 */
class KeyedTables
{
    /**
     * A component method that happens to be named make(): only the builder's own make() is skipped.
     */
    public function make(): DataTableBuilder
    {
        return DataTableBuilder::make();
    }

    public function firstTable(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class);
    }

    public function secondTable(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class);
    }
}
