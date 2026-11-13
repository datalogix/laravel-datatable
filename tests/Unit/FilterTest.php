<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

/**
 * Covers Filter::apply()/render()/value() via the concrete InputFilter subclass
 * (Filter itself is abstract).
 */
class FilterTest extends TestCase
{
    public function test_a_qualified_column_matches_with_like(): void
    {
        Post::create(['title' => 'Ada Lovelace']);
        Post::create(['title' => 'Grace Hopper']);

        $query = Post::query();
        InputFilter::make('title')->column('posts.title')->apply($query, DataTableState::fromArray(['filters' => ['title' => 'ada']]));

        $this->assertSame(['Ada Lovelace'], $query->pluck('title')->all());
    }

    public function test_apply_is_a_no_op_when_the_value_is_null(): void
    {
        $filter = InputFilter::make('title');
        $state = DataTableState::fromArray(['filters' => ['title' => null]]);

        $query = Post::query();
        $sqlBefore = $query->toSql();
        $filter->apply($query, $state);

        $this->assertSame($sqlBefore, $query->toSql());
        $this->assertSame([], $query->getBindings());
    }

    public function test_apply_is_a_no_op_when_the_value_is_an_empty_string(): void
    {
        $filter = InputFilter::make('title');
        $state = DataTableState::fromArray(['filters' => ['title' => '']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_is_a_no_op_when_the_value_is_an_empty_array(): void
    {
        $filter = InputFilter::make('title');
        $state = DataTableState::fromArray(['filters' => ['title' => []]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_invokes_a_custom_query_callback_instead_of_the_default_logic(): void
    {
        $seen = null;
        $filter = InputFilter::make('title')->query(function ($query, $value, $filterArg) use (&$seen) {
            $seen = [$query, $value, $filterArg];
        });
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertNotNull($seen);
        $this->assertSame($query, $seen[0]);
        $this->assertSame('foo', $seen[1]);
        $this->assertSame($filter, $seen[2]);
        // The default logic must not have run alongside the callback.
        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_ignores_an_array_sent_to_a_single_value_filter(): void
    {
        $filter = InputFilter::make('slug');
        $state = DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_hands_an_array_as_is_to_a_query_callback(): void
    {
        $received = null;
        $filter = InputFilter::make('created_at')->query(function ($query, $value) use (&$received) {
            $received = $value;
        });

        $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '2026-12-31']]]));

        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-12-31'], $received);
    }

    public function test_apply_filters_out_non_scalar_items_from_an_array_value_before_where_in(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();
        $state = DataTableState::fromArray(['filters' => ['slug' => ['a', ['nested' => true], 'b', new stdClass]]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertStringContainsString('"slug" in (?, ?)', strtolower($query->toSql()));
        $this->assertSame(['a', 'b'], $query->getBindings());
    }

    public function test_apply_adds_no_where_in_when_every_array_item_is_non_scalar(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();
        $state = new DataTableState(filters: ['slug' => [['nested' => true], new stdClass]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_is_a_no_op_for_a_non_scalar_non_array_value(): void
    {
        $filter = InputFilter::make('title');
        $state = new DataTableState(filters: ['title' => new stdClass]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getQuery()->wheres);
    }

    public function test_apply_uses_where_full_text_when_full_text_mode_is_configured(): void
    {
        $filter = InputFilter::make('title')->fullText(FullTextMode::Boolean);
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $wheres = $query->getQuery()->wheres;
        $this->assertCount(1, $wheres);
        $this->assertSame('Fulltext', $wheres[0]['type']);
        $this->assertSame(['title'], $wheres[0]['columns']);
        $this->assertSame('foo', $wheres[0]['value']);
        $this->assertSame(['mode' => 'boolean'], $wheres[0]['options']);
    }

    #[DataProvider('likePatterns')]
    public function test_like_places_the_wildcards_of_its_mode_with_an_escape_clause_on_sqlite(LikeMode $mode, string $pattern): void
    {
        $query = Post::query();

        InputFilter::make('title')->like($mode)->apply($query, DataTableState::fromArray(['filters' => ['title' => 'foo']]));

        $this->assertStringContainsString('like ? escape ?', strtolower($query->toSql()));
        $this->assertSame([$pattern, '\\'], $query->getBindings());
    }

    public static function likePatterns(): array
    {
        return [
            'starts with' => [LikeMode::StartsWith, 'foo%'],
            'ends with' => [LikeMode::EndsWith, '%foo'],
            'any' => [LikeMode::Any, '%foo%'],
        ];
    }

    public function test_apply_trims_the_spaces_around_a_typed_value(): void
    {
        $query = Post::query();

        InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => '  foo  ']]));

        $this->assertSame(['%foo%', '\\'], $query->getBindings());
    }

    public function test_apply_is_a_no_op_when_the_value_is_only_spaces(): void
    {
        $query = Post::query();

        InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => '   ']]));

        $this->assertSame([], $query->getQuery()->wheres);
    }

    #[DataProvider('maxSearchLengths')]
    public function test_apply_cuts_a_typed_value_to_the_max_search_length(?int $maxLength, string $pattern): void
    {
        config(['datatable.max_search_length' => $maxLength]);
        $query = Post::query();

        InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => 'abcdef']]));

        $this->assertSame([$pattern, '\\'], $query->getBindings());
    }

    public static function maxSearchLengths(): array
    {
        return [
            'shorter than the value' => [3, '%abc%'],
            'zero still keeps one character' => [0, '%a%'],
            'null does not cut' => [null, '%abcdef%'],
        ];
    }

    public function test_an_input_filter_matches_what_contains_the_value_by_default_like_a_filterable_column(): void
    {
        $query = Post::query();

        InputFilter::make('title')->apply($query, DataTableState::fromArray(['filters' => ['title' => 'foo']]));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('%foo%', $query->getBindings());
    }

    #[DataProvider('modeClearers')]
    public function test_apply_uses_a_plain_where_when_neither_like_nor_full_text_are_configured(string $clearer): void
    {
        $filter = InputFilter::make('title')->{$clearer}(null);
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $wheres = $query->getQuery()->wheres;
        $this->assertCount(1, $wheres);
        $this->assertSame('Basic', $wheres[0]['type']);
        $this->assertSame('=', $wheres[0]['operator']);
        $this->assertSame(['foo'], $query->getBindings());
    }

    public static function modeClearers(): array
    {
        return [
            'like(null)' => ['like'],
            'fullText(null), which also clears the default like' => ['fullText'],
        ];
    }

    public function test_calling_full_text_after_like_clears_the_like_mode_and_full_text_wins(): void
    {
        $filter = InputFilter::make('title')->like(LikeMode::Any)->fullText(FullTextMode::Natural);
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $wheres = $query->getQuery()->wheres;
        $this->assertCount(1, $wheres);
        $this->assertSame('Fulltext', $wheres[0]['type']);
    }

    public function test_calling_like_after_full_text_clears_the_full_text_mode_and_like_wins(): void
    {
        $filter = InputFilter::make('title')->fullText(FullTextMode::Natural)->like(LikeMode::Any);
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $wheres = $query->getQuery()->wheres;
        $this->assertCount(1, $wheres);
        $this->assertSame('raw', $wheres[0]['type']);
        $this->assertStringContainsString('like ? escape ?', $wheres[0]['sql']);
    }

    public function test_like_runs_without_regard_to_case_on_postgres(): void
    {
        $this->withQueryGrammar(PostgresGrammar::class, function () {
            $query = Post::query();

            InputFilter::make('title')->like(LikeMode::StartsWith)->apply($query, DataTableState::fromArray(['filters' => ['title' => 'Ada']]));

            $this->assertStringContainsString('"title"::text ilike ?', $query->toSql());
            $this->assertSame(['Ada%'], $query->getBindings());
            $this->assertSame('Like', $query->getQuery()->wheres[0]['type']);
        });
    }

    public function test_render_exposes_the_expected_view_data_without_a_builder_name(): void
    {
        $filter = InputFilter::make('title', label: 'Title Label', placeholder: 'Search title...');
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $view = $filter->render($state, null);
        $data = $view->getData();

        $this->assertSame($filter, $data['filter']);
        $this->assertSame('dataTableStates.filters.title', $data['model']);
        $this->assertSame('foo', $data['value']);
        $this->assertSame('Title Label', $data['label']);
        $this->assertSame('Search title...', $data['placeholder']);
        $this->assertInstanceOf(ComponentAttributeBag::class, $data['attributes']);
    }

    public function test_render_namespaces_the_model_binding_under_the_builder_name_when_given(): void
    {
        $filter = InputFilter::make('title');
        $state = DataTableState::fromArray([]);

        $view = $filter->render($state, 'posts');

        $this->assertSame('dataTableStates.posts.filters.title', $view->getData()['model']);
    }

    public function test_model_points_at_the_filter_inside_the_named_tables_state(): void
    {
        $this->assertSame('dataTableStates.posts.filters.title', InputFilter::make('title')->model('posts'));
    }

    public function test_model_falls_back_to_the_flat_state_without_a_builder_name(): void
    {
        $filter = InputFilter::make('title');

        $this->assertSame('dataTableStates.filters.title', $filter->model(null));
        $this->assertSame('dataTableStates.filters.title', $filter->model(''));
    }

    public function test_render_lists_the_filters_bag_as_a_loading_target_next_to_the_model(): void
    {
        $filter = InputFilter::make('title');
        $state = DataTableState::fromArray([]);

        $this->assertSame(
            'dataTableStates.filters.title,dataTableStates.filters',
            $filter->render($state, null)->getData()['loadingTarget'],
        );
        $this->assertSame(
            'dataTableStates.posts.filters.title,dataTableStates.posts.filters',
            $filter->render($state, 'posts')->getData()['loadingTarget'],
        );
    }

    public function test_value_falls_back_to_the_default_value_when_the_state_has_no_matching_filter(): void
    {
        $filter = InputFilter::make('title')->defaultValue('fallback');

        $this->assertSame('fallback', $filter->value(DataTableState::fromArray([])));
    }

    public function test_value_prefers_the_states_filter_value_over_the_default(): void
    {
        $filter = InputFilter::make('title')->defaultValue('fallback');
        $state = DataTableState::fromArray(['filters' => ['title' => 'explicit']]);

        $this->assertSame('explicit', $filter->value($state));
    }

    public function test_like_refuses_a_string_that_names_no_like_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The like mode [anywhere] is not a valid LikeMode value.');

        InputFilter::make('title')->like('anywhere');
    }

    public function test_full_text_refuses_a_string_that_names_no_full_text_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The full text mode [fuzzy] is not a valid FullTextMode value.');

        InputFilter::make('title')->fullText('fuzzy');
    }

    public function test_like_and_full_text_still_take_their_modes_by_name(): void
    {
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $like = Post::query();
        InputFilter::make('title')->like('startsWith')->apply($like, $state);

        $this->assertSame(['foo%', '\\'], $like->getBindings());

        $fullText = Post::query();
        InputFilter::make('title')->fullText('boolean')->apply($fullText, $state);

        $this->assertSame(['mode' => 'boolean'], $fullText->getQuery()->wheres[0]['options']);
    }

    public function test_label_and_placeholder_set_and_their_getters_read(): void
    {
        $filter = InputFilter::make('title')->label('Heading')->placeholder('Type...');

        $this->assertSame('Heading', $filter->getLabel());
        $this->assertSame('Type...', $filter->getPlaceholder());
    }

    public function test_a_range_query_callback_receives_the_value_as_it_came(): void
    {
        $received = null;
        $filter = NumberRangeFilter::make('id')->query(function ($query, $value) use (&$received) {
            $received = $value;
        });

        $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['id' => ['from' => ' 1 ', 'to' => 'x', 'step' => '2']]]));

        $this->assertSame(['from' => ' 1 ', 'to' => 'x', 'step' => '2'], $received);
    }

    public function test_a_range_bound_is_trimmed_before_it_is_validated(): void
    {
        $query = Post::query();

        DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => ' 2026-01-01 ']]]));

        $this->assertSame(['2026-01-01'], $query->getBindings());
    }

    #[DataProvider('droppedNumberBounds')]
    public function test_a_number_range_drops_a_bound_that_is_no_finite_number(mixed $from): void
    {
        $query = Post::query();

        NumberRangeFilter::make('id')->apply($query, DataTableState::fromArray(['filters' => ['id' => ['from' => $from, 'to' => '4']]]));

        $this->assertSame([4], $query->getBindings());
    }

    public static function droppedNumberBounds(): array
    {
        return [
            'an array' => [['2']],
            'an infinite number' => ['1e999'],
        ];
    }

    public function test_a_number_range_binds_its_bounds_as_numbers(): void
    {
        $query = Post::query();

        NumberRangeFilter::make('id')->apply($query, DataTableState::fromArray(['filters' => ['id' => ['from' => '2', 'to' => '4.5']]]));

        $this->assertSame([2, 4.5], $query->getBindings());
    }

    public function test_a_date_range_matches_the_stored_day_without_a_display_timezone(): void
    {
        $query = Post::query();

        DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

        $this->assertSame('Date', $query->getQuery()->wheres[0]['type']);
    }

    #[DataProvider('dateCasts')]
    public function test_a_date_range_matches_a_date_cast_as_stored_whatever_the_timezone(string $cast): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);
        $model = new class extends Model
        {
            protected $table = 'posts';
        };
        $model->mergeCasts(['created_at' => $cast]);
        $query = $model->newQuery();

        DateRangeFilter::make('created_at')->apply($query, DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

        $this->assertSame('Date', $query->getQuery()->wheres[0]['type']);
    }

    public static function dateCasts(): array
    {
        return [
            'a date cast with a format' => ['date:Y-m-d'],
            'an immutable date' => ['immutable_date'],
            'a date cast in another case' => ['Date'],
        ];
    }
}
