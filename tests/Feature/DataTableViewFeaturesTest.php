<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

class UtcDateRangeFilter extends DateRangeFilter
{
    protected function configure(): static
    {
        return $this->timezone('UTC');
    }
}

/**
 * Column summaries, the range/boolean/multiple filters, a column's description, truncation and wrapping,
 * the per-page select's single place, and the publishable translations.
 */
class DataTableViewFeaturesTest extends TestCase
{
    use RendersTallKitStubs;

    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'features')->for(Post::class);
    }

    public function test_summaries_aggregate_every_listed_row_in_one_query(): void
    {
        foreach (['a' => false, 'b' => true, 'c' => true, 'd' => false] as $title => $isAdmin) {
            Post::forceCreate(['title' => $title, 'is_admin' => $isAdmin]);
        }

        $builder = $this->builder()
            ->column(NumberColumn::make('id')->summarize('sum', 'avg', 'min', 'max', 'count')->sortable())
            ->column(TextColumn::make('title'))
            ->filter(BooleanFilter::make('is_admin'))
            ->perPage(1);

        $summaries = $builder->summaries(DataTableState::fromArray(['sorts' => ['id' => 'desc']]));

        $this->assertEquals(['sum' => 10, 'avg' => 2.5, 'min' => 1, 'max' => 4, 'count' => 4], $summaries['id']);
        $this->assertEquals(5, $builder->summaries(DataTableState::fromArray(['filters' => ['is_admin' => '1']]))['id']['sum']);
        $this->assertTrue($builder->hasSummaries());
        $this->assertSame([], $this->builder()->column(TextColumn::make('title'))->summaries(DataTableState::fromArray([])));
    }

    public function test_a_summary_shows_under_its_column_formatted_like_it(): void
    {
        Post::create(['title' => 'a']);
        Post::create(['title' => 'b']);

        $html = Livewire::test(SummaryPostsTable::class)->html();

        $this->assertStringContainsString('data-role="row-summary"', $html);
        $this->assertStringContainsString('Sum:', $html);
        $this->assertStringContainsString('3.00', $html);
        $this->assertStringContainsString('Count:', $html);
        $this->assertSame('', NumberColumn::make('id')->formatSummary('sum', null));
        $this->assertSame('2', NumberColumn::make('id')->formatSummary('count', '2'));
    }

    public function test_a_sum_or_an_average_of_a_column_that_isnt_a_number_column_is_a_short_number(): void
    {
        config(['datatable.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

        $this->assertSame('0,67', BooleanColumn::make('is_admin')->formatSummary('avg', 0.6666666666666666));
        $this->assertSame('3,5', RatingColumn::make('stars')->formatSummary('avg', '3.5000'));
        $this->assertSame('1.200', TextColumn::make('qty')->formatSummary('sum', 1200));
        $this->assertSame('0', TextColumn::make('qty')->formatSummary('avg', -0.0001));
        // min and max show a value the column has, as it shows it: "007" stays a code.
        $this->assertSame('007', TextColumn::make('code')->formatSummary('min', '007'));
    }

    public function test_an_unknown_summary_or_a_relation_column_is_refused(): void
    {
        try {
            NumberColumn::make('id')->summarize('median');
            $this->fail('An unknown summary should have been refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('The summary [median] must be one of: sum, avg, min, max, count.', $exception->getMessage());
        }

        PostWithRelations::createSchema();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't summarize [author.name]");

        DataTableBuilder::make(key: 'relation-summary')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('author.name')->summarize('count'))
            ->summaries(DataTableState::fromArray([]));
    }

    public function test_a_boolean_filter_lists_yes_no_or_either(): void
    {
        Post::forceCreate(['title' => 'admin', 'is_admin' => true]);
        Post::forceCreate(['title' => 'user', 'is_admin' => false]);

        $filter = BooleanFilter::make('is_admin');
        $titles = fn (mixed $value) => $this->builder()->column(TextColumn::make('title'))->filter($filter)
            ->apply(DataTableState::fromArray(['filters' => ['is_admin' => $value]]))->pluck('title')->all();

        $this->assertSame(['admin'], $titles('1'));
        $this->assertSame(['user'], $titles('0'));
        $this->assertSame(['admin'], $titles(true));
        $this->assertSame(['admin', 'user'], $titles(''));
        $this->assertSame(['admin', 'user'], $titles(['1']));
        $this->assertSame(['admin', 'user'], $titles('maybe'));
        $this->assertSame(['1' => 'On', '0' => 'Off'], BooleanFilter::make('is_admin')->labels('On', 'Off')->getOptions());
    }

    public function test_a_boolean_filter_refuses_multiple(): void
    {
        $this->assertFalse(BooleanFilter::make('is_admin')->multiple(false)->isMultiple());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A BooleanFilter picks one value: yes, no or either.');

        BooleanFilter::make('is_admin')->multiple();
    }

    public function test_a_range_filter_gives_each_input_its_own_id(): void
    {
        $html = NumberRangeFilter::make('id')->withAttribute('id', 'price')->render(DataTableState::fromArray([]), 'posts')->render();

        $this->assertStringContainsString('id="price-from"', $html);
        $this->assertStringContainsString('id="price-to"', $html);
        $this->assertStringNotContainsString('id="price"', $html);
    }

    public function test_a_range_filter_groups_its_from_and_to_inputs_under_its_label(): void
    {
        $html = DateRangeFilter::make('created_at', 'Created')->render(DataTableState::fromArray([]), 'posts')->render();

        $this->assertStringContainsString('<fieldset', $html);
        $this->assertMatchesRegularExpression('/<tk:label[^>]*as="legend"[^>]*label="Created"/', $html);
        $this->assertStringContainsString('label="From"', $html);
        $this->assertStringContainsString('label="To"', $html);
        $this->assertStringContainsString('aria-label="Created (From)"', $html);
        $this->assertStringContainsString('aria-label="Created (To)"', $html);
        $this->assertStringNotContainsString('placeholder=', $html);

        app()->setLocale('pt_BR');

        $this->assertStringContainsString('aria-label="Created (De)"', DateRangeFilter::make('created_at', 'Created')->render(DataTableState::fromArray([]), 'posts')->render());
    }

    public function test_a_range_filter_subclass_keeps_the_range_view_without_calling_the_parent_configure(): void
    {
        $html = UtcDateRangeFilter::make('created_at')->render(DataTableState::fromArray([]), 'posts')->render();

        $this->assertStringContainsString('dataTableStates.posts.filters.created_at.from', $html);
        $this->assertStringContainsString('dataTableStates.posts.filters.created_at.to', $html);
    }

    public function test_a_date_range_includes_both_days_and_ignores_what_is_not_a_date(): void
    {
        foreach (['2026-01-01 10:00:00', '2026-01-02 23:59:00', '2026-01-03 00:00:00'] as $i => $at) {
            Post::create(['title' => "p{$i}"])->forceFill(['created_at' => Carbon::parse($at)])->save();
        }

        $titles = fn (mixed $range) => $this->builder()->column(TextColumn::make('title'))->filter(DateRangeFilter::make('created_at'))
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => $range]]))->pluck('title')->all();

        $this->assertSame(['p0', 'p1'], $titles(['from' => '2026-01-01', 'to' => '2026-01-02']));
        $this->assertSame(['p1', 'p2'], $titles(['from' => '2026-01-02']));
        $this->assertSame(['p0'], $titles(['to' => '2026-01-01']));
        $this->assertSame(['p0', 'p1', 'p2'], $titles(['from' => '2026-02-31', 'to' => 'soon']));
        $this->assertSame(['p0', 'p1', 'p2'], $titles('2026-01-01'));
    }

    public function test_a_number_range_and_a_range_with_its_own_query(): void
    {
        foreach (range(1, 5) as $i) {
            Post::create(['title' => "p{$i}"]);
        }

        $ids = fn ($filter, mixed $range) => $this->builder()->column(TextColumn::make('title'))->filter($filter)
            ->apply(DataTableState::fromArray(['filters' => ['id' => $range]]))->pluck('id')->all();

        $this->assertSame([2, 3, 4], $ids(NumberRangeFilter::make('id'), ['from' => '2', 'to' => '4']));
        $this->assertSame([1, 2, 3, 4, 5], $ids(NumberRangeFilter::make('id'), ['from' => 'two']));
        $this->assertSame([5], $ids(NumberRangeFilter::make('id')->query(fn ($query, $value) => $query->where('id', '>', $value['from'] + 3)), ['from' => '1']));
    }

    public function test_an_empty_range_is_no_change_from_the_default(): void
    {
        $filter = DateRangeFilter::make('created_at');

        $this->assertFalse($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '', 'to' => '']]])));
        $this->assertTrue($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '']]])));
    }

    public function test_the_new_filters_render_their_inputs(): void
    {
        $html = Livewire::test(FiltersPostsTable::class)->html();

        $this->assertStringContainsString('wire:model.live.debounce.300ms="dataTableStates.posts.filters.created_at.from"', $html);
        $this->assertStringContainsString('wire:model.live.debounce.300ms="dataTableStates.posts.filters.created_at.to"', $html);
        $this->assertStringContainsString('type="date"', $html);
        $this->assertStringContainsString('type="number"', $html);
        $this->assertStringContainsString('multiple="multiple"', $html);
        $this->assertStringContainsString('placeholder="All"', $html);
    }

    public function test_a_select_filter_offers_all_as_its_empty_option_like_a_boolean_one(): void
    {
        $render = fn ($filter) => $filter->render(DataTableState::fromArray([]), 'posts')->render();

        $this->assertStringContainsString('placeholder="All"', $render(SelectFilter::make('slug')->options(['a' => 'A'])));
        $this->assertStringContainsString('placeholder="All"', $render(BooleanFilter::make('is_admin')));
        $this->assertStringContainsString('placeholder="Any slug"', $render(SelectFilter::make('slug', placeholder: 'Any slug')->options(['a' => 'A'])));
    }

    public function test_a_select_filter_takes_several_options_only_when_multiple(): void
    {
        Post::create(['title' => 'a', 'slug' => 'a']);
        Post::create(['title' => 'b', 'slug' => 'b']);
        Post::create(['title' => 'c', 'slug' => 'c']);

        $titles = fn (SelectFilter $filter) => $this->builder()->column(TextColumn::make('title'))->filter($filter->options(['a' => 'A', 'b' => 'B', 'c' => 'C']))
            ->apply(DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]))->pluck('title')->all();

        $this->assertSame(['a', 'b'], $titles(SelectFilter::make('slug')->multiple()));
        $this->assertSame(['a', 'b', 'c'], $titles(SelectFilter::make('slug')));
        $this->assertFalse(SelectFilter::make('slug')->isMultiple());
    }

    public function test_a_column_description_is_its_header_tooltip_and_long_text_is_truncated(): void
    {
        Post::create(['title' => str_repeat('a', 30)]);

        $html = Livewire::test(FiltersPostsTable::class)->html();

        $this->assertStringContainsString('container:tooltip="What the post is called"', $html);
        $this->assertStringContainsString('<span title="'.str_repeat('a', 30).'">'.str_repeat('a', 10).'...</span>', $html);
        $this->assertSame('short', TextColumn::make('title')->truncate(10)->build(['title' => 'short']));
        $this->assertSame('long text', TextColumn::make('title')->truncate(null)->build(['title' => 'long text']));
        $this->assertSame('What the post is called', TextColumn::make('title')->description('What the post is called')->getDescription());
    }

    public function test_wrap_and_nowrap_set_the_cells_white_space(): void
    {
        $this->assertSame('whitespace-normal break-words', TextColumn::make('title')->wrap()->attributesBag()->get('class'));
        $this->assertSame('whitespace-nowrap', TextColumn::make('title')->nowrap()->attributesBag()->get('class'));
        $this->assertNull(TextColumn::make('title')->attributesBag()->get('class'));
    }

    public function test_the_per_page_select_is_only_in_the_footer_and_the_settings_menu_has_a_name(): void
    {
        Post::create(['title' => 'a']);

        $html = Livewire::test(FiltersPostsTable::class)->html();

        $this->assertSame(1, substr_count($html, 'wire:model.live="dataTableStates.posts.perPage"'));
        // In the footer: after the page input, not in the toolbar above the table.
        $this->assertGreaterThan(strpos($html, 'wire:model.live="dataTableStates.posts.page"'), strpos($html, 'wire:model.live="dataTableStates.posts.perPage"'));
        $this->assertGreaterThan(strpos($html, '</tk:table>'), strpos($html, 'wire:model.live="dataTableStates.posts.perPage"'));
        $this->assertStringContainsString('tooltip="Settings"', $html);
    }

    public function test_summaries_run_over_the_tables_own_grouped_or_selected_query(): void
    {
        foreach (['a', 'a', 'b'] as $title) {
            Post::create(['title' => $title]);
        }

        $grouped = DataTableBuilder::make(key: 'grouped-summary')
            ->for(Post::query()->select('title')->selectRaw('count(*) as total')->groupBy('title'))
            ->column(TextColumn::make('title'))
            ->column(NumberColumn::make('total')->summarize('sum', 'count'));

        $this->assertEquals(['sum' => 3, 'count' => 2], $grouped->summaries(DataTableState::fromArray([]))['total']);
    }

    public function test_a_date_summary_reads_the_cast_and_only_min_max_and_count_are_offered(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['born_on' => 'date'];
        };

        $this->assertSame('01/01/2026', DateColumn::make('born_on')->timezone('America/Sao_Paulo')->formatSummary('min', '2026-01-01 00:00:00', $model));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The summary [sum] must be one of: min, max, count.');

        DateColumn::make('born_on')->summarize('sum');
    }

    public function test_emptying_a_filter_whose_default_is_false_is_a_change(): void
    {
        $filter = BooleanFilter::make('is_admin')->defaultValue(false);

        $this->assertTrue($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '']])));
        $this->assertFalse($filter->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '0']])));
        $this->assertFalse(BooleanFilter::make('is_admin')->defaultValue(true)->differsFromDefault(DataTableState::fromArray(['filters' => ['is_admin' => '1']])));
    }

    public function test_a_single_select_ignores_several_values(): void
    {
        $query = Post::query();

        SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]));

        $this->assertSame([], $query->getBindings());
    }

    public function test_truncate_clips_markup_it_cannot_cut(): void
    {
        $html = TextColumn::make('title')->truncate(5)->formatUsing(fn ($value) => new HtmlString('<b>'.$value.'</b>'))->build(['title' => 'A long title']);

        $this->assertSame('<span class="inline-block overflow-hidden text-ellipsis whitespace-nowrap align-bottom" style="max-width: min(100%, 5ch)" title="A long title"><b>A long title</b></span>', $html);
        $this->assertSame('<b>x</b>', TextColumn::make('title')->formatUsing(fn () => new HtmlString('<b>x</b>'))->build(['title' => 'x']));
    }

    public function test_a_column_can_be_shown_or_hidden_by_a_closure_and_filterable_picks_a_filter_for_its_type(): void
    {
        $this->assertTrue(TextColumn::make('title')->hidden(fn (TextColumn $column) => $column->name() === 'title')->isHidden());
        $this->assertTrue(TextColumn::make('title')->visible(fn () => false)->isHidden());
        $this->assertFalse(TextColumn::make('title')->visible(fn () => true)->isHidden());

        $this->assertInstanceOf(BooleanFilter::class, BooleanColumn::make('is_admin')->filterable()->filter());
        $this->assertInstanceOf(DateRangeFilter::class, DateColumn::make('created_at')->filterable()->filter());
        $this->assertInstanceOf(NumberRangeFilter::class, NumberColumn::make('id')->filterable()->filter());
        $this->assertInstanceOf(InputFilter::class, NumberColumn::make('id')->filterable(mode: 'startsWith')->filter());
    }

    public function test_a_date_range_matches_the_days_as_they_are_shown_in_the_display_timezone(): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);
        // 22:00 on the 1st in Sao Paulo.
        Post::create(['title' => 'late'])->forceFill(['created_at' => Carbon::parse('2026-01-02 01:00:00', 'UTC')])->save();

        $titles = fn (DateRangeFilter $filter) => $this->builder()->column(TextColumn::make('title'))->filter($filter)
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '2026-01-01']]]))->pluck('title')->all();

        $this->assertSame(['late'], $titles(DateRangeFilter::make('created_at')));
        $this->assertSame([], $titles(DateRangeFilter::make('created_at')->timezone('UTC')));
    }

    public function test_a_date_range_on_a_date_cast_ignores_the_timezone(): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);
        Post::create(['title' => 'p']);

        $query = DataTableBuilder::make(key: 'date-cast-range')
            ->for(DateCastPost::class)
            ->column(TextColumn::make('title'))
            ->filter(DateRangeFilter::make('created_at'))
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

        $this->assertStringContainsString('strftime', strtolower($query->toSql()));
    }

    public function test_summaries_read_a_column_qualified_by_its_table_and_refuse_anything_else(): void
    {
        Post::create(['title' => 'a']);
        Post::create(['title' => 'b']);

        $joined = DataTableBuilder::make(key: 'joined-summary')
            ->for(Post::query()->select('posts.*')->leftJoin('posts as parents', 'parents.id', '=', 'posts.id'))
            ->column(NumberColumn::make('posts.id')->summarize('count', 'max'));

        $this->assertEquals(['count' => 2, 'max' => 2], $joined->summaries(DataTableState::fromArray([]))['posts.id']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't summarize [meta.price]: it isn't a column of the table's query.");

        $this->builder()->column(NumberColumn::make('meta.price')->summarize('sum'))->summaries(DataTableState::fromArray([]));
    }

    public function test_a_joined_tables_column_is_summarized_only_when_the_query_selects_it_by_name(): void
    {
        Schema::create('stats', function ($table) {
            $table->id();
            $table->integer('post_id');
            $table->integer('is_admin');
        });

        $a = Post::create(['title' => 'a']);
        $b = Post::create(['title' => 'b']);
        DB::table('stats')->insert([['post_id' => $a->id, 'is_admin' => 100], ['post_id' => $b->id, 'is_admin' => 200]]);

        $joined = fn (array $selects): DataTableBuilder => DataTableBuilder::make(key: 'joined-stats-summary')
            ->for(Post::query()->select($selects)->join('stats', 'stats.post_id', '=', 'posts.id'));

        // The table's own column, qualified by its table.
        $this->assertEquals(['sum' => 3], $joined(['posts.*'])->column(NumberColumn::make('posts.id')->summarize('sum'))->summaries(DataTableState::fromArray([]))['posts.id']);

        // Selected by name, aliased next to "posts.*" (whose is_admin is 0) or alone.
        $this->assertEquals(['sum' => 300], $joined(['posts.*', 'stats.is_admin as stats_is_admin'])->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->summaries(DataTableState::fromArray([]))['stats.is_admin']);
        $this->assertEquals(['sum' => 300], $joined(['posts.id', 'stats.is_admin'])->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->summaries(DataTableState::fromArray([]))['stats.is_admin']);

        foreach ([['posts.*'], ['posts.*', 'stats.is_admin']] as $selects) {
            try {
                $joined($selects)->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->summaries(DataTableState::fromArray([]));
                $this->fail('A joined column the query does not select by its own name should have been refused.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString("The data table can't summarize [stats.is_admin]: it isn't a column of the table's query.", $exception->getMessage());
                $this->assertStringContainsString('[stats.is_admin as stats_is_admin]', $exception->getMessage());
            }
        }
    }

    public function test_filterable_without_a_mode_or_with_mode_false_matches_exactly_when_asked(): void
    {
        Post::create(['title' => 'Alpha']);
        Post::create(['title' => 'Alphabet']);

        $titles = fn (TextColumn $column) => $this->builder()->column($column)
            ->apply(DataTableState::fromArray(['filters' => ['title' => 'Alpha']]))->pluck('title')->all();

        $this->assertSame(['Alpha'], $titles(TextColumn::make('title')->filterable(mode: false)));
        $this->assertSame(['Alpha', 'Alphabet'], $titles(TextColumn::make('title')->filterable()));
    }

    public function test_a_summary_of_a_column_with_two_dots_is_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't summarize [posts.meta.price]: it isn't a column of the table's query.");

        $this->builder()
            ->column(NumberColumn::make('posts.meta.price')->summarize('sum'))
            ->summaries(DataTableState::fromArray([]));
    }
}

class DateCastPost extends Post
{
    protected $table = 'posts';

    protected $casts = ['created_at' => 'date'];
}

class SummaryPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(NumberColumn::make('id')->decimals(2)->summarize('sum', 'count'))
            ->column(TextColumn::make('title'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class FiltersPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->columnToggle()
            ->column(TextColumn::make('title')->description('What the post is called')->truncate(10))
            ->column(TextColumn::make('slug'))
            ->filter(DateRangeFilter::make('created_at'))
            ->filter(NumberRangeFilter::make('id'))
            ->filter(BooleanFilter::make('is_admin'))
            ->filter(SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
