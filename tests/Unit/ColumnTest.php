<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;

uses(TestCase::class, RendersTallKitStubs::class);

function invokeResolveSearchMode(TextColumn $column, mixed $mode, mixed $default): mixed
{
    $method = new ReflectionMethod($column, 'resolveSearchMode');

    return $method->invoke($column, $mode, $default);
}

/**
 * @return array<string, array{0: mixed, 1: mixed, 2: mixed}>
 */
dataset('searchModes', fn () => [
    'null takes the default' => [null, LikeMode::Any, LikeMode::Any],
    'true takes the default' => [true, LikeMode::Any, LikeMode::Any],
    'true takes a full-text default' => [true, FullTextMode::Natural, FullTextMode::Natural],
    'null takes a null default' => [null, null, null],
    'false is no mode' => [false, LikeMode::Any, null],
    'a like mode string' => ['startsWith', LikeMode::Any, LikeMode::StartsWith],
    'another like mode string' => ['endsWith', LikeMode::Any, LikeMode::EndsWith],
    'a full-text mode string' => ['natural', LikeMode::Any, FullTextMode::Natural],
    'another full-text mode string' => ['boolean', LikeMode::Any, FullTextMode::Boolean],
    'a like mode case' => [LikeMode::EndsWith, null, LikeMode::EndsWith],
    'a full-text mode case' => [FullTextMode::Boolean, null, FullTextMode::Boolean],
]);

test('resolve search mode resolves each kind of mode', function (mixed $mode, mixed $default, mixed $expected) {
    expect(invokeResolveSearchMode(TextColumn::make('name'), $mode, $default))->toBe($expected);
})->with('searchModes');

test('an unrecognised search mode string throws through the public searchable api', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The search mode [totally-bogus-mode] is not a valid LikeMode or FullTextMode value.');

    TextColumn::make('name')->searchable(true, 'totally-bogus-mode');
});

test('sortable defaults to using the columns own name', function () {
    $column = TextColumn::make('slug')->sortable();

    expect($column->isSortable())->toBeTrue();
    expect($column->getSortColumn())->toBe('slug');
});

test('sortable accepts an explicit column name', function () {
    $column = TextColumn::make('slug')->sortable('custom_sort_column');

    expect($column->isSortable())->toBeTrue();
    expect($column->getSortColumn())->toBe('custom_sort_column');
});

test('sortable false clears the sort column', function () {
    $column = TextColumn::make('slug')->sortable()->sortable(false);

    expect($column->isSortable())->toBeFalse();
    expect($column->getSortColumn())->toBeNull();
});

test('sort action is null when the column is not sortable', function () {
    $column = TextColumn::make('slug');

    expect($column->getSortAction(DataTableBuilder::make(name: 'posts', key: 'posts')))->toBeNull();
});

test('sort action returns the expected js snippet when sortable', function () {
    $column = TextColumn::make('slug')->sortable();
    $builder = DataTableBuilder::make(name: 'posts', key: 'posts');

    $expected = 'sortDataTableBy('.Js::from('posts').', '.Js::from('slug').', $event.shiftKey)';

    expect($column->getSortAction($builder))->toBe($expected);
});

test('searchable defaults to using the columns own name and any like mode', function () {
    $column = TextColumn::make('title')->searchable();

    expect($column->isSearchable())->toBeTrue();
    expect($column->getSearchColumn())->toBe('title');
    expect($column->getSearchMode())->toBe(LikeMode::Any);
});

test('searchable accepts an explicit column name', function () {
    $column = TextColumn::make('title')->searchable('custom_search_column');

    expect($column->isSearchable())->toBeTrue();
    expect($column->getSearchColumn())->toBe('custom_search_column');
});

test('searchable false clears both the search column and the search mode', function () {
    $column = TextColumn::make('title')->searchable(false);

    expect($column->isSearchable())->toBeFalse();
    expect($column->getSearchColumn())->toBeNull();
    expect($column->getSearchMode())->toBeNull();
});

test('searchable accepts an explicit mode', function () {
    $column = TextColumn::make('title')->searchable(true, LikeMode::StartsWith);

    expect($column->getSearchMode())->toBe(LikeMode::StartsWith);
});

test('searchable mode false disables the search mode while keeping the column searchable', function () {
    $column = TextColumn::make('title')->searchable(true, false);

    expect($column->isSearchable())->toBeTrue();
    expect($column->getSearchMode())->toBeNull();
});

test('filterable defaults to an input filter with the columns own name', function () {
    $column = TextColumn::make('title')->filterable();

    expect($column->isFilterable())->toBeTrue();
    expect($column->getFilter())->toBeInstanceOf(InputFilter::class);
    expect($column->getFilter()->getName())->toBe('title');
});

test('filterable accepts an explicit filter name', function () {
    $column = TextColumn::make('title')->filterable('custom_filter_name');

    expect($column->getFilter())->toBeInstanceOf(InputFilter::class);
    expect($column->getFilter()->getName())->toBe('custom_filter_name');
});

test('filterable with an array builds a select filter with those options', function () {
    $options = ['a' => 'A', 'b' => 'B'];
    $column = TextColumn::make('title')->filterable($options);

    $filter = $column->getFilter();

    expect($filter)->toBeInstanceOf(SelectFilter::class);
    expect($filter->getName())->toBe('title');
    expect($filter->getOptions())->toBe($options);
});

test('filterable with an explicit mode and options together', function () {
    $options = ['a' => 'A', 'b' => 'B'];
    $column = TextColumn::make('title')->filterable(true, LikeMode::StartsWith, $options);

    $filter = $column->getFilter();

    expect($filter)->toBeInstanceOf(SelectFilter::class);
    expect($filter->getOptions())->toBe($options);

    // With the like mode resolved, the filter should apply a `startsWith` LIKE pattern.
    $query = Post::query();
    $state = DataTableState::fromArray(['filters' => ['title' => 'a']]);
    $filter->apply($query, $state);

    $this->assertStringContainsString('like', strtolower($query->toSql()));
    expect($query->getBindings())->toBe(['a%', '\\']);
});

test('filterable with a collection builds a select filter with those options', function () {
    $filter = TextColumn::make('status')->filterable(collect(['a' => 'A']))->getFilter();

    expect($filter)->toBeInstanceOf(SelectFilter::class);
    expect($filter->getOptions())->toBe(['a' => 'A']);
});

test('filterable false clears the filter', function () {
    $column = TextColumn::make('title')->filterable()->filterable(false);

    expect($column->isFilterable())->toBeFalse();
    expect($column->getFilter())->toBeNull();
});

test('format using changes the rendered value', function () {
    $column = TextColumn::make('title')->formatUsing(fn (mixed $value) => Str::upper((string) $value));

    expect($column->build(['title' => 'hello']))->toBe('HELLO');
});

test('format using receives the value row and column', function () {
    $seen = [];
    $column = TextColumn::make('title')->formatUsing(function (mixed $value, mixed $row, $col) use (&$seen) {
        $seen = [$value, $row, $col];

        return $value;
    });

    $row = ['title' => 'hello'];
    $column->build($row);

    expect($seen[0])->toBe('hello');
    expect($seen[1])->toBe($row);
    expect($seen[2])->toBe($column);
});

test('build renders the configured view instead of the default render', function () {
    $column = TextColumn::make('title')->view('fixtures::column-preview');

    $html = $column->build(['title' => 'hello']);

    expect($html)->toBe("Value: hello | Column: title | Extra: \n");
});

test('build merges extra view data from an array', function () {
    $column = TextColumn::make('title')->view('fixtures::column-preview', ['extra' => 'from-array']);

    $html = $column->build(['title' => 'hello']);

    expect($html)->toBe("Value: hello | Column: title | Extra: from-array\n");
});

test('build merges extra view data from a closure', function () {
    $column = TextColumn::make('title')->view(
        'fixtures::column-preview',
        fn (mixed $value, mixed $row, mixed $column) => ['extra' => 'closure-'.$value],
    );

    $html = $column->build(['title' => 'hello']);

    expect($html)->toBe("Value: hello | Column: title | Extra: closure-hello\n");
});

test('build calls to html directly when the value implements htmlable', function () {
    $htmlable = new class implements Htmlable
    {
        public function toHtml(): string
        {
            return '<strong>rich</strong>';
        }
    };

    $column = TextColumn::make('title')->formatUsing(fn () => $htmlable);

    expect($column->build(['title' => 'ignored']))->toBe('<strong>rich</strong>');
});

test('render implodes arrays with a comma and space and escapes the result', function () {
    $column = TextColumn::make('tags');

    $html = $column->build(['tags' => ['<b>x</b>', 'y']]);

    expect($html)->toBe('&lt;b&gt;x&lt;/b&gt;, y');
});

test('render html escapes plain scalar values', function () {
    $column = TextColumn::make('title');

    expect($column->build(['title' => '<script>']))->toBe('&lt;script&gt;');
});

test('hidden and visible toggle is hidden', function () {
    $column = TextColumn::make('title');

    expect($column->isHidden())->toBeFalse();

    $column->hidden();
    expect($column->isHidden())->toBeTrue();

    $column->visible();
    expect($column->isHidden())->toBeFalse();
});

test('name and label expose the configured values', function () {
    $column = TextColumn::make('title', 'Custom Label');

    expect($column->getName())->toBe('title');
    expect($column->getLabel())->toBe('Custom Label');
});

test('a column follows the table for dragging and resizing until it says otherwise', function () {
    $column = TextColumn::make('title');

    expect($column->isDraggable(true))->toBeTrue();
    expect($column->isDraggable(false))->toBeFalse();
    expect($column->isResizable(true))->toBeTrue();
    expect($column->isResizable(false))->toBeFalse();
});

test('a column can opt out of dragging and resizing or opt in to them', function () {
    $column = TextColumn::make('title')->draggable(false)->resizable(false);

    expect($column->isDraggable(true))->toBeFalse();
    expect($column->isResizable(true))->toBeFalse();

    $column->draggable()->resizable();

    expect($column->isDraggable(false))->toBeTrue();
    expect($column->isResizable(false))->toBeTrue();
});

test('the default of a column that can be dragged and resized is yes', function () {
    $column = TextColumn::make('title');

    expect($column->isDraggable())->toBeTrue();
    expect($column->isResizable())->toBeTrue();
});

test('a column is not sticky until it is made so', function () {
    $column = TextColumn::make('title');

    expect($column->isSticky())->toBeFalse();
    expect($column->sticky()->isSticky())->toBeTrue();
    expect($column->sticky(false)->isSticky())->toBeFalse();
});

test('a sticky column can not be dragged whatever the table or the column says', function () {
    $column = TextColumn::make('title')->sticky();

    expect($column->isDraggable(true))->toBeFalse();
    expect($column->draggable()->isDraggable(true))->toBeFalse();
    expect($column->isResizable(true))->toBeTrue();

    expect($column->sticky(false)->isDraggable(true))->toBeTrue();
});

test('the layout options are not turned into html attributes of the cells', function () {
    $column = TextColumn::make('title')->draggable(false)->resizable(false)->pinnable(false)->sticky();

    expect($column->getAttributes())->toBe([]);
});

test('a column follows the table for pinning until it says otherwise', function () {
    $column = TextColumn::make('title');

    expect($column->isPinnable(true))->toBeTrue();
    expect($column->isPinnable(false))->toBeFalse();
    expect($column->pinnable(false)->isPinnable(true))->toBeFalse();
    expect($column->pinnable()->isPinnable(false))->toBeTrue();
});

test('a sticky column can be dragged when the user can unpin it', function () {
    $column = TextColumn::make('title')->sticky();

    expect($column->isDraggable(true))->toBeFalse();
    expect($column->isDraggable(true, pinnable: false))->toBeFalse();
    expect($column->isDraggable(true, pinnable: true))->toBeTrue();
    expect($column->draggable(false)->isDraggable(true, pinnable: true))->toBeFalse();
});

test('a column is not copyable until it is made so', function () {
    $column = TextColumn::make('title');

    expect($column->isCopyable())->toBeFalse();
    expect($column->copyable()->isCopyable())->toBeTrue();
    expect($column->copyable(false)->isCopyable())->toBeFalse();
});

test('copyable wraps the rendered value with a copy button', function () {
    $column = TextColumn::make('title')->copyable();

    expect($column->build(['title' => 'hello']))->toMatch('#^<span class="inline-flex items-center gap-1">\s*hello\s*<tk:copyable content="hello" size="xs" variant="none" /></span>\s*$#');
});

test('copyable copies the export value rather than the rendered markup', function () {
    $htmlable = new class implements Htmlable
    {
        public function toHtml(): string
        {
            return '<strong>rich</strong>';
        }
    };

    $column = TextColumn::make('title')->copyable()->formatUsing(fn () => $htmlable);

    $html = $column->build(['title' => 'ignored']);

    $this->assertStringContainsString('<strong>rich</strong>', $html);
    $this->assertStringContainsString('content="ignored"', $html);
});

test('copyable does nothing for a blank value', function () {
    $column = TextColumn::make('title')->copyable();

    $html = $column->build(['title' => null]);

    $this->assertStringNotContainsString('tk:copyable', $html);
});

test('copyable does nothing for a whitespace value', function () {
    expect(TextColumn::make('title')->copyable()->build(['title' => ' ']))->toBe(' ');
});

test('a non copyable column renders unwrapped', function () {
    $column = TextColumn::make('title');

    $html = $column->build(['title' => 'hello']);

    $this->assertStringNotContainsString('tk:copyable', $html);
});

test('hidden and visible set the visibility instead of an attribute', function () {
    $column = TextColumn::make('title')->hidden();

    expect($column->isHidden())->toBeTrue();
    $this->assertArrayNotHasKey('hidden', $column->getAttributes());
    expect($column->visible()->isHidden())->toBeFalse();
    expect($column->visible(false)->isHidden())->toBeTrue();
    expect($column->hidden(false)->isHidden())->toBeFalse();
});

test('label sets and get label reads', function () {
    expect(TextColumn::make('title')->label('Heading')->getLabel())->toBe('Heading');
});

test('with attribute sets any html attribute', function () {
    expect(TextColumn::make('title')->withAttribute('aria-label', 'Total')->getAttributes())->toBe(['aria-label' => 'Total']);
});

test('a min or max summary keeps an htmlable value as html', function () {
    expect(TextColumn::make('title')->formatSummary('min', new HtmlString('<b>x</b>')))->toBe('<b>x</b>');
    expect(TextColumn::make('title')->formatSummary('max', new HtmlString('<b>x</b>')))->toBe('<b>x</b>');
});

test('a summary lists each function once', function () {
    expect(TextColumn::make('qty')->summarize('sum', 'sum')->getSummaries())->toBe(['sum']);
});

test('a sum that is not a number is shown as it is', function () {
    expect(TextColumn::make('qty')->formatSummary('sum', 'n/a'))->toBe('n/a');
});

test('text as long as the truncation is kept whole', function () {
    expect(TextColumn::make('title')->truncate(5)->build(['title' => 'abcde']))->toBe('abcde');
});

test('truncation counts characters not bytes', function () {
    expect(TextColumn::make('title')->truncate(4)->build(['title' => 'ação']))->toBe('ação');
});

test('truncation counts an escaped character as one', function () {
    expect(TextColumn::make('title')->truncate(5)->build(['title' => 'a & b']))->toBe('a &amp; b');
});

test('a truncation below one keeps one character', function () {
    expect(TextColumn::make('title')->truncate(0)->build(['title' => 'abc']))->toBe('<span title="abc">a...</span>');
});

test('clipped markup has its text trimmed in the title', function () {
    $html = TextColumn::make('title')->truncate(3)->view('fixtures::column-preview')->build(['title' => 'x']);

    $this->assertStringContainsString('title="Value: x | Column: title | Extra:"', $html);
});

test('wrap and nowrap set the cells white space', function () {
    expect(TextColumn::make('title')->wrap()->getAttributesBag()->get('class'))->toBe('whitespace-normal break-words');
    expect(TextColumn::make('title')->nowrap()->getAttributesBag()->get('class'))->toBe('whitespace-nowrap');
    expect(TextColumn::make('title')->getAttributesBag()->get('class'))->toBeNull();
});

test('truncate clips markup it cannot cut', function () {
    $html = TextColumn::make('title')->truncate(5)->formatUsing(fn ($value) => new HtmlString('<b>'.$value.'</b>'))->build(['title' => 'A long title']);

    expect($html)->toBe('<span class="inline-block overflow-hidden text-ellipsis whitespace-nowrap align-bottom" style="max-width: min(100%, 5ch)" title="A long title"><b>A long title</b></span>');
    expect(TextColumn::make('title')->formatUsing(fn () => new HtmlString('<b>x</b>'))->build(['title' => 'x']))->toBe('<b>x</b>');
});

test('a column can be shown or hidden by a closure and filterable picks a filter for its type', function () {
    expect(TextColumn::make('title')->hidden(fn (TextColumn $column) => $column->getName() === 'title')->isHidden())->toBeTrue();
    expect(TextColumn::make('title')->visible(fn () => false)->isHidden())->toBeTrue();
    expect(TextColumn::make('title')->visible(fn () => true)->isHidden())->toBeFalse();

    expect(BooleanColumn::make('is_admin')->filterable()->getFilter())->toBeInstanceOf(BooleanFilter::class);
    expect(DateColumn::make('created_at')->filterable()->getFilter())->toBeInstanceOf(DateRangeFilter::class);
    expect(NumberColumn::make('id')->filterable()->getFilter())->toBeInstanceOf(NumberRangeFilter::class);
    expect(NumberColumn::make('id')->filterable(mode: 'startsWith')->getFilter())->toBeInstanceOf(InputFilter::class);
});

test('align defaults to the column type and can be set', function () {
    expect(TextColumn::make('title')->getAlign())->toBeNull()
        ->and(NumberColumn::make('views')->getAlign())->toBe('right')
        ->and(NumberColumn::make('views')->align('left')->getAlign())->toBe('left')
        ->and(TextColumn::make('title')->align('center')->align(null)->getAlign())->toBeNull();
});

test('align refuses anything but left, center and right', function () {
    TextColumn::make('title')->align('middle');
})->throws(InvalidArgumentException::class, 'Column alignment [middle] must be left, center or right.');

test('tooltip is a text or a closure over the value and the row', function () {
    expect(TextColumn::make('title')->getTooltip('x', []))->toBeNull()
        ->and(TextColumn::make('title')->tooltip('Fixed')->getTooltip('x', []))->toBe('Fixed')
        ->and(TextColumn::make('title')->tooltip(fn ($value, $row) => $value.'-'.$row['id'])->getTooltip('x', ['id' => 2]))->toBe('x-2')
        ->and(TextColumn::make('title')->tooltip(fn () => '')->getTooltip('x', []))->toBeNull();
});

test('the cell attributes put the row tooltip on the cell content', function () {
    $column = TextColumn::make('title')->withAttribute('class', 'w-10')->tooltip(fn ($value) => 'Title: '.$value);

    $bag = $column->getCellAttributesBag(['title' => 'Hello']);

    expect($bag->get('class'))->toBe('w-10')
        ->and($bag->get('container:data-tallkit-tooltip'))->toBe('Title: Hello');
});

test('the cell attributes are the column ones without a tooltip', function () {
    $column = TextColumn::make('title')->withAttribute('class', 'w-10')->tooltip(fn () => null);

    expect($column->getCellAttributesBag(['title' => 'Hello'])->getAttributes())->toBe(['class' => 'w-10'])
        ->and(TextColumn::make('title')->getCellAttributesBag(['title' => 'Hello'])->getAttributes())->toBe([]);
});

test('a column that is not toggleable stays out of the show and hide menu', function () {
    $pinned = TextColumn::make('title')->toggleable(false);
    $free = TextColumn::make('body');
    $builder = DataTableBuilder::make(key: 'toggleable-columns')->for(Post::class)->column($pinned, $free)->toggleableColumns();

    expect($pinned->isToggleable())->toBeFalse()
        ->and($free->isToggleable())->toBeTrue()
        ->and($builder->isColumnToggleable($pinned))->toBeFalse()
        ->and($builder->isColumnToggleable($free))->toBeTrue()
        ->and($builder->toggleableColumns(false)->isColumnToggleable($free))->toBeFalse();
});
