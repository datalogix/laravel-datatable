<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Tests\Fixtures\FakeScoutBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithFakeScout;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use InvalidArgumentException;

uses(TestCase::class);

afterEach(function () {
    PostWithFakeScout::$keys = [];
    PostWithFakeScout::$lastSearchTerm = null;

});

test('has search is false when nothing is configured', function () {
    $builder = DataTableBuilder::make(key: 'search-none')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    expect($builder->hasSearch())->toBeFalse();
});

test('has search is true when search using is configured', function () {
    $builder = DataTableBuilder::make(key: 'search-using')
        ->for(Post::class)
        ->searchUsing(['title']);

    expect($builder->hasSearch())->toBeTrue();
});

test('has search is true when a column is searchable', function () {
    $builder = DataTableBuilder::make(key: 'search-column')
        ->for(Post::class)
        ->column(TextColumn::make('title')->searchable());

    expect($builder->hasSearch())->toBeTrue();
});

test('has search is true when scout search is configured', function () {
    $builder = DataTableBuilder::make(key: 'search-scout')
        ->for(Post::class)
        ->searchUsingScout();

    expect($builder->hasSearch())->toBeTrue();
});

test('an empty search string is a no op', function () {
    $builder = DataTableBuilder::make(key: 'search-empty')
        ->for(Post::class)
        ->searchUsing(['title']);

    $query = $builder->apply(DataTableState::fromArray(['search' => '']));

    $this->assertStringNotContainsString('where', strtolower($query->toSql()));
});

test('int keyed search using columns default to like any', function () {
    $builder = DataTableBuilder::make(key: 'search-int-keyed')
        ->for(Post::class)
        ->searchUsing(['title']);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toContain('%hello%');
});

test('string keyed search using columns respect the given like mode', function () {
    $builder = DataTableBuilder::make(key: 'search-starts-with')
        ->for(Post::class)
        ->searchUsing(['title' => LikeMode::StartsWith->value]);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toContain('hello%');
});

test('a string keyed column mapped to a like mode instance is respected', function () {
    $builder = DataTableBuilder::make(key: 'search-ends-with')
        ->for(Post::class)
        ->searchUsing(['title' => LikeMode::EndsWith]);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toContain('%hello');
});

test('a null mode performs an exact match', function () {
    $builder = DataTableBuilder::make(key: 'search-null-mode')
        ->for(Post::class)
        ->searchUsing(['title' => null]);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringNotContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toContain('hello');
});

test('searchable columns are used when search using is not configured', function () {
    $builder = DataTableBuilder::make(key: 'search-searchable-column')
        ->for(Post::class)
        ->column(TextColumn::make('title')->searchable());

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toContain('%hello%');
});

test('search using takes priority over searchable columns', function () {
    $builder = DataTableBuilder::make(key: 'search-priority')
        ->for(Post::class)
        ->column(TextColumn::make('slug')->searchable())
        ->searchUsing(['title']);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('"title"', $query->toSql());
    $this->assertStringNotContainsString('"slug"', $query->toSql());
});

test('a full text mode searches with match against in that mode on mysql', function (string|FullTextMode $mode, string $expected) {
    $this->withQueryGrammar(MySqlGrammar::class, function () use ($mode, $expected): void {
        $query = DataTableBuilder::make(key: 'search-fulltext')
            ->for(Post::class)
            ->searchUsing(['title' => $mode])
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString($expected, $query->toSql());
        expect($query->getBindings())->toBe(['hello']);
    });
})->with('fullTextModes');

dataset('fullTextModes', fn () => [
    'natural' => ['natural', 'where ((match (`title`) against (? in natural language mode)))'],
    'boolean' => ['boolean', 'where ((match (`title`) against (? in boolean mode)))'],
    'natural with expansion' => ['naturalWithExpansion', 'where ((match (`title`) against (? in natural language mode with query expansion)))'],
    'a FullTextMode instance' => [FullTextMode::Boolean, 'where ((match (`title`) against (? in boolean mode)))'],
]);

test('scout search throws when the model does not support scout', function () {
    $builder = DataTableBuilder::make(key: 'search-scout-missing')
        ->for(Post::class)
        ->searchUsingScout();

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf(
        '[%s] must use the [Laravel\Scout\Searchable] trait to use Scout search.',
        Post::class,
    ));

    $builder->apply(DataTableState::fromArray(['search' => 'hello']));
});

test('scout search filters by the keys returned from the scout builder', function () {
    $matching = PostWithFakeScout::create(['title' => 'Matches']);
    PostWithFakeScout::create(['title' => 'Does not match']);

    PostWithFakeScout::$keys = [$matching->id];

    $builder = DataTableBuilder::make(key: 'search-scout-success')
        ->for(PostWithFakeScout::class)
        ->searchUsingScout();

    $rows = $builder->apply(DataTableState::fromArray(['search' => 'scout-term']))->get();

    expect(PostWithFakeScout::$lastSearchTerm)->toBe('scout-term');
    expect($rows)->toHaveCount(1);
    expect($rows->first()->id)->toBe($matching->id);
});

test('scout is asked once per search however many times the table applies it', function () {
    $matching = PostWithFakeScout::create(['title' => 'Matches']);
    PostWithFakeScout::$keys = [$matching->id];
    $searches = 0;

    $builder = DataTableBuilder::make(key: 'search-scout-once')
        ->for(PostWithFakeScout::class)
        ->searchUsingScout(function () use (&$searches) {
            $searches++;
        });

    $builder->apply(DataTableState::fromArray(['search' => 'term']))->get();
    $builder->apply(DataTableState::fromArray(['search' => 'term']))->count();
    $builder->apply(DataTableState::fromArray(['search' => 'other']))->get();

    expect($searches)->toBe(2);

    // Set up again, it asks again.
    $builder->searchUsingScout(function () use (&$searches) {
        $searches++;
    });
    $builder->apply(DataTableState::fromArray(['search' => 'term']))->get();

    expect($searches)->toBe(3);
});

test('scout search asks for up to the configured number of hits', function () {
    $received = runScoutSearch();

    expect($received->limit)->toBe(1000);
});

test('scout search asks for the number of hits set in config', function () {
    config(['datatable.scout_limit' => 250]);

    $received = runScoutSearch();

    expect($received->limit)->toBe(250);
});

test('scout search keeps a limit set by the callback', function () {
    $received = runScoutSearch(fn ($scoutBuilder) => $scoutBuilder->take(50));

    expect($received->limit)->toBe(50);
});

test('scout search sets no limit when it is turned off', function () {
    config(['datatable.scout_limit' => null]);

    $received = runScoutSearch();

    expect($received->limit)->toBeNull();
});

function runScoutSearch(?\Closure $callback = null): FakeScoutBuilder
{
    PostWithFakeScout::$keys = [];
    $received = null;

    DataTableBuilder::make(key: 'search-scout-limit')
        ->for(PostWithFakeScout::class)
        ->searchUsingScout(function ($scoutBuilder) use (&$received, $callback): void {
            $received = $scoutBuilder;
            if ($callback instanceof \Closure) {
                $callback($scoutBuilder);
            }
        })
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    return $received;
}

test('search runs without regard to case on postgres', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        $builder = DataTableBuilder::make(key: 'search-postgres')
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());

        $sql = $builder->apply(DataTableState::fromArray(['search' => 'Ada']))->toSql();

        $this->assertStringContainsString('"title"::text ilike ?', $sql);
    });
});

test('a literal percent or underscore in the search is matched as itself', function () {
    foreach (['100%', '1000', 'a_b', 'axb'] as $title) {
        Post::create(['title' => $title]);
    }

    $builder = DataTableBuilder::make(key: 'search-escape')
        ->for(Post::class)
        ->column(TextColumn::make('title')->searchable());

    // Without an explicit ESCAPE, SQLite looked for the backslash itself and found neither.
    expect($builder->apply(DataTableState::fromArray(['search' => '100%']))->pluck('title')->all())->toBe(['100%']);
    expect($builder->apply(DataTableState::fromArray(['search' => 'a_b']))->pluck('title')->all())->toBe(['a_b']);
});

test('search using refuses a string that names no mode', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The search mode [contains] for [title] is not a valid LikeMode or FullTextMode value.');

    DataTableBuilder::make(key: 'search-bad-mode')->searchUsing(['title' => 'contains']);
});

test('search using keeps null as an exact match', function () {
    $builder = DataTableBuilder::make(key: 'search-exact')->for(Post::class)->searchUsing(['title' => null, 'slug' => 'startsWith']);

    expect((fn () => $this->resolvedSearchColumns())->call($builder))->toBe(['title' => null, 'slug' => LikeMode::StartsWith]);
});

test('scout search filters by the qualified key so a join is not ambiguous', function () {
    PostWithFakeScout::$keys = [1];

    $builder = DataTableBuilder::make(key: 'search-scout-qualified')
        ->for(PostWithFakeScout::class)
        ->searchUsingScout();

    $this->assertStringContainsString('"posts"."id" in', $builder->apply(DataTableState::fromArray(['search' => 'hello']))->toSql());
});

test('a sort the user picked wins over scout relevance', function () {
    PostWithFakeScout::$keys = createScoutPosts(['Second', 'First', 'Third']);

    $builder = DataTableBuilder::make(key: 'search-scout-user-sort')
        ->for(PostWithFakeScout::class)
        ->column(TextColumn::make('title')->sortable())
        ->searchUsingScout();

    expect($builder->apply(DataTableState::fromArray(['search' => 'hello', 'sorts' => ['title' => 'asc']]))->pluck('title')->all())->toBe(['First', 'Second', 'Third']);
});

test('scout hits are listed by key without relevance order', function () {
    PostWithFakeScout::$keys = array_reverse(createScoutPosts(['First', 'Second', 'Third']));

    $builder = DataTableBuilder::make(key: 'search-scout-no-relevance')
        ->for(PostWithFakeScout::class)
        ->searchUsingScout(orderByRelevance: false);

    expect($builder->apply(DataTableState::fromArray(['search' => 'hello']))->pluck('title')->all())->toBe(['First', 'Second', 'Third']);
});

/**
 * @return array<int, int> The keys of the posts, in the order of $titles.
 */
function createScoutPosts(array $titles): array
{
    return array_map(fn (string $title): int => PostWithFakeScout::create(['title' => $title])->id, $titles);
}

test('scout relevance replaces the order the query came with', function () {
    $first = PostWithFakeScout::create(['title' => 'a']);
    $second = PostWithFakeScout::create(['title' => 'b']);
    $third = PostWithFakeScout::create(['title' => 'c']);

    PostWithFakeScout::$keys = [$second->id, $third->id, $first->id];

    $query = DataTableBuilder::make(key: 'search-scout-reorder')
        ->for(PostWithFakeScout::query()->orderBy('title'))
        ->column(TextColumn::make('title'))
        ->searchUsingScout()
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('order by case "posts"."id" when', $query->toSql());
    $this->assertStringNotContainsString('"title" asc', $query->toSql());
    expect($query->pluck('title')->all())->toBe(['b', 'c', 'a']);
});

test('without relevance order the query keeps its own order', function () {
    PostWithFakeScout::$keys = createScoutPosts(['b', 'c', 'a']);

    $byQuery = DataTableBuilder::make(key: 'search-scout-keep-order')
        ->for(PostWithFakeScout::query()->orderByDesc('title'))
        ->searchUsingScout(orderByRelevance: false)
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    expect($byQuery->pluck('title')->all())->toBe(['c', 'b', 'a']);
});

test('scout with no hits lists nothing and adds no relevance order', function () {
    PostWithFakeScout::create(['title' => 'First']);
    PostWithFakeScout::$keys = [];

    $query = DataTableBuilder::make(key: 'search-scout-empty')->for(PostWithFakeScout::class)->searchUsingScout()
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    expect($query->get()->all())->toBe([]);
    $this->assertStringNotContainsString('case', strtolower($query->toSql()));
});

test('the order of selected records does not depend on an earlier scout search', function () {
    PostWithFakeScout::$keys = [3, 1, 2];

    $builder = DataTableBuilder::make(key: 'search-scout-selected')
        ->for(PostWithFakeScout::class)
        ->column(TextColumn::make('title'))
        ->searchUsingScout();
    $state = DataTableState::fromArray(['search' => 'hello']);

    $before = $builder->selectedRecordsQuery([1, 2], $state)->toSql();
    $builder->apply($state);

    expect($builder->selectedRecordsQuery([1, 2], $state)->toSql())->toBe($before);
    $this->assertStringNotContainsString('case', strtolower($before));
});

test('search using takes booleans like searchable does', function () {
    $builder = DataTableBuilder::make(key: 'search-using-booleans')
        ->for(Post::class)
        ->searchUsing(['title' => true, 'slug' => false]);

    $query = $builder->apply(DataTableState::fromArray(['search' => 'abc']));

    expect($query->getBindings())->toContain('%abc%');
    expect($query->getBindings())->toContain('abc');
});

test('search using refuses a mode that is neither null a boolean a name nor a mode', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The search mode for [title] must be null, a boolean, a mode name or a LikeMode/FullTextMode, int given.');

    DataTableBuilder::make(key: 'search-using-int')->searchUsing(['title' => 1]);
});

test('the relevance order writes integer keys and positions as numbers', function () {
    PostWithFakeScout::$keys = [3, 1];

    $query = DataTableBuilder::make(key: 'search-scout-sql')->for(PostWithFakeScout::class)->searchUsingScout()
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('case "posts"."id" when 3 then 0 when 1 then 1 else 2 end', $query->toSql());
    expect($query->getBindings())->toBe([3, 1]);
});

test('string keys stay parameters in the relevance order', function () {
    PostWithFakeScout::$keys = ['b', 'a'];

    $query = DataTableBuilder::make(key: 'search-scout-sql-strings')->for(PostWithFakeScout::class)->searchUsingScout()
        ->apply(DataTableState::fromArray(['search' => 'hello']));

    $this->assertStringContainsString('when ? then 0 when ? then 1 else 2 end', $query->toSql());
    expect($query->getBindings())->toBe(['b', 'a', 'b', 'a']);
});
