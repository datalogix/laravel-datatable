<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;

class InteractsWithColumnsTest extends TestCase
{
    public function test_has_columns_is_false_by_default_and_true_once_one_is_registered(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-none')->for(Post::class);

        $this->assertFalse($builder->hasColumns());

        $builder->column(TextColumn::make('title'));

        $this->assertTrue($builder->hasColumns());
    }

    public function test_colspan_counts_only_the_registered_columns_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-colspan-base')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertSame(2, $builder->colspan());
    }

    public function test_colspan_adds_one_column_when_actions_are_present(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-colspan-actions')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->action(Action::show());

        $this->assertSame(2, $builder->colspan());
    }

    public function test_colspan_adds_one_column_when_bulk_actions_are_present(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-colspan-bulk')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::delete());

        $this->assertSame(2, $builder->colspan());
    }

    public function test_colspan_adds_one_column_when_row_expansion_is_present(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-colspan-expandable')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->expandable(fn ($row) => 'expanded');

        $this->assertSame(2, $builder->colspan());
    }

    public function test_colspan_accumulates_all_extra_columns_together(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-colspan-all')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->action(Action::show())
            ->bulkAction(BulkAction::delete())
            ->expandable(fn ($row) => 'expanded');

        $this->assertSame(5, $builder->colspan());
    }

    public function test_columns_returns_all_registered_columns_in_order(): void
    {
        $title = TextColumn::make('title');
        $slug = TextColumn::make('slug');

        $builder = DataTableBuilder::make(key: 'columns-order')
            ->for(Post::class)
            ->column($title)
            ->column($slug);

        $this->assertSame([$title, $slug], $builder->columns());
    }

    public function test_default_column_visibility_marks_every_column_visible_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-visible-default')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertSame(['title' => true, 'slug' => true], $builder->defaultColumnVisibility());
    }

    public function test_default_column_visibility_marks_columns_flagged_hidden_as_not_visible(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-visible-hidden')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hide());

        $this->assertSame(['title' => true, 'slug' => false], $builder->defaultColumnVisibility());
    }

    public function test_the_column_toggle_is_disabled_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-toggle-default')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnToggle());
    }

    public function test_an_enabled_column_toggle_still_needs_more_than_one_column(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-toggle-single')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->columnToggle();

        $this->assertFalse($builder->hasColumnToggle());

        $builder->column(TextColumn::make('slug'));

        $this->assertTrue($builder->hasColumnToggle());
    }

    public function test_the_column_toggle_can_be_disabled_and_re_enabled(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-toggle-off')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->columnToggle(false);

        $this->assertFalse($builder->hasColumnToggle());

        $this->assertTrue($builder->columnToggle()->hasColumnToggle());
    }

    public function test_the_column_toggle_default_comes_from_config(): void
    {
        config(['datatable.column_toggle' => false]);

        $builder = DataTableBuilder::make(key: 'columns-toggle-config')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnToggle());
    }

    public function test_dragging_columns_can_be_disabled_through_config(): void
    {
        config(['datatable.column_draggable' => false]);

        $builder = DataTableBuilder::make(key: 'columns-draggable-default')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnDraggable());
    }

    public function test_dragging_columns_can_be_enabled_and_disabled_again(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-toggle')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->columnDraggable();

        $this->assertTrue($builder->hasColumnDraggable());

        $this->assertFalse($builder->columnDraggable(false)->hasColumnDraggable());
    }

    public function test_dragging_columns_needs_more_than_one_column(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-single')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->columnDraggable();

        $this->assertFalse($builder->hasColumnDraggable());

        $builder->column(TextColumn::make('slug'));

        $this->assertTrue($builder->hasColumnDraggable());
    }

    public function test_dragging_columns_is_disabled_when_the_config_has_no_value_for_it(): void
    {
        config(['datatable' => Arr::except(config('datatable'), 'column_draggable')]);

        $builder = DataTableBuilder::make(key: 'columns-draggable-fallback')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnDraggable());
    }

    public function test_dragging_columns_default_comes_from_config(): void
    {
        config(['datatable.column_draggable' => true]);

        $builder = DataTableBuilder::make(key: 'columns-draggable-config')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertTrue($builder->hasColumnDraggable());
    }

    public function test_default_column_order_follows_the_declared_columns_including_hidden_ones(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-order')
            ->for(Post::class)
            ->column(TextColumn::make('slug')->hide())
            ->column(TextColumn::make('title'));

        $this->assertSame(['slug', 'title'], $builder->defaultColumnOrder());
    }

    public function test_resizing_columns_can_be_disabled_through_config(): void
    {
        config(['datatable.column_resizable' => false]);

        $builder = DataTableBuilder::make(key: 'columns-resizable-off')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnResizable());
    }

    public function test_resizing_columns_can_be_enabled_and_disabled_again(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-resizable-toggle')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->columnResizable();

        $this->assertTrue($builder->hasColumnResizable());

        $this->assertFalse($builder->columnResizable(false)->hasColumnResizable());
    }

    public function test_resizing_columns_needs_at_least_one_column_but_not_more(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-resizable-count')
            ->for(Post::class)
            ->columnResizable();

        $this->assertFalse($builder->hasColumnResizable());

        $builder->column(TextColumn::make('title'));

        $this->assertTrue($builder->hasColumnResizable());
    }

    public function test_resizing_columns_default_comes_from_config(): void
    {
        config(['datatable.column_resizable' => true]);

        $builder = DataTableBuilder::make(key: 'columns-resizable-config')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $this->assertTrue($builder->hasColumnResizable());
    }

    public function test_the_cap_on_the_minimum_width_comes_from_config(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-max-min-default')->for(Post::class);

        $this->assertSame(400, $builder->getColumnMaxMinWidth());

        config(['datatable.column_max_min_width' => 250]);

        $this->assertSame(250, DataTableBuilder::make(key: 'columns-max-min-config')->getColumnMaxMinWidth());

        config(['datatable.column_max_min_width' => null]);

        $this->assertNull(DataTableBuilder::make(key: 'columns-max-min-null')->getColumnMaxMinWidth());
    }

    public function test_the_cap_on_the_minimum_width_falls_back_to_400_when_the_config_has_no_value_for_it(): void
    {
        config(['datatable' => Arr::except(config('datatable'), 'column_max_min_width')]);

        $this->assertSame(400, DataTableBuilder::make(key: 'columns-max-min-fallback')->getColumnMaxMinWidth());
    }

    public function test_the_cap_on_the_minimum_width_can_be_set_per_table_and_survives_enabling_resizing_again(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-max-min-table')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->columnResizable(maxMinWidth: 300);

        $this->assertSame(300, $builder->getColumnMaxMinWidth());

        $this->assertSame(300, $builder->columnResizable()->getColumnMaxMinWidth());
    }

    public function test_a_cap_of_zero_or_less_removes_the_ceiling_and_a_small_one_stops_at_the_narrowest_width(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-max-min-edges');

        $this->assertNull($builder->columnMaxMinWidth(0)->getColumnMaxMinWidth());
        $this->assertNull($builder->columnMaxMinWidth(-5)->getColumnMaxMinWidth());
        $this->assertNull($builder->columnMaxMinWidth(null)->getColumnMaxMinWidth());
        $this->assertSame(80, $builder->columnMaxMinWidth(10)->getColumnMaxMinWidth());
        $this->assertSame(80, $builder::COLUMN_MIN_WIDTH);
    }

    public function test_fixed_columns_count_only_the_actions_bulk_and_expand_columns(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-fixed-count')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertSame(0, $builder->fixedColumnsCount());

        $builder->action(Action::show())
            ->bulkAction(BulkAction::delete())
            ->expandable(fn ($row) => 'expanded');

        $this->assertSame(3, $builder->fixedColumnsCount());
        $this->assertSame(5, $builder->colspan());
    }

    public function test_a_column_can_opt_out_of_dragging_when_the_table_allows_it(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-opt-out')
            ->for(Post::class)
            ->column($title = TextColumn::make('title')->draggable(false))
            ->column($slug = TextColumn::make('slug'))
            ->column(TextColumn::make('is_admin'))
            ->columnDraggable();

        $this->assertFalse($builder->isColumnDraggable($title));
        $this->assertTrue($builder->isColumnDraggable($slug));
        $this->assertSame(['slug', 'is_admin'], $builder->draggableColumnNames());
        $this->assertTrue($builder->hasColumnDraggable());
    }

    public function test_a_column_can_opt_in_to_dragging_when_the_table_does_not_allow_it(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-opt-in')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->draggable())
            ->column(TextColumn::make('is_admin')->draggable())
            ->columnDraggable(false);

        $this->assertSame(['slug', 'is_admin'], $builder->draggableColumnNames());
        $this->assertTrue($builder->hasColumnDraggable());
    }

    public function test_dragging_needs_at_least_two_columns_that_can_be_dragged(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-two')
            ->for(Post::class)
            ->column(TextColumn::make('title')->draggable(false))
            ->column(TextColumn::make('slug'))
            ->column(TextColumn::make('is_admin')->draggable(false))
            ->columnDraggable();

        $this->assertFalse($builder->hasColumnDraggable());

        $builder->column(TextColumn::make('created_at'));

        $this->assertTrue($builder->hasColumnDraggable());
    }

    public function test_dragging_is_off_when_every_column_opts_out(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-all-out')
            ->for(Post::class)
            ->column(TextColumn::make('title')->draggable(false))
            ->column(TextColumn::make('slug')->draggable(false))
            ->columnDraggable();

        $this->assertFalse($builder->hasColumnDraggable());
        $this->assertSame([], $builder->draggableColumnNames());
    }

    public function test_a_column_can_opt_out_of_resizing_when_the_table_allows_it(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-resizable-opt-out')
            ->for(Post::class)
            ->column($title = TextColumn::make('title')->resizable(false))
            ->column($slug = TextColumn::make('slug'))
            ->columnResizable();

        $this->assertFalse($builder->isColumnResizable($title));
        $this->assertTrue($builder->isColumnResizable($slug));
        $this->assertSame(['slug'], $builder->resizableColumnNames());
        $this->assertTrue($builder->hasColumnResizable());
    }

    public function test_a_single_column_can_opt_in_to_resizing_when_the_table_does_not_allow_it(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-resizable-opt-in')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->resizable())
            ->columnResizable(false);

        $this->assertSame(['slug'], $builder->resizableColumnNames());
        $this->assertTrue($builder->hasColumnResizable());
    }

    public function test_resizing_is_off_when_every_column_opts_out(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-resizable-all-out')
            ->for(Post::class)
            ->column(TextColumn::make('title')->resizable(false))
            ->column(TextColumn::make('slug')->resizable(false))
            ->columnResizable();

        $this->assertFalse($builder->hasColumnResizable());
        $this->assertSame([], $builder->resizableColumnNames());
    }

    public function test_a_sticky_column_is_left_out_of_the_columns_that_can_be_dragged(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-draggable-sticky')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sticky()->draggable())
            ->column(TextColumn::make('slug'))
            ->column(TextColumn::make('is_admin'))
            ->columnDraggable();

        $this->assertSame(['slug', 'is_admin'], $builder->draggableColumnNames());
    }

    public function test_a_cell_written_by_hand_is_tied_to_its_column_by_its_key(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-cell-key')
            ->for(Post::class)
            ->column($title = TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->columnToggle(false);

        $this->assertSame(['data-column-key' => 'title'], $builder->columnCellAttributes($title));
    }

    public function test_a_cell_written_by_hand_follows_the_visibility_of_its_column_when_columns_can_be_toggled(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-cell-toggle')
            ->for(Post::class)
            ->column($title = TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->columnToggle();

        $this->assertSame([
            'data-column-key' => 'title',
            'x-bind:hidden' => 'isColumnHidden('.Js::from('title').')',
        ], $builder->columnCellAttributes($title));
    }

    public function test_a_cell_written_by_hand_starts_hidden_when_its_column_does(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-cell-hidden')
            ->for(Post::class)
            ->column($title = TextColumn::make('title')->hide())
            ->column(TextColumn::make('slug'))
            ->columnToggle(false);

        $this->assertSame([
            'data-column-key' => 'title',
            'hidden' => true,
            'data-column-hidden' => true,
        ], $builder->columnCellAttributes($title));
    }

    public function test_a_cell_written_by_hand_is_pinned_at_the_offset_named_after_its_column(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-cell-sticky')
            ->for(Post::class)
            ->column($title = TextColumn::make('user.full_name')->sticky())
            ->column(TextColumn::make('slug'))
            ->columnToggle(false);

        $this->assertSame([
            'data-column-key' => 'user.full_name',
            'data-column-sticky' => 'left',
            'data-column-pinned' => true,
            'style' => 'left: var(--tk-column-left-user-full_name, 0px)',
        ], $builder->columnCellAttributes($title));
    }

    public function test_a_table_lets_the_user_pin_columns_only_when_it_is_told_to(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-pinnable')
            ->for(Post::class)
            ->column($title = TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder->hasColumnPinnable());
        $this->assertFalse($builder->isColumnPinnable($title));

        $builder->columnPinnable();

        $this->assertTrue($builder->hasColumnPinnable());
        $this->assertTrue($builder->isColumnPinnable($title));
        $this->assertSame(['title', 'slug'], $builder->pinnableColumnNames());
        $this->assertFalse($builder->columnPinnable(false)->hasColumnPinnable());
    }

    public function test_pinning_is_off_by_default_and_comes_from_config(): void
    {
        $builder = fn (string $key) => DataTableBuilder::make(key: $key)
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));

        $this->assertFalse($builder('pinnable-default')->hasColumnPinnable());

        config(['datatable.column_pinnable' => true]);

        $this->assertTrue($builder('pinnable-config')->hasColumnPinnable());
    }

    public function test_a_column_can_opt_out_of_pinning_when_the_table_allows_it_or_opt_in_when_it_does_not(): void
    {
        $out = DataTableBuilder::make(key: 'columns-pinnable-out')
            ->for(Post::class)
            ->column(TextColumn::make('title')->pinnable(false))
            ->column(TextColumn::make('slug'))
            ->columnPinnable();

        $this->assertSame(['slug'], $out->pinnableColumnNames());

        $in = DataTableBuilder::make(key: 'columns-pinnable-in')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->pinnable());

        $this->assertSame(['slug'], $in->pinnableColumnNames());
        $this->assertTrue($in->hasColumnPinnable());
    }

    public function test_a_column_that_starts_pinned_can_be_dragged_when_the_user_can_unpin_it(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-pinnable-drag')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sticky())
            ->column(TextColumn::make('slug'))
            ->column(TextColumn::make('is_admin')->sticky()->pinnable(false))
            ->columnDraggable();

        $this->assertSame(['slug'], $builder->draggableColumnNames());

        $builder->columnPinnable();

        $this->assertSame(['title', 'slug'], $builder->draggableColumnNames());
    }

    public function test_a_cell_written_by_hand_follows_the_pin_of_a_column_the_user_can_pin(): void
    {
        $builder = DataTableBuilder::make(key: 'columns-cell-pinnable')
            ->for(Post::class)
            ->column($title = TextColumn::make('title'))
            ->column($slug = TextColumn::make('slug')->sticky())
            ->columnToggle(false)
            ->columnPinnable();

        $this->assertSame([
            'data-column-key' => 'title',
            'x-bind:data-column-pinned' => 'isColumnPinned('.Js::from('title').')',
            'style' => 'left: var(--tk-column-left-title, 0px)',
        ], $builder->columnCellAttributes($title));

        $this->assertSame([
            'data-column-key' => 'slug',
            'data-column-sticky' => 'left',
            'data-column-pinned' => true,
            'x-bind:data-column-pinned' => 'isColumnPinned('.Js::from('slug').')',
            'style' => 'left: var(--tk-column-left-slug, 0px)',
        ], $builder->columnCellAttributes($slug));
    }
}
