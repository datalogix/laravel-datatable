<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;
use stdClass;

uses(TestCase::class, RendersTallKitStubs::class);

test('a qualified column matches with like', function () {
    Post::create(['title' => 'Ada Lovelace']);
    Post::create(['title' => 'Grace Hopper']);

    $query = Post::query();
    InputFilter::make('title')->column('posts.title')->apply($query, DataTableState::fromArray(['filters' => ['title' => 'ada']]));

    expect($query->pluck('title')->all())->toBe(['Ada Lovelace']);
});

test('apply is a no op when the value is null', function () {
    $filter = InputFilter::make('title');
    $state = DataTableState::fromArray(['filters' => ['title' => null]]);

    $query = Post::query();
    $sqlBefore = $query->toSql();
    $filter->apply($query, $state);

    expect($query->toSql())->toBe($sqlBefore);
    expect($query->getBindings())->toBe([]);
});

test('apply is a no op when the value is an empty string', function () {
    $filter = InputFilter::make('title');
    $state = DataTableState::fromArray(['filters' => ['title' => '']]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply is a no op when the value is an empty array', function () {
    $filter = InputFilter::make('title');
    $state = DataTableState::fromArray(['filters' => ['title' => []]]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply invokes a custom query callback instead of the default logic', function () {
    $seen = null;
    $filter = InputFilter::make('title')->queryUsing(function ($query, $value, $filterArg) use (&$seen) {
        $seen = [$query, $value, $filterArg];
    });
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($seen)->not->toBeNull();
    expect($seen[0])->toBe($query);
    expect($seen[1])->toBe('foo');
    expect($seen[2])->toBe($filter);

    // The default logic must not have run alongside the callback.
    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply ignores an array sent to a single value filter', function () {
    $filter = InputFilter::make('slug');
    $state = DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply hands an array as is to a query callback', function () {
    $received = null;
    $filter = InputFilter::make('created_at')->queryUsing(function ($query, $value) use (&$received) {
        $received = $value;
    });

    $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '2026-12-31']]]));

    expect($received)->toBe(['from' => '2026-01-01', 'to' => '2026-12-31']);
});

test('apply filters out non scalar items from an array value before where in', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();
    $state = DataTableState::fromArray(['filters' => ['slug' => ['a', ['nested' => true], 'b', new stdClass]]]);

    $query = Post::query();
    $filter->apply($query, $state);

    $this->assertStringContainsString('"slug" in (?, ?)', strtolower($query->toSql()));
    expect($query->getBindings())->toBe(['a', 'b']);
});

test('apply adds no where in when every array item is non scalar', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();
    $state = new DataTableState(filters: ['slug' => [['nested' => true], new stdClass]]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply is a no op for a non scalar non array value', function () {
    $filter = InputFilter::make('title');
    $state = new DataTableState(filters: ['title' => new stdClass]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply uses where full text when full text mode is configured', function () {
    $filter = InputFilter::make('title')->fullText(FullTextMode::Boolean);
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $query = Post::query();
    $filter->apply($query, $state);

    $wheres = $query->getQuery()->wheres;
    expect($wheres)->toHaveCount(1);
    expect($wheres[0]['type'])->toBe('Fulltext');
    expect($wheres[0]['columns'])->toBe(['title']);
    expect($wheres[0]['value'])->toBe('foo');
    expect($wheres[0]['options'])->toBe(['mode' => 'boolean']);
});

test('like places the wildcards of its mode with an escape clause on sqlite', function (LikeMode $mode, string $pattern) {
    $query = Post::query();

    InputFilter::make('title')->like($mode)->apply($query, DataTableState::fromArray(['filters' => ['title' => 'foo']]));

    $this->assertStringContainsString('like ? escape ?', strtolower($query->toSql()));
    expect($query->getBindings())->toBe([$pattern, '\\']);
})->with('likePatterns');

dataset('likePatterns', fn () => [
    'starts with' => [LikeMode::StartsWith, 'foo%'],
    'ends with' => [LikeMode::EndsWith, '%foo'],
    'any' => [LikeMode::Any, '%foo%'],
]);

test('apply trims the spaces around a typed value', function () {
    $query = Post::query();

    InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => '  foo  ']]));

    expect($query->getBindings())->toBe(['%foo%', '\\']);
});

test('apply is a no op when the value is only spaces', function () {
    $query = Post::query();

    InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => '   ']]));

    expect($query->getQuery()->wheres)->toBe([]);
});

test('apply cuts a typed value to the max search length', function (?int $maxLength, string $pattern) {
    config(['datatable.max_search_length' => $maxLength]);
    $query = Post::query();

    InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => 'abcdef']]));

    expect($query->getBindings())->toBe([$pattern, '\\']);
})->with('maxSearchLengths');

dataset('maxSearchLengths', fn () => [
    'shorter than the value' => [3, '%abc%'],
    'zero still keeps one character' => [0, '%a%'],
    'null does not cut' => [null, '%abcdef%'],
]);

test('apply uses a plain where when neither like nor full text are configured', function (string $clearer) {
    $filter = InputFilter::make('title')->{$clearer}(null);
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $query = Post::query();
    $filter->apply($query, $state);

    $wheres = $query->getQuery()->wheres;
    expect($wheres)->toHaveCount(1);
    expect($wheres[0]['type'])->toBe('Basic');
    expect($wheres[0]['operator'])->toBe('=');
    expect($query->getBindings())->toBe(['foo']);
})->with('modeClearers');

dataset('modeClearers', fn () => [
    'like(null)' => ['like'],
    'fullText(null), which also clears the default like' => ['fullText'],
]);

test('calling full text after like clears the like mode and full text wins', function () {
    $filter = InputFilter::make('title')->like(LikeMode::Any)->fullText(FullTextMode::Natural);
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $query = Post::query();
    $filter->apply($query, $state);

    $wheres = $query->getQuery()->wheres;
    expect($wheres)->toHaveCount(1);
    expect($wheres[0]['type'])->toBe('Fulltext');
});

test('calling like after full text clears the full text mode and like wins', function () {
    $filter = InputFilter::make('title')->fullText(FullTextMode::Natural)->like(LikeMode::Any);
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $query = Post::query();
    $filter->apply($query, $state);

    $wheres = $query->getQuery()->wheres;
    expect($wheres)->toHaveCount(1);
    expect($wheres[0]['type'])->toBe('raw');
    $this->assertStringContainsString('like ? escape ?', $wheres[0]['sql']);
});

test('like runs without regard to case on postgres', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        $query = Post::query();

        InputFilter::make('title')->like(LikeMode::StartsWith)->apply($query, DataTableState::fromArray(['filters' => ['title' => 'Ada']]));

        $this->assertStringContainsString('"title"::text ilike ?', $query->toSql());
        expect($query->getBindings())->toBe(['Ada%']);
        expect($query->getQuery()->wheres[0]['type'])->toBe('Like');
    });
});

test('render exposes the expected view data without a builder name', function () {
    $filter = InputFilter::make('title', label: 'Title Label', placeholder: 'Search title...');
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $view = $filter->render($state, null);
    $data = $view->getData();

    expect($data['filter'])->toBe($filter);
    expect($data['model'])->toBe('dataTableStates.filters.title');
    expect($data['value'])->toBe('foo');
    expect($data['label'])->toBe('Title Label');
    expect($data['placeholder'])->toBe('Search title...');
    expect($data['attributes'])->toBeInstanceOf(ComponentAttributeBag::class);
});

test('render namespaces the model binding under the builder name when given', function () {
    $filter = InputFilter::make('title');
    $state = DataTableState::fromArray([]);

    $view = $filter->render($state, 'posts');

    expect($view->getData()['model'])->toBe('dataTableStates.posts.filters.title');
});

test('model falls back to the flat state without a builder name', function () {
    $filter = InputFilter::make('title');

    expect($filter->getWireModel(null))->toBe('dataTableStates.filters.title');
    expect($filter->getWireModel(''))->toBe('dataTableStates.filters.title');
});

test('render lists the filters bag as a loading target next to the model', function () {
    $filter = InputFilter::make('title');
    $state = DataTableState::fromArray([]);

    expect($filter->render($state, null)->getData()['loadingTarget'])->toBe('dataTableStates.filters.title,dataTableStates.filters');
    expect($filter->render($state, 'posts')->getData()['loadingTarget'])->toBe('dataTableStates.posts.filters.title,dataTableStates.posts.filters');
});

test('value falls back to the default value when the state has no matching filter', function () {
    $filter = InputFilter::make('title')->defaultValue('fallback');

    expect($filter->value(DataTableState::fromArray([])))->toBe('fallback');
});

test('value prefers the states filter value over the default', function () {
    $filter = InputFilter::make('title')->defaultValue('fallback');
    $state = DataTableState::fromArray(['filters' => ['title' => 'explicit']]);

    expect($filter->value($state))->toBe('explicit');
});

test('like refuses a string that names no like mode', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The like mode [anywhere] is not a valid LikeMode value.');

    InputFilter::make('title')->like('anywhere');
});

test('full text refuses a string that names no full text mode', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The full text mode [fuzzy] is not a valid FullTextMode value.');

    InputFilter::make('title')->fullText('fuzzy');
});

test('like and full text still take their modes by name', function () {
    $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

    $like = Post::query();
    InputFilter::make('title')->like('startsWith')->apply($like, $state);

    expect($like->getBindings())->toBe(['foo%', '\\']);

    $fullText = Post::query();
    InputFilter::make('title')->fullText('boolean')->apply($fullText, $state);

    expect($fullText->getQuery()->wheres[0]['options'])->toBe(['mode' => 'boolean']);
});

test('label and placeholder set and their getters read', function () {
    $filter = InputFilter::make('title')->label('Heading')->placeholder('Type...');

    expect($filter->getLabel())->toBe('Heading');
    expect($filter->getPlaceholder())->toBe('Type...');
});

test('a range query callback receives the value as it came', function () {
    $received = null;
    $filter = NumberRangeFilter::make('id')->queryUsing(function ($query, $value) use (&$received) {
        $received = $value;
    });

    $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['id' => ['from' => ' 1 ', 'to' => 'x', 'step' => '2']]]));

    expect($received)->toBe(['from' => ' 1 ', 'to' => 'x', 'step' => '2']);
});

test('a range bound is trimmed before it is validated', function () {
    $query = Post::query();

    DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => ' 2026-01-01 ']]]));

    expect($query->getBindings())->toBe(['2026-01-01']);
});

test('a number range drops a bound that is no finite number', function (mixed $from) {
    $query = Post::query();

    NumberRangeFilter::make('id')->apply($query, DataTableState::fromArray(['filters' => ['id' => ['from' => $from, 'to' => '4']]]));

    expect($query->getBindings())->toBe([4]);
})->with('droppedNumberBounds');

dataset('droppedNumberBounds', fn () => [
    'an array' => [['2']],
    'an infinite number' => ['1e999'],
]);

test('a number range binds its bounds as numbers', function () {
    $query = Post::query();

    NumberRangeFilter::make('id')->apply($query, DataTableState::fromArray(['filters' => ['id' => ['from' => '2', 'to' => '4.5']]]));

    expect($query->getBindings())->toBe([2, 4.5]);
});

test('a date range matches the stored day without a display timezone', function () {
    $query = Post::query();

    DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

    expect($query->getQuery()->wheres[0]['type'])->toBe('Date');
});

test('a date range matches a date cast as stored whatever the timezone', function (string $cast) {
    config(['datatable.date.timezone' => 'America/Sao_Paulo']);
    $model = new class extends Model
    {
        protected $table = 'posts';
    };
    $model->mergeCasts(['created_at' => $cast]);
    $query = $model->newQuery();

    DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

    expect($query->getQuery()->wheres[0]['type'])->toBe('Date');
})->with('dateCasts');

dataset('dateCasts', fn () => [
    'a date cast with a format' => ['date:Y-m-d'],
    'an immutable date' => ['immutable_date'],
    'a date cast in another case' => ['Date'],
]);

test('a range filter gives each input its own id', function () {
    $html = NumberRangeFilter::make('id')->withAttribute('id', 'price')->render(DataTableState::fromArray([]), 'posts')->render();

    $this->assertStringContainsString('id="price-from"', $html);
    $this->assertStringContainsString('id="price-to"', $html);
    $this->assertStringNotContainsString('id="price"', $html);
});

test('a range filter is tallkits range under its label', function () {
    $html = NumberRangeFilter::make('created_at', 'Created')->render(DataTableState::fromArray([]), 'posts')->render();

    $this->assertStringContainsString('<tk:range wire:model.live.debounce.300ms="dataTableStates.posts.filters.created_at" type="number" loading="loading" label="Created"', $html);
    $this->assertStringContainsString('from:aria-label="Created (From)"', $html);
    $this->assertStringContainsString('to:aria-label="Created (To)"', $html);
    $this->assertStringNotContainsString('placeholder=', $html);
    $this->assertStringNotContainsString(':id=', $html);
    $this->assertStringContainsString('from:id="f-from"', NumberRangeFilter::make('created_at')->withAttribute('id', 'f')->render(DataTableState::fromArray([]), 'posts')->render());

    app()->setLocale('pt_BR');

    $this->assertStringContainsString('from:aria-label="Created (De)"', NumberRangeFilter::make('created_at', 'Created')->render(DataTableState::fromArray([]), 'posts')->render());
});

test('a date range filter subclass keeps the date picker without calling the parent configure', function () {
    $html = UtcDateRangeFilter::make('created_at')->render(DataTableState::fromArray([]), 'posts')->render();

    $this->assertStringContainsString('<tk:date-picker wire:model.live="dataTableStates.posts.filters.created_at"', $html);
});

test('a date range filter picks its range on tallkit date picker', function () {
    $html = DateRangeFilter::make('created_at', 'Created')
        ->render(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '2026-01-31']]]), 'posts')
        ->render();

    $this->assertStringContainsString('range="range"', $html);
    $this->assertStringContainsString('presets="presets"', $html);
    $this->assertStringContainsString('label="Created"', $html);
    $this->assertStringContainsString('value="2026-01-01/2026-01-31"', $html);
});

test('a date range filter reads the range the date picker sends', function () {
    $filter = DateRangeFilter::make('created_at')->date();
    $bindings = function (string $range) use ($filter): array {
        $query = Post::query();
        $filter->apply($query, DataTableState::fromArray(['filters' => ['created_at' => $range]]));

        return $query->getBindings();
    };

    expect($bindings('2026-01-01/2026-01-31'))->toBe(['2026-01-01', '2026-01-31'])
        ->and($bindings('2026-01-01/'))->toBe(['2026-01-01'])
        ->and($bindings('/2026-01-31'))->toBe(['2026-01-31'])
        ->and($bindings(''))->toBe([])
        ->and($bindings('yesterday/today'))->toBe([]);
});

test('the date picker gets the range back as from and to', function () {
    $filter = DateRangeFilter::make('created_at');

    expect($filter->getPickerValue(['from' => '2026-01-01', 'to' => '2026-01-31']))->toBe('2026-01-01/2026-01-31')
        ->and($filter->getPickerValue(['to' => '2026-01-31']))->toBe('/2026-01-31')
        ->and($filter->getPickerValue('2026-01-01/'))->toBe('2026-01-01/')
        ->and($filter->getPickerValue(''))->toBeNull()
        ->and($filter->getPickerValue(null))->toBeNull()
        ->and($filter->getPickerValue([]))->toBeNull();
});

test('an empty range is no change from the default', function () {
    $filter = DateRangeFilter::make('created_at');

    expect($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '', 'to' => '']]])))->toBeFalse();
    expect($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '']]])))->toBeTrue();
});

test('each end of a range filter has its translated label and spins with the filters', function () {
    app()->setLocale('pt_BR');

    $html = html_entity_decode(NumberRangeFilter::make('created_at', 'Columns')
        ->render(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '10']]]), 'posts')
        ->render(), ENT_QUOTES);

    $this->assertStringContainsString('to:loading:wire:target="dataTableStates.posts.filters.created_at.to,dataTableStates.posts.filters.created_at,dataTableStates.posts.filters"', $html);
    $this->assertStringContainsString('from:aria-label="Colunas (De)"', $html);
});

class UtcDateRangeFilter extends DateRangeFilter
{
    protected function configure(): static
    {
        return $this->timezone('UTC');
    }
}

test('a date range filter follows its date column, set before or after filterable', function () {
    $dateOnly = fn (DateColumn $column) => (new \ReflectionProperty(DateRangeFilter::class, 'dateOnly'))->getValue($column->getFilter());

    expect($dateOnly(DateColumn::make('born_on')->date()->filterable()))->toBeTrue()
        ->and($dateOnly(DateColumn::make('created_at')->dateTime()->filterable()))->toBeFalse()
        ->and($dateOnly(DateColumn::make('created_at')->filterable()))->toBeNull()
        ->and($dateOnly(DateColumn::make('created_at')->filterable()->dateTime()))->toBeFalse()
        ->and(DateRangeFilter::make('created_at')->getInputType())->toBe('date');
});
