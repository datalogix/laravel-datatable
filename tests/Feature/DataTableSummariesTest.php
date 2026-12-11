<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class, RendersTallKitStubs::class);

function summariesBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'features')->for(Post::class);
}

test('summaries aggregate every listed row in one query', function () {
    foreach (['a' => false, 'b' => true, 'c' => true, 'd' => false] as $title => $isAdmin) {
        Post::forceCreate(['title' => $title, 'is_admin' => $isAdmin]);
    }

    $builder = summariesBuilder()
        ->column(NumberColumn::make('id')->summarize('sum', 'avg', 'min', 'max', 'count')->sortable())
        ->column(TextColumn::make('title'))
        ->filter(BooleanFilter::make('is_admin'))
        ->perPage(1);

    $summaries = $builder->getSummaryValues(DataTableState::fromArray(['sorts' => ['id' => 'desc']]));

    expect($summaries['id'])->toEqual(['sum' => 10, 'avg' => 2.5, 'min' => 1, 'max' => 4, 'count' => 4]);
    expect($builder->getSummaryValues(DataTableState::fromArray(['filters' => ['is_admin' => '1']]))['id']['sum'])->toEqual(5);
    expect($builder->hasSummaries())->toBeTrue();
    expect(summariesBuilder()->column(TextColumn::make('title'))->getSummaryValues(DataTableState::fromArray([])))->toBe([]);
});

test('a table with summaries counts its rows in the summary query, which runs once', function () {
    foreach (range(1, 4) as $i) {
        Post::forceCreate(['title' => "Post {$i}"]);
    }

    $builder = summariesBuilder()->column(NumberColumn::make('id')->summarize('sum'))->perPage(2)->perPageOptions([2]);
    $state = DataTableState::fromArray(['perPage' => 2]);
    $sql = [];
    DB::listen(function ($query) use (&$sql) {
        $sql[] = strtolower($query->sql);
    });

    $rows = $builder->paginate($state);
    $summaries = $builder->getSummaryValues($state);

    expect($rows->total())->toBe(4)
        ->and($summaries['id']['sum'])->toEqual(10)
        ->and($sql)->toHaveCount(2)
        ->and(collect($sql)->filter(fn ($query) => str_contains($query, 'count(*)'))->count())->toBe(1)
        ->and($builder->getSummaryValues(DataTableState::fromArray(['page' => 2]))['id']['sum'])->toEqual(10)
        ->and($sql)->toHaveCount(3);
});

test('a summary shows under its column formatted like it', function () {
    Post::create(['title' => 'a']);
    Post::create(['title' => 'b']);

    $html = Livewire::test(SummaryPostsTable::class)->html();

    $this->assertStringContainsString('data-role="row-summary"', $html);
    $this->assertStringContainsString('Sum:', $html);
    $this->assertStringContainsString('3.00', $html);
    $this->assertStringContainsString('Count:', $html);
    expect(NumberColumn::make('id')->formatSummary('sum', null))->toBe('');
    expect(NumberColumn::make('id')->formatSummary('count', '2'))->toBe('2');
});

test('a sum or an average of a column that isnt a number column is a short number', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(BooleanColumn::make('is_admin')->formatSummary('avg', 0.6666666666666666))->toBe('0,67');
    expect(RatingColumn::make('stars')->formatSummary('avg', '3.5000'))->toBe('3,5');
    expect(TextColumn::make('qty')->formatSummary('sum', 1200))->toBe('1.200');
    expect(TextColumn::make('qty')->formatSummary('avg', -0.0001))->toBe('0');

    // min and max show a value the column has, as it shows it: "007" stays a code.
    expect(TextColumn::make('code')->formatSummary('min', '007'))->toBe('007');
});

test('an unknown summary or a relation column is refused', function () {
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
        ->getSummaryValues(DataTableState::fromArray([]));
});

test('a boolean filter lists yes no or either', function () {
    Post::forceCreate(['title' => 'admin', 'is_admin' => true]);
    Post::forceCreate(['title' => 'user', 'is_admin' => false]);

    $filter = BooleanFilter::make('is_admin');
    $titles = fn (mixed $value) => summariesBuilder()->column(TextColumn::make('title'))->filter($filter)
        ->apply(DataTableState::fromArray(['filters' => ['is_admin' => $value]]))->pluck('title')->all();

    expect($titles('1'))->toBe(['admin']);
    expect($titles('0'))->toBe(['user']);
    expect($titles(true))->toBe(['admin']);
    expect($titles(''))->toBe(['admin', 'user']);
    expect($titles(['1']))->toBe(['admin', 'user']);
    expect($titles('maybe'))->toBe(['admin', 'user']);
    expect(BooleanFilter::make('is_admin')->labels('On', 'Off')->getOptions())->toBe(['1' => 'On', '0' => 'Off']);
});

test('a date range includes both days and ignores what is not a date', function () {
    foreach (['2026-01-01 10:00:00', '2026-01-02 23:59:00', '2026-01-03 00:00:00'] as $i => $at) {
        Post::create(['title' => "p{$i}"])->forceFill(['created_at' => Carbon::parse($at)])->save();
    }

    $titles = fn (mixed $range) => summariesBuilder()->column(TextColumn::make('title'))->filter(DateRangeFilter::make('created_at'))
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => $range]]))->pluck('title')->all();

    expect($titles(['from' => '2026-01-01', 'to' => '2026-01-02']))->toBe(['p0', 'p1']);
    expect($titles(['from' => '2026-01-02']))->toBe(['p1', 'p2']);
    expect($titles(['to' => '2026-01-01']))->toBe(['p0']);
    expect($titles(['from' => '2026-02-31', 'to' => 'soon']))->toBe(['p0', 'p1', 'p2']);
    expect($titles('2026-01-01'))->toBe(['p0', 'p1', 'p2']);
});

test('a number range and a range with its own query', function () {
    foreach (range(1, 5) as $i) {
        Post::create(['title' => "p{$i}"]);
    }

    $ids = fn ($filter, mixed $range) => summariesBuilder()->column(TextColumn::make('title'))->filter($filter)
        ->apply(DataTableState::fromArray(['filters' => ['id' => $range]]))->pluck('id')->all();

    expect($ids(NumberRangeFilter::make('id'), ['from' => '2', 'to' => '4']))->toBe([2, 3, 4]);
    expect($ids(NumberRangeFilter::make('id'), ['from' => 'two']))->toBe([1, 2, 3, 4, 5]);
    expect($ids(NumberRangeFilter::make('id')->queryUsing(fn ($query, $value) => $query->where('id', '>', $value['from'] + 3)), ['from' => '1']))->toBe([5]);
});

test('the new filters render their inputs', function () {
    $html = Livewire::test(FiltersPostsTable::class)->html();

    $this->assertStringContainsString('<tk:date-picker wire:model.live="dataTableStates.posts.filters.created_at"', $html);
    expect($html)->toMatch('/<tk:range wire:model[^>]*filters\.id"[^>]*type="number"/');
    $this->assertStringContainsString('multiple="multiple"', $html);
    $this->assertStringContainsString('placeholder="All"', $html);
});

test('the date picker range filters the table', function () {
    Post::create(['title' => 'old'])->forceFill(['created_at' => '2025-06-01 12:00:00'])->save();
    $new = Post::create(['title' => 'new']);
    $new->forceFill(['created_at' => '2026-01-15 12:00:00'])->save();

    Livewire::test(FiltersPostsTable::class)
        ->set('dataTableStates.posts.filters.created_at', '2026-01-01/2026-01-31')
        ->assertDataTableCount('posts', 1)
        ->assertDataTableSees('posts', $new)
        ->set('dataTableStates.posts.filters.created_at', '')
        ->assertDataTableCount('posts', 2);
});

test('a select filter takes several options only when multiple', function () {
    Post::create(['title' => 'a', 'slug' => 'a']);
    Post::create(['title' => 'b', 'slug' => 'b']);
    Post::create(['title' => 'c', 'slug' => 'c']);

    $titles = fn (SelectFilter $filter) => summariesBuilder()->column(TextColumn::make('title'))->filter($filter->options(['a' => 'A', 'b' => 'B', 'c' => 'C']))
        ->apply(DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]))->pluck('title')->all();

    expect($titles(SelectFilter::make('slug')->multiple()))->toBe(['a', 'b']);
    expect($titles(SelectFilter::make('slug')))->toBe(['a', 'b', 'c']);
    expect(SelectFilter::make('slug')->isMultiple())->toBeFalse();
});

test('a column description is its header tooltip and long text is truncated', function () {
    Post::create(['title' => str_repeat('a', 30)]);

    $html = Livewire::test(FiltersPostsTable::class)->html();

    $this->assertStringContainsString('container:tooltip="What the post is called"', $html);
    $this->assertStringContainsString('<span title="'.str_repeat('a', 30).'">'.str_repeat('a', 10).'...</span>', $html);
    expect(TextColumn::make('title')->truncate(10)->build(['title' => 'short']))->toBe('short');
    expect(TextColumn::make('title')->truncate(null)->build(['title' => 'long text']))->toBe('long text');
    expect(TextColumn::make('title')->headerTooltip('What the post is called')->getHeaderTooltip())->toBe('What the post is called');
});

test('the per page select is only in the footer and the settings menu has a name', function () {
    Post::create(['title' => 'a']);

    $html = Livewire::test(FiltersPostsTable::class)->html();

    // In the pagination under the table, not in the toolbar above it.
    expect(substr_count($html, 'per-page-name="dataTableStates.posts.perPage"'))->toBe(1);
    expect(strpos($html, 'per-page-name="dataTableStates.posts.perPage"'))->toBeGreaterThan(strpos($html, '</tk:table>'));
    $this->assertStringNotContainsString('wire:model.live="dataTableStates.posts.perPage"', $html);
    $this->assertStringContainsString('tooltip="Settings"', $html);
});

test('summaries run over the tables own grouped or selected query', function () {
    foreach (['a', 'a', 'b'] as $title) {
        Post::create(['title' => $title]);
    }

    $grouped = DataTableBuilder::make(key: 'grouped-summary')
        ->for(Post::query()->select('title')->selectRaw('count(*) as total')->groupBy('title'))
        ->column(TextColumn::make('title'))
        ->column(NumberColumn::make('total')->summarize('sum', 'count'));

    expect($grouped->getSummaryValues(DataTableState::fromArray([]))['total'])->toEqual(['sum' => 3, 'count' => 2]);
});

test('a date summary reads the cast and only min max and count are offered', function () {
    $model = new class extends Model
    {
        protected $casts = ['born_on' => 'date'];
    };

    expect(DateColumn::make('born_on')->timezone('America/Sao_Paulo')->formatSummary('min', '2026-01-01 00:00:00', $model))->toBe('01/01/2026');

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The summary [sum] must be one of: min, max, count.');

    DateColumn::make('born_on')->summarize('sum');
});

test('a date range matches the days as they are shown in the display timezone', function () {
    config(['datatable.date.timezone' => 'America/Sao_Paulo']);

    // 22:00 on the 1st in Sao Paulo.
    Post::create(['title' => 'late'])->forceFill(['created_at' => Carbon::parse('2026-01-02 01:00:00', 'UTC')])->save();

    $titles = fn (DateRangeFilter $filter) => summariesBuilder()->column(TextColumn::make('title'))->filter($filter)
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01', 'to' => '2026-01-01']]]))->pluck('title')->all();

    expect($titles(DateRangeFilter::make('created_at')))->toBe(['late']);
    expect($titles(DateRangeFilter::make('created_at')->timezone('UTC')))->toBe([]);
});

test('a date range on a date cast ignores the timezone', function () {
    config(['datatable.date.timezone' => 'America/Sao_Paulo']);
    Post::create(['title' => 'p']);

    $query = DataTableBuilder::make(key: 'date-cast-range')
        ->for(DateCastPost::class)
        ->column(TextColumn::make('title'))
        ->filter(DateRangeFilter::make('created_at'))
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-01']]]));

    $this->assertStringContainsString('strftime', strtolower($query->toSql()));
});

test('summaries read a column qualified by its table and refuse anything else', function () {
    Post::create(['title' => 'a']);
    Post::create(['title' => 'b']);

    $joined = DataTableBuilder::make(key: 'joined-summary')
        ->for(Post::query()->select('posts.*')->leftJoin('posts as parents', 'parents.id', '=', 'posts.id'))
        ->column(NumberColumn::make('posts.id')->summarize('count', 'max'));

    expect($joined->getSummaryValues(DataTableState::fromArray([]))['posts.id'])->toEqual(['count' => 2, 'max' => 2]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The data table can't summarize [meta.price]: it isn't a column of the table's query.");

    summariesBuilder()->column(NumberColumn::make('meta.price')->summarize('sum'))->getSummaryValues(DataTableState::fromArray([]));
});

test('a joined tables column is summarized only when the query selects it by name', function () {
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
    expect($joined(['posts.*'])->column(NumberColumn::make('posts.id')->summarize('sum'))->getSummaryValues(DataTableState::fromArray([]))['posts.id'])->toEqual(['sum' => 3]);

    // Selected by name, aliased next to "posts.*" (whose is_admin is 0) or alone.
    expect($joined(['posts.*', 'stats.is_admin as stats_is_admin'])->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->getSummaryValues(DataTableState::fromArray([]))['stats.is_admin'])->toEqual(['sum' => 300]);
    expect($joined(['posts.id', 'stats.is_admin'])->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->getSummaryValues(DataTableState::fromArray([]))['stats.is_admin'])->toEqual(['sum' => 300]);

    foreach ([['posts.*'], ['posts.*', 'stats.is_admin']] as $selects) {
        try {
            $joined($selects)->column(NumberColumn::make('stats.is_admin')->summarize('sum'))->getSummaryValues(DataTableState::fromArray([]));
            $this->fail('A joined column the query does not select by its own name should have been refused.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString("The data table can't summarize [stats.is_admin]: it isn't a column of the table's query.", $exception->getMessage());
            $this->assertStringContainsString('[stats.is_admin as stats_is_admin]', $exception->getMessage());
        }
    }
});

test('filterable without a mode or with mode false matches exactly when asked', function () {
    Post::create(['title' => 'Alpha']);
    Post::create(['title' => 'Alphabet']);

    $titles = fn (TextColumn $column) => summariesBuilder()->column($column)
        ->apply(DataTableState::fromArray(['filters' => ['title' => 'Alpha']]))->pluck('title')->all();

    expect($titles(TextColumn::make('title')->filterable(mode: false)))->toBe(['Alpha']);
    expect($titles(TextColumn::make('title')->filterable()))->toBe(['Alpha', 'Alphabet']);
});

test('a summary of a column with two dots is refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The data table can't summarize [posts.meta.price]: it isn't a column of the table's query.");

    summariesBuilder()
        ->column(NumberColumn::make('posts.meta.price')->summarize('sum'))
        ->getSummaryValues(DataTableState::fromArray([]));
});

test('a table without summaries has no summary row', function () {
    $this->assertStringNotContainsString('data-role="row-summary"', summariesHtml(PostsTable::class));
});

test('a date summary reads the cast of the tables model', function () {
    config(['datatable.date.timezone' => 'America/Sao_Paulo']);
    Post::create(['title' => 'a'])->forceFill(['created_at' => '2026-01-01 00:00:00'])->save();

    expect(summariesHtml(DateSummaryPostsTable::class))->toMatch('/Minimum:<\/span>\s*<span>01\/01\/2026<\/span>/');
});

test('the summary row keeps a cell for the expand select and actions columns', function () {
    $html = summariesHtml(SummaryRowWithEveryColumnPostsTable::class);

    expect($html)->toMatch('/<tk:table.row data-role="row-summary">\s*<tk:table.cell \/>\s*<tk:table.cell \/>\s*<tk:table.cell column="title"/');
    expect($html)->toMatch('/Sum:.*?<\/tk:table.cell>\s*<tk:table.cell sticky="sticky" \/>\s*<\/tk:table.row>/s');

    // Each cell is tied to its column, like the table's own cells.
    expect($html)->toMatch('/<tk:table.cell column="id"[^>]*align="right"[^>]*class="py-3 align-top"/');
});

test('summaries leave the tables sort out of their subquery', function () {
    $this->createPosts(2);
    $sql = [];
    DB::listen(function ($query) use (&$sql) {
        $sql[] = $query->sql;
    });

    // SQL Server refuses an ORDER BY in a subquery.
    summariesBuilder()
        ->column(NumberColumn::make('id')->summarize('sum')->sortable())
        ->getSummaryValues(DataTableState::fromArray(['sorts' => ['id' => 'desc']]));

    expect($sql)->toHaveCount(1);
    $this->assertStringNotContainsString('order by', strtolower($sql[0]));
});

test('a sum of no rows is null and a count is zero', function () {
    // A null sum shows nothing in the row rather than 0.
    $summaries = summariesBuilder()
        ->column(NumberColumn::make('id')->summarize('sum', 'count'))
        ->getSummaryValues(DataTableState::fromArray([]));

    expect($summaries['id'])->toBe(['sum' => null, 'count' => 0]);
});

test('a joined column is found in selects written in any case next to raw ones and a bare star refuses it', function () {
    Schema::create('stats', function ($table) {
        $table->id();
        $table->integer('post_id');
        $table->integer('score');
    });
    $this->createPosts(2);
    DB::table('stats')->insert([['post_id' => 1, 'score' => 100], ['post_id' => 2, 'score' => 200]]);

    $sum = fn ($query) => DataTableBuilder::make(key: 'joined-case-summary')
        ->for($query->join('stats', 'stats.post_id', '=', 'posts.id'))
        ->column(NumberColumn::make('stats.score')->summarize('sum'))
        ->getSummaryValues(DataTableState::fromArray([]))['stats.score']['sum'];

    expect($sum(Post::query()->select('posts.id', 'STATS.score AS stats_score')))->toEqual(300);
    expect($sum(Post::query()->select('posts.id', 'stats.score')->selectRaw('1 as one')))->toEqual(300);

    $this->expectException(LogicException::class);

    $sum(Post::query()->select('*', 'stats.score'));
});

test('a relation column next to a summarized one is left alone', function () {
    PostWithRelations::createSchema();

    $summaries = DataTableBuilder::make(key: 'relation-next-to-summary')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('author.name'))
        ->column(NumberColumn::make('id')->summarize('count'))
        ->getSummaryValues(DataTableState::fromArray([]));

    expect($summaries)->toEqual(['id' => ['count' => 0]]);
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped, so a pattern can follow
 * one tag to the next.
 */
function summariesHtml(string $component): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode(Livewire::test($component)->html(), ENT_QUOTES));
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
            ->toggleableColumns()
            ->column(TextColumn::make('title')->headerTooltip('What the post is called')->truncate(10))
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

class DateSummaryPostsTable extends PostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(DateCastPost::class)
            ->column(TextColumn::make('title'))
            ->column(DateColumn::make('created_at')->summarize('min'));
    }
}

class SummaryRowWithEveryColumnPostsTable extends PostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable())
            ->column(NumberColumn::make('id')->summarize('sum'))
            ->action(Action::show()->call('show'))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'))
            ->expandable(fn () => 'expanded');
    }

    public function show(Post $post): void {}

    public function deleteSelected(Collection $records): void {}
}
