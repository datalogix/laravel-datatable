<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Arr;
use LogicException;

uses(TestCase::class, ComparesTallKitColumnAttributes::class);

test('has columns is false by default and true once one is registered', function () {
    $builder = DataTableBuilder::make(key: 'columns-none')->for(Post::class);

    expect($builder->hasColumns())->toBeFalse();

    $builder->column(TextColumn::make('title'));

    expect($builder->hasColumns())->toBeTrue();
});

test('colspan counts the registered columns plus the actions bulk and expand columns', function (array $extras, int $fixed) {
    $builder = DataTableBuilder::make(key: 'columns-colspan')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    foreach ($extras as $extra) {
        match ($extra) {
            'actions' => $builder->action(Action::show()->call('show')),
            'bulk' => $builder->bulkAction(BulkAction::delete()->call('deleteSelected')),
            'expandable' => $builder->expandable(fn ($row) => 'expanded'),
        };
    }

    expect($builder->fixedColumnsCount())->toBe($fixed);
    expect($builder->colspan())->toBe(2 + $fixed);
})->with('extraColumns');

dataset('extraColumns', fn () => [
    'none' => [[], 0],
    'actions' => [['actions'], 1],
    'bulk actions' => [['bulk'], 1],
    'row expansion' => [['expandable'], 1],
    'all of them' => [['actions', 'bulk', 'expandable'], 3],
]);

test('a filterable column is refused when a filter already has its name', function () {
    $builder = DataTableBuilder::make(key: 'columns-filter-clash')
        ->for(Post::class)
        ->filter(InputFilter::make(name: 'title'));

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has a filter named [title]. Give each filter its own name.');

    $builder->column(TextColumn::make('title')->filterable());
});

test('columns returns all registered columns in order', function () {
    $title = TextColumn::make('title');
    $slug = TextColumn::make('slug');

    $builder = DataTableBuilder::make(key: 'columns-order')
        ->for(Post::class)
        ->column($title)
        ->column($slug);

    expect($builder->getColumns())->toBe([$title, $slug]);
});

test('the column toggle is disabled by default', function () {
    $builder = DataTableBuilder::make(key: 'columns-toggle-default')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasToggleableColumns())->toBeFalse();
});

test('an enabled column toggle still needs more than one column', function () {
    $builder = DataTableBuilder::make(key: 'columns-toggle-single')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->toggleableColumns();

    expect($builder->hasToggleableColumns())->toBeFalse();

    $builder->column(TextColumn::make('slug'));

    expect($builder->hasToggleableColumns())->toBeTrue();
});

test('the column toggle can be disabled and re enabled', function () {
    $builder = DataTableBuilder::make(key: 'columns-toggle-off')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->toggleableColumns(false);

    expect($builder->hasToggleableColumns())->toBeFalse();

    expect($builder->toggleableColumns()->hasToggleableColumns())->toBeTrue();
});

test('the column toggle default comes from config', function () {
    config(['datatable.toggleable_columns' => true]);

    $builder = DataTableBuilder::make(key: 'columns-toggle-config')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasToggleableColumns())->toBeTrue();
});

test('dragging columns can be enabled and disabled again', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-toggle')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->draggableColumns();

    expect($builder->hasDraggableColumns())->toBeTrue();

    expect($builder->draggableColumns(false)->hasDraggableColumns())->toBeFalse();
});

test('dragging columns needs more than one column', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-single')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->draggableColumns();

    expect($builder->hasDraggableColumns())->toBeFalse();

    $builder->column(TextColumn::make('slug'));

    expect($builder->hasDraggableColumns())->toBeTrue();
});

test('dragging columns is disabled when the config has no value for it', function () {
    config(['datatable' => Arr::except(config('datatable'), 'draggable_columns')]);

    $builder = DataTableBuilder::make(key: 'columns-draggable-fallback')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasDraggableColumns())->toBeFalse();
});

test('dragging columns default comes from config', function () {
    config(['datatable.draggable_columns' => true]);

    $builder = DataTableBuilder::make(key: 'columns-draggable-config')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasDraggableColumns())->toBeTrue();
});

test('resizing columns can be disabled through config', function () {
    config(['datatable.resizable_columns' => false]);

    $builder = DataTableBuilder::make(key: 'columns-resizable-off')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasResizableColumns())->toBeFalse();
});

test('resizing columns can be enabled and disabled again', function () {
    $builder = DataTableBuilder::make(key: 'columns-resizable-toggle')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->resizableColumns();

    expect($builder->hasResizableColumns())->toBeTrue();

    expect($builder->resizableColumns(false)->hasResizableColumns())->toBeFalse();
});

test('resizing columns needs at least one column but not more', function () {
    $builder = DataTableBuilder::make(key: 'columns-resizable-count')
        ->for(Post::class)
        ->resizableColumns();

    expect($builder->hasResizableColumns())->toBeFalse();

    $builder->column(TextColumn::make('title'));

    expect($builder->hasResizableColumns())->toBeTrue();
});

test('resizing columns default comes from config', function () {
    config(['datatable.resizable_columns' => true]);

    $builder = DataTableBuilder::make(key: 'columns-resizable-config')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    expect($builder->hasResizableColumns())->toBeTrue();
});

test('the cap on the minimum width comes from config', function () {
    $builder = DataTableBuilder::make(key: 'columns-max-min-default')->for(Post::class);

    expect($builder->getColumnMinWidthCap())->toBe(400);

    config(['datatable.column_min_width_cap' => 250]);

    expect(DataTableBuilder::make(key: 'columns-max-min-config')->getColumnMinWidthCap())->toBe(250);

    config(['datatable.column_min_width_cap' => null]);

    expect(DataTableBuilder::make(key: 'columns-max-min-null')->getColumnMinWidthCap())->toBeNull();
});

test('the cap on the minimum width falls back to 400 when the config has no value for it', function () {
    config(['datatable' => Arr::except(config('datatable'), 'column_min_width_cap')]);

    expect(DataTableBuilder::make(key: 'columns-max-min-fallback')->getColumnMinWidthCap())->toBe(400);
});

test('the cap on the minimum width can be set per table and survives enabling resizing again', function () {
    $builder = DataTableBuilder::make(key: 'columns-max-min-table')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->columnMinWidthCap(300);

    expect($builder->getColumnMinWidthCap())->toBe(300);

    expect($builder->resizableColumns()->getColumnMinWidthCap())->toBe(300);
});

test('a cap of zero or less removes the ceiling and a small one stops at the narrowest width', function () {
    $builder = DataTableBuilder::make(key: 'columns-max-min-edges');

    expect($builder->columnMinWidthCap(0)->getColumnMinWidthCap())->toBeNull();
    expect($builder->columnMinWidthCap(-5)->getColumnMinWidthCap())->toBeNull();
    expect($builder->columnMinWidthCap(null)->getColumnMinWidthCap())->toBeNull();
    expect($builder->columnMinWidthCap(10)->getColumnMinWidthCap())->toBe(80);
    expect($builder::COLUMN_MIN_WIDTH)->toBe(80);
});

test('a column can opt out of dragging when the table allows it', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-opt-out')
        ->for(Post::class)
        ->column($title = TextColumn::make('title')->draggable(false))
        ->column($slug = TextColumn::make('slug'))
        ->column(TextColumn::make('is_admin'))
        ->draggableColumns();

    expect($builder->isColumnDraggable($title))->toBeFalse();
    expect($builder->isColumnDraggable($slug))->toBeTrue();
    expect($builder->draggableColumnNames())->toBe(['slug', 'is_admin']);
    expect($builder->hasDraggableColumns())->toBeTrue();
});

test('a column can opt in to dragging when the table does not allow it', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-opt-in')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->draggable())
        ->column(TextColumn::make('is_admin')->draggable())
        ->draggableColumns(false);

    expect($builder->draggableColumnNames())->toBe(['slug', 'is_admin']);
    expect($builder->hasDraggableColumns())->toBeTrue();
});

test('dragging needs at least two columns that can be dragged', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-two')
        ->for(Post::class)
        ->column(TextColumn::make('title')->draggable(false))
        ->column(TextColumn::make('slug'))
        ->column(TextColumn::make('is_admin')->draggable(false))
        ->draggableColumns();

    expect($builder->hasDraggableColumns())->toBeFalse();

    $builder->column(TextColumn::make('created_at'));

    expect($builder->hasDraggableColumns())->toBeTrue();
});

test('dragging is off when every column opts out', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-all-out')
        ->for(Post::class)
        ->column(TextColumn::make('title')->draggable(false))
        ->column(TextColumn::make('slug')->draggable(false))
        ->draggableColumns();

    expect($builder->hasDraggableColumns())->toBeFalse();
    expect($builder->draggableColumnNames())->toBe([]);
});

test('a column can opt out of resizing when the table allows it', function () {
    $builder = DataTableBuilder::make(key: 'columns-resizable-opt-out')
        ->for(Post::class)
        ->column($title = TextColumn::make('title')->resizable(false))
        ->column($slug = TextColumn::make('slug'))
        ->resizableColumns();

    expect($builder->isColumnResizable($title))->toBeFalse();
    expect($builder->isColumnResizable($slug))->toBeTrue();
    expect($builder->resizableColumnNames())->toBe(['slug']);
    expect($builder->hasResizableColumns())->toBeTrue();
});

test('a single column can opt in to resizing when the table does not allow it', function () {
    $builder = DataTableBuilder::make(key: 'columns-resizable-opt-in')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->resizable())
        ->resizableColumns(false);

    expect($builder->resizableColumnNames())->toBe(['slug']);
    expect($builder->hasResizableColumns())->toBeTrue();
});

test('resizing is off when every column opts out', function () {
    $builder = DataTableBuilder::make(key: 'columns-resizable-all-out')
        ->for(Post::class)
        ->column(TextColumn::make('title')->resizable(false))
        ->column(TextColumn::make('slug')->resizable(false))
        ->resizableColumns();

    expect($builder->hasResizableColumns())->toBeFalse();
    expect($builder->resizableColumnNames())->toBe([]);
});

test('a sticky column is left out of the columns that can be dragged', function () {
    $builder = DataTableBuilder::make(key: 'columns-draggable-sticky')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sticky()->draggable())
        ->column(TextColumn::make('slug'))
        ->column(TextColumn::make('is_admin'))
        ->draggableColumns();

    expect($builder->draggableColumnNames())->toBe(['slug', 'is_admin']);
});

test('a cell written by hand gets the same attributes as tallkit gives its cells', function () {
    $builder = DataTableBuilder::make(key: 'columns-cell-key')
        ->for(Post::class)
        ->column($title = TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->toggleableColumns(false);

    expect($builder->columnCellAttributes($title))->toBe($this->tallKitColumnAttributes('title'));
});

test('a cell written by hand follows the visibility of its column when columns can be toggled', function () {
    $builder = DataTableBuilder::make(key: 'columns-cell-toggle')
        ->for(Post::class)
        ->column($title = TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->toggleableColumns();

    expect($builder->columnCellAttributes($title))->toBe($this->tallKitColumnAttributes('title', toggleable: true));
});

test('a cell written by hand starts hidden when its column does', function () {
    $builder = DataTableBuilder::make(key: 'columns-cell-hidden')
        ->for(Post::class)
        ->column($title = TextColumn::make('title')->hidden())
        ->column(TextColumn::make('slug'))
        ->toggleableColumns(false);

    expect($builder->columnCellAttributes($title))->toBe($this->tallKitColumnAttributes('title', hidden: true));
});

test('a cell written by hand passes sticky left for a sticky column', function () {
    $builder = DataTableBuilder::make(key: 'columns-cell-sticky')
        ->for(Post::class)
        ->column($title = TextColumn::make('user.full_name')->sticky())
        ->column(TextColumn::make('slug'))
        ->toggleableColumns(false);

    expect($builder->columnCellAttributes($title))->toBe($this->tallKitColumnAttributes('user.full_name', sticky: 'left'));
});

test('a table lets the user pin columns only when it is told to', function () {
    $builder = DataTableBuilder::make(key: 'columns-pinnable')
        ->for(Post::class)
        ->column($title = TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder->hasPinnableColumns())->toBeFalse();
    expect($builder->isColumnPinnable($title))->toBeFalse();

    $builder->pinnableColumns();

    expect($builder->hasPinnableColumns())->toBeTrue();
    expect($builder->isColumnPinnable($title))->toBeTrue();
    expect($builder->pinnableColumnNames())->toBe(['title', 'slug']);
    expect($builder->pinnableColumns(false)->hasPinnableColumns())->toBeFalse();
});

test('pinning is off by default and comes from config', function () {
    $builder = fn (string $key) => DataTableBuilder::make(key: $key)
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));

    expect($builder('pinnable-default')->hasPinnableColumns())->toBeFalse();

    config(['datatable.pinnable_columns' => true]);

    expect($builder('pinnable-config')->hasPinnableColumns())->toBeTrue();
});

test('a column can opt out of pinning when the table allows it or opt in when it does not', function () {
    $out = DataTableBuilder::make(key: 'columns-pinnable-out')
        ->for(Post::class)
        ->column(TextColumn::make('title')->pinnable(false))
        ->column(TextColumn::make('slug'))
        ->pinnableColumns();

    expect($out->pinnableColumnNames())->toBe(['slug']);

    $in = DataTableBuilder::make(key: 'columns-pinnable-in')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->pinnable());

    expect($in->pinnableColumnNames())->toBe(['slug']);
    expect($in->hasPinnableColumns())->toBeTrue();
});

test('a column that starts pinned can be dragged when the user can unpin it', function () {
    $builder = DataTableBuilder::make(key: 'columns-pinnable-drag')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sticky())
        ->column(TextColumn::make('slug'))
        ->column(TextColumn::make('is_admin')->sticky()->pinnable(false))
        ->draggableColumns();

    expect($builder->draggableColumnNames())->toBe(['slug']);

    $builder->pinnableColumns();

    expect($builder->draggableColumnNames())->toBe(['title', 'slug']);
});

test('a cell written by hand follows the pin of a column the user can pin', function () {
    $builder = DataTableBuilder::make(key: 'columns-cell-pinnable')
        ->for(Post::class)
        ->column($title = TextColumn::make('title'))
        ->column($slug = TextColumn::make('slug')->sticky())
        ->toggleableColumns(false)
        ->pinnableColumns();

    expect($builder->columnCellAttributes($title))->toBe($this->tallKitColumnAttributes('title', pinnable: true));
    expect($builder->columnCellAttributes($slug))->toBe($this->tallKitColumnAttributes('slug', sticky: 'left', pinnable: true));
});

test('column adds several columns in order, refusing a repeated name among them', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->column(TextColumn::make('title'), TextColumn::make('slug'))
        ->column();

    expect(array_map(fn ($column) => $column->getName(), $builder->getColumns()))->toBe(['title', 'slug']);

    expect(fn () => $builder->column(TextColumn::make('body'), TextColumn::make('title')))->toThrow(LogicException::class);
});
