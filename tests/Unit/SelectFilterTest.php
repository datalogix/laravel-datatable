<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use LogicException;

uses(TestCase::class, RendersTallKitStubs::class);

test('options defaults to an empty array', function () {
    $filter = SelectFilter::make('status');

    expect($filter->getOptions())->toBe([]);
});

test('options sets and getoptions returns the configured options', function () {
    $filter = SelectFilter::make('status')->options(['open' => 'Open', 'closed' => 'Closed']);

    expect($filter->getOptions())->toBe(['open' => 'Open', 'closed' => 'Closed']);
});

test('options can be reassigned', function () {
    $filter = SelectFilter::make('status')->options(['a' => 'A']);
    $filter->options(['b' => 'B']);

    expect($filter->getOptions())->toBe(['b' => 'B']);
});

test('options take enum cases or the enum class by their values', function () {
    $expected = ['draft' => 'Draft', 'published' => 'Published'];

    expect(SelectFilter::make('status')->options(SelectFilterStatus::cases())->getOptions())->toBe($expected);
    expect(SelectFilter::make('status')->options(SelectFilterStatus::class)->getOptions())->toBe($expected);
});

test('options take records and collections like the select does', function () {
    $records = [['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Linus']];

    expect(SelectFilter::make('author_id')->options($records)->getOptions())->toBe([1 => 'Ada', 2 => 'Linus']);
    expect(SelectFilter::make('author_id')->options(collect([1 => 'Ada', 2 => 'Linus']))->getOptions())->toBe([1 => 'Ada', 2 => 'Linus']);
});

test('options take a model class or a query like the select does', function () {
    $ada = Post::create(['title' => 'Ada']);
    $linus = Post::create(['title' => 'Linus']);

    expect(SelectFilter::make('post_id')->options(Post::class)->getOptions())->toBe([$ada->id => 'Ada', $linus->id => 'Linus']);
    expect(SelectFilter::make('post_id')->options(Post::query()->where('title', 'Linus'))->getOptions())->toBe([$linus->id => 'Linus']);
});

test('options from a query run it only when first read, and only once', function () {
    $ada = Post::create(['title' => 'Ada']);
    $query = Post::query();
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $filter = SelectFilter::make('post_id')->options($query);
    $query->where('title', 'Nobody');

    expect($queries)->toBe(0);
    expect($filter->getOptions())->toBe([$ada->id => 'Ada']);
    $filtered = Post::query();
    $filter->apply($filtered, DataTableState::fromArray(['filters' => ['post_id' => $ada->id]]));
    expect($filtered->getBindings())->toBe([$ada->id]);
    expect($queries)->toBe(1);
});

test('options given again replace a query not read yet', function () {
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $filter = SelectFilter::make('post_id')->options(Post::class)->options(['a' => 'A']);

    expect($filter->getOptions())->toBe(['a' => 'A']);
    expect($queries)->toBe(0);
});

test('a columns filterable takes an enum class first', function () {
    $filter = TextColumn::make('status')->filterable(SelectFilterStatus::class)->getFilter();

    expect($filter)->toBeInstanceOf(SelectFilter::class);
    expect($filter->getName())->toBe('status');
    expect($filter->getOptions())->toBe(['draft' => 'Draft', 'published' => 'Published']);
});

test('a plain list still sends its keys', function () {
    $filter = SelectFilter::make('active')->options(['No', 'Yes']);

    expect($filter->getOptions())->toBe(['No', 'Yes']);
    expect($filter->selectOptions())->toBe([['value' => 0, 'label' => 'No'], ['value' => 1, 'label' => 'Yes']]);
});

test('the value an enum case sends gets through the allowlist', function () {
    $query = Post::query();

    SelectFilter::make('status')->options(SelectFilterStatus::cases())
        ->apply($query, DataTableState::fromArray(['filters' => ['status' => 'draft']]));

    expect($query->getBindings())->toBe(['draft']);
});

test('the id a record sends gets through the allowlist', function () {
    $query = Post::query();

    SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
        ->apply($query, DataTableState::fromArray(['filters' => ['author_id' => '1']]));

    expect($query->getBindings())->toBe(['1']);
});

test('a records field name is no value of the allowlist', function () {
    $query = Post::query();

    SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
        ->apply($query, DataTableState::fromArray(['filters' => ['author_id' => 'name']]));

    expect($query->getBindings())->toBe([]);
});

test('a value only loosely equal to an option is refused', function (bool $multiple, mixed $value) {
    $query = Post::query();

    SelectFilter::make('status')->options(['1' => 'Yes'])->multiple($multiple)
        ->apply($query, DataTableState::fromArray(['filters' => ['status' => $value]]));

    expect($query->getBindings())->toBe([]);
})->with('looselyEqualValues');

dataset('looselyEqualValues', fn () => [
    'one value' => [false, '1.0'],
    'several values' => [true, ['1.0']],
]);

test('options take an enums label over its name', function () {
    expect(SelectFilter::make('status')->options(SelectFilterLabelledStatus::class)->getOptions())->toBe(['d' => 'Rascunho']);
});

test('options take a pure enum by its case names', function () {
    expect(SelectFilter::make('priority')->options(SelectFilterPriority::class)->getOptions())->toBe(['Low' => 'Low', 'High' => 'High']);
});

test('options read records by their value and label title or text fields', function () {
    $records = [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'title' => 'B'], ['value' => 'c', 'text' => 'C']];

    expect(SelectFilter::make('slug')->options($records)->getOptions())->toBe(['a' => 'A', 'b' => 'B', 'c' => 'C']);
});

test('a model without a label field is labelled by its key', function () {
    $post = (new Post)->forceFill(['id' => 7]);

    expect(SelectFilter::make('post_id')->options(collect([$post]))->getOptions())->toBe([7 => 7]);
});

test('a list of option groups goes to the select as it is', function () {
    $filter = SelectFilter::make('slug')->options([['a' => 'A'], ['b' => 'B']]);

    expect($filter->selectOptions())->toBe([['a' => 'A'], ['b' => 'B']]);
});

test('a select filter with full text matches its option as text', function () {
    $query = Post::query();

    SelectFilter::make('slug')->options(['a' => 'A'])->fullText()
        ->apply($query, DataTableState::fromArray(['filters' => ['slug' => 'a']]));

    expect($query->getQuery()->wheres[0]['type'])->toBe('Fulltext');
});

test('a boolean filter translates its labels', function () {
    app()->setLocale('pt_BR');

    expect(BooleanFilter::make('is_admin')->getOptions())->toBe(['1' => 'Sim', '0' => 'Não']);
});

test('a boolean filter takes false as no', function () {
    $query = Post::query();

    BooleanFilter::make('is_admin')->apply($query, DataTableState::fromArray(['filters' => ['is_admin' => false]]));

    expect($query->getBindings())->toBe([false]);
});

test('a string that is no enum or model is a single option', function () {
    $filter = SelectFilter::make('status')->options('Pending');

    expect($filter->getOptions())->toBe(['Pending']);
    expect($filter->selectOptions())->toBe([['value' => 0, 'label' => 'Pending']]);
});

test('a boolean filter refuses multiple', function () {
    expect(BooleanFilter::make('is_admin')->multiple(false)->isMultiple())->toBeFalse();

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('A BooleanFilter picks one value: yes, no or either.');

    BooleanFilter::make('is_admin')->multiple();
});

test('a select filter offers all as its empty option like a boolean one', function () {
    $render = fn ($filter) => $filter->render(DataTableState::fromArray([]), 'posts')->render();

    $this->assertStringContainsString('placeholder="All"', $render(SelectFilter::make('slug')->options(['a' => 'A'])));
    $this->assertStringContainsString('placeholder="All"', $render(BooleanFilter::make('is_admin')));
    $this->assertStringContainsString('placeholder="Any slug"', $render(SelectFilter::make('slug', placeholder: 'Any slug')->options(['a' => 'A'])));
});

test('emptying a filter whose default is false is a change', function () {
    $filter = BooleanFilter::make('is_admin')->defaultValue(false);

    expect($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '']])))->toBeTrue();
    expect($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '0']])))->toBeFalse();
    expect(BooleanFilter::make('is_admin')->defaultValue(true)->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '1']])))->toBeFalse();
});

test('a single select ignores several values', function () {
    $query = Post::query();

    SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]));

    expect($query->getBindings())->toBe([]);
});

enum SelectFilterStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

enum SelectFilterLabelledStatus: string
{
    case Draft = 'd';

    public function label(): string
    {
        return 'Rascunho';
    }
}

enum SelectFilterPriority
{
    case Low;
    case High;
}

test('searchable renders a combobox instead of a select', function () {
    $filter = SelectFilter::make('status', 'Status')->options(['a' => 'A', 'b' => 'B'])->searchableOptions()->multiple();

    expect($filter->hasSearchableOptions())->toBeTrue()
        ->and(SelectFilter::make('status')->hasSearchableOptions())->toBeFalse()
        ->and($filter->searchableOptions(false)->hasSearchableOptions())->toBeFalse();

    $html = $filter->searchableOptions()->render(DataTableState::fromArray([]), 'posts')->render();

    $this->assertStringContainsString('<tk:combobox wire:model.live="dataTableStates.posts.filters.status"', $html);
    $this->assertStringContainsString('multiple="multiple"', $html);
    $this->assertStringContainsString('placeholder="All"', $html);
    $this->assertStringNotContainsString('<tk:select', $html);
});
