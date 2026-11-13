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
use PHPUnit\Framework\Attributes\DataProvider;

class InteractsWithSearchTest extends TestCase
{
    protected function tearDown(): void
    {
        PostWithFakeScout::$keys = [];
        PostWithFakeScout::$lastSearchTerm = null;

        parent::tearDown();
    }

    public function test_has_search_is_false_when_nothing_is_configured(): void
    {
        $builder = DataTableBuilder::make(key: 'search-none')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $this->assertFalse($builder->hasSearch());
    }

    public function test_has_search_is_true_when_search_using_is_configured(): void
    {
        $builder = DataTableBuilder::make(key: 'search-using')
            ->for(Post::class)
            ->searchUsing(['title']);

        $this->assertTrue($builder->hasSearch());
    }

    public function test_has_search_is_true_when_a_column_is_searchable(): void
    {
        $builder = DataTableBuilder::make(key: 'search-column')
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());

        $this->assertTrue($builder->hasSearch());
    }

    public function test_has_search_is_true_when_scout_search_is_configured(): void
    {
        $builder = DataTableBuilder::make(key: 'search-scout')
            ->for(Post::class)
            ->searchUsingScout();

        $this->assertTrue($builder->hasSearch());
    }

    public function test_an_empty_search_string_is_a_no_op(): void
    {
        $builder = DataTableBuilder::make(key: 'search-empty')
            ->for(Post::class)
            ->searchUsing(['title']);

        $query = $builder->apply(DataTableState::fromArray(['search' => '']));

        $this->assertStringNotContainsString('where', strtolower($query->toSql()));
    }

    public function test_int_keyed_search_using_columns_default_to_like_any(): void
    {
        $builder = DataTableBuilder::make(key: 'search-int-keyed')
            ->for(Post::class)
            ->searchUsing(['title']);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('%hello%', $query->getBindings());
    }

    public function test_string_keyed_search_using_columns_respect_the_given_like_mode(): void
    {
        $builder = DataTableBuilder::make(key: 'search-starts-with')
            ->for(Post::class)
            ->searchUsing(['title' => LikeMode::StartsWith->value]);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('hello%', $query->getBindings());
    }

    public function test_a_string_keyed_column_mapped_to_a_like_mode_instance_is_respected(): void
    {
        $builder = DataTableBuilder::make(key: 'search-ends-with')
            ->for(Post::class)
            ->searchUsing(['title' => LikeMode::EndsWith]);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('%hello', $query->getBindings());
    }

    public function test_a_null_mode_performs_an_exact_match(): void
    {
        $builder = DataTableBuilder::make(key: 'search-null-mode')
            ->for(Post::class)
            ->searchUsing(['title' => null]);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringNotContainsString('like', strtolower($query->toSql()));
        $this->assertContains('hello', $query->getBindings());
    }

    public function test_searchable_columns_are_used_when_search_using_is_not_configured(): void
    {
        $builder = DataTableBuilder::make(key: 'search-searchable-column')
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('%hello%', $query->getBindings());
    }

    public function test_search_using_takes_priority_over_searchable_columns(): void
    {
        $builder = DataTableBuilder::make(key: 'search-priority')
            ->for(Post::class)
            ->column(TextColumn::make('slug')->searchable())
            ->searchUsing(['title']);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('"title"', $query->toSql());
        $this->assertStringNotContainsString('"slug"', $query->toSql());
    }

    #[DataProvider('fullTextModes')]
    public function test_a_full_text_mode_searches_with_match_against_in_that_mode_on_mysql(string|FullTextMode $mode, string $expected): void
    {
        $this->withQueryGrammar(MySqlGrammar::class, function () use ($mode, $expected): void {
            $query = DataTableBuilder::make(key: 'search-fulltext')
                ->for(Post::class)
                ->searchUsing(['title' => $mode])
                ->apply(DataTableState::fromArray(['search' => 'hello']));

            $this->assertStringContainsString($expected, $query->toSql());
            $this->assertSame(['hello'], $query->getBindings());
        });
    }

    public static function fullTextModes(): array
    {
        return [
            'natural' => ['natural', 'where ((match (`title`) against (? in natural language mode)))'],
            'boolean' => ['boolean', 'where ((match (`title`) against (? in boolean mode)))'],
            'natural with expansion' => ['naturalWithExpansion', 'where ((match (`title`) against (? in natural language mode with query expansion)))'],
            'a FullTextMode instance' => [FullTextMode::Boolean, 'where ((match (`title`) against (? in boolean mode)))'],
        ];
    }

    public function test_scout_search_throws_when_the_model_does_not_support_scout(): void
    {
        $builder = DataTableBuilder::make(key: 'search-scout-missing')
            ->for(Post::class)
            ->searchUsingScout();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            '[%s] must use the [Laravel\Scout\Searchable] trait to use Scout search.',
            Post::class,
        ));

        $builder->apply(DataTableState::fromArray(['search' => 'hello']));
    }

    public function test_scout_search_filters_by_the_keys_returned_from_the_scout_builder(): void
    {
        $matching = PostWithFakeScout::create(['title' => 'Matches']);
        PostWithFakeScout::create(['title' => 'Does not match']);

        PostWithFakeScout::$keys = [$matching->id];

        $builder = DataTableBuilder::make(key: 'search-scout-success')
            ->for(PostWithFakeScout::class)
            ->searchUsingScout();

        $rows = $builder->apply(DataTableState::fromArray(['search' => 'scout-term']))->get();

        $this->assertSame('scout-term', PostWithFakeScout::$lastSearchTerm);
        $this->assertCount(1, $rows);
        $this->assertSame($matching->id, $rows->first()->id);
    }

    public function test_scout_search_invokes_the_configured_callback_with_the_scout_builder(): void
    {
        PostWithFakeScout::$keys = [];

        $received = null;

        $builder = DataTableBuilder::make(key: 'search-scout-callback')
            ->for(PostWithFakeScout::class)
            ->searchUsingScout(function ($scoutBuilder) use (&$received): void {
                $received = $scoutBuilder;
                $scoutBuilder->markCallbackReceived();
            });

        $builder->apply(DataTableState::fromArray(['search' => 'hello']))->get();

        $this->assertNotNull($received);
        $this->assertTrue($received->callbackReceived);
    }

    public function test_scout_search_asks_for_up_to_the_configured_number_of_hits(): void
    {
        $received = $this->runScoutSearch();

        $this->assertSame(1000, $received->limit);
    }

    public function test_scout_search_asks_for_the_number_of_hits_set_in_config(): void
    {
        config(['datatable.scout_limit' => 250]);

        $received = $this->runScoutSearch();

        $this->assertSame(250, $received->limit);
    }

    public function test_scout_search_keeps_a_limit_set_by_the_callback(): void
    {
        $received = $this->runScoutSearch(fn ($scoutBuilder) => $scoutBuilder->take(50));

        $this->assertSame(50, $received->limit);
    }

    public function test_scout_search_sets_no_limit_when_it_is_turned_off(): void
    {
        config(['datatable.scout_limit' => null]);

        $received = $this->runScoutSearch();

        $this->assertNull($received->limit);
    }

    protected function runScoutSearch(?\Closure $callback = null): FakeScoutBuilder
    {
        PostWithFakeScout::$keys = [];
        $received = null;

        DataTableBuilder::make(key: 'search-scout-limit')
            ->for(PostWithFakeScout::class)
            ->searchUsingScout(function ($scoutBuilder) use (&$received, $callback): void {
                $received = $scoutBuilder;
                $callback && $callback($scoutBuilder);
            })
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        return $received;
    }

    public function test_search_runs_without_regard_to_case_on_postgres(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $builder = DataTableBuilder::make(key: 'search-postgres')
                ->for(Post::class)
                ->column(TextColumn::make('title')->searchable());

            $sql = $builder->apply(DataTableState::fromArray(['search' => 'Ada']))->toSql();

            $this->assertStringContainsString('"title"::text ilike ?', $sql);
        });
    }

    public function test_a_literal_percent_or_underscore_in_the_search_is_matched_as_itself(): void
    {
        foreach (['100%', '1000', 'a_b', 'axb'] as $title) {
            Post::create(['title' => $title]);
        }

        $builder = DataTableBuilder::make(key: 'search-escape')
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());

        // Without an explicit ESCAPE, SQLite looked for the backslash itself and found neither.
        $this->assertSame(['100%'], $builder->apply(DataTableState::fromArray(['search' => '100%']))->pluck('title')->all());
        $this->assertSame(['a_b'], $builder->apply(DataTableState::fromArray(['search' => 'a_b']))->pluck('title')->all());
    }

    public function test_search_using_refuses_a_string_that_names_no_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The search mode [contains] for [title] is not a valid LikeMode or FullTextMode value.');

        DataTableBuilder::make(key: 'search-bad-mode')->searchUsing(['title' => 'contains']);
    }

    public function test_search_using_keeps_null_as_an_exact_match(): void
    {
        $builder = DataTableBuilder::make(key: 'search-exact')->for(Post::class)->searchUsing(['title' => null, 'slug' => 'startsWith']);

        $this->assertSame(['title' => null, 'slug' => LikeMode::StartsWith], (fn () => $this->resolvedSearchColumns())->call($builder));
    }

    public function test_scout_search_filters_by_the_qualified_key_so_a_join_is_not_ambiguous(): void
    {
        PostWithFakeScout::$keys = [1];

        $builder = DataTableBuilder::make(key: 'search-scout-qualified')
            ->for(PostWithFakeScout::class)
            ->searchUsingScout();

        $this->assertStringContainsString('"posts"."id" in', $builder->apply(DataTableState::fromArray(['search' => 'hello']))->toSql());
    }

    public function test_scout_hits_are_listed_in_the_order_scout_ranked_them_when_nothing_else_sorts(): void
    {
        $first = PostWithFakeScout::create(['title' => 'First']);
        $second = PostWithFakeScout::create(['title' => 'Second']);
        $third = PostWithFakeScout::create(['title' => 'Third']);

        PostWithFakeScout::$keys = [$third->id, $first->id, $second->id];

        $builder = DataTableBuilder::make(key: 'search-scout-relevance')
            ->for(PostWithFakeScout::class)
            ->column(TextColumn::make('title')->sortable())
            ->searchUsingScout();

        $this->assertSame(['Third', 'First', 'Second'], $builder->apply(DataTableState::fromArray(['search' => 'hello']))->pluck('title')->all());
    }

    public function test_a_sort_the_user_picked_wins_over_scout_relevance(): void
    {
        PostWithFakeScout::$keys = $this->createScoutPosts(['Second', 'First', 'Third']);

        $builder = DataTableBuilder::make(key: 'search-scout-user-sort')
            ->for(PostWithFakeScout::class)
            ->column(TextColumn::make('title')->sortable())
            ->searchUsingScout();

        $this->assertSame(['First', 'Second', 'Third'], $builder->apply(DataTableState::fromArray(['search' => 'hello', 'sorts' => ['title' => 'asc']]))->pluck('title')->all());
    }

    public function test_scout_hits_are_listed_by_key_without_relevance_order(): void
    {
        PostWithFakeScout::$keys = array_reverse($this->createScoutPosts(['First', 'Second', 'Third']));

        $builder = DataTableBuilder::make(key: 'search-scout-no-relevance')
            ->for(PostWithFakeScout::class)
            ->searchUsingScout(orderByRelevance: false);

        $this->assertSame(['First', 'Second', 'Third'], $builder->apply(DataTableState::fromArray(['search' => 'hello']))->pluck('title')->all());
    }

    /**
     * @return array<int, int> The keys of the posts, in the order of $titles.
     */
    protected function createScoutPosts(array $titles): array
    {
        return array_map(fn (string $title): int => PostWithFakeScout::create(['title' => $title])->id, $titles);
    }

    public function test_scout_relevance_replaces_the_order_the_query_came_with(): void
    {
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
        $this->assertSame(['b', 'c', 'a'], $query->pluck('title')->all());
    }

    public function test_without_relevance_order_the_query_keeps_its_own_order(): void
    {
        PostWithFakeScout::$keys = $this->createScoutPosts(['b', 'c', 'a']);

        $byQuery = DataTableBuilder::make(key: 'search-scout-keep-order')
            ->for(PostWithFakeScout::query()->orderByDesc('title'))
            ->searchUsingScout(orderByRelevance: false)
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertSame(['c', 'b', 'a'], $byQuery->pluck('title')->all());
    }

    public function test_scout_with_no_hits_lists_nothing_and_adds_no_relevance_order(): void
    {
        PostWithFakeScout::create(['title' => 'First']);
        PostWithFakeScout::$keys = [];

        $query = DataTableBuilder::make(key: 'search-scout-empty')->for(PostWithFakeScout::class)->searchUsingScout()
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertSame([], $query->get()->all());
        $this->assertStringNotContainsString('case', strtolower($query->toSql()));
    }

    public function test_the_order_of_selected_records_does_not_depend_on_an_earlier_scout_search(): void
    {
        PostWithFakeScout::$keys = [3, 1, 2];

        $builder = DataTableBuilder::make(key: 'search-scout-selected')
            ->for(PostWithFakeScout::class)
            ->column(TextColumn::make('title'))
            ->searchUsingScout();
        $state = DataTableState::fromArray(['search' => 'hello']);

        $before = $builder->selectedRecordsQuery([1, 2], $state)->toSql();
        $builder->apply($state);

        $this->assertSame($before, $builder->selectedRecordsQuery([1, 2], $state)->toSql());
        $this->assertStringNotContainsString('case', strtolower($before));
    }

    public function test_search_using_takes_booleans_like_searchable_does(): void
    {
        $builder = DataTableBuilder::make(key: 'search-using-booleans')
            ->for(Post::class)
            ->searchUsing(['title' => true, 'slug' => false]);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'abc']));

        $this->assertContains('%abc%', $query->getBindings());
        $this->assertContains('abc', $query->getBindings());
    }

    public function test_search_using_refuses_a_mode_that_is_neither_null_a_boolean_a_name_nor_a_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The search mode for [title] must be null, a boolean, a mode name or a LikeMode/FullTextMode, int given.');

        DataTableBuilder::make(key: 'search-using-int')->searchUsing(['title' => 1]);
    }

    public function test_the_relevance_order_writes_integer_keys_and_positions_as_numbers(): void
    {
        PostWithFakeScout::$keys = [3, 1];

        $query = DataTableBuilder::make(key: 'search-scout-sql')->for(PostWithFakeScout::class)->searchUsingScout()
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('case "posts"."id" when 3 then 0 when 1 then 1 else 2 end', $query->toSql());
        $this->assertSame([3, 1], $query->getBindings());
    }

    public function test_string_keys_stay_parameters_in_the_relevance_order(): void
    {
        PostWithFakeScout::$keys = ['b', 'a'];

        $query = DataTableBuilder::make(key: 'search-scout-sql-strings')->for(PostWithFakeScout::class)->searchUsingScout()
            ->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('when ? then 0 when ? then 1 else 2 end', $query->toSql());
        $this->assertSame(['b', 'a', 'b', 'a'], $query->getBindings());
    }
}
