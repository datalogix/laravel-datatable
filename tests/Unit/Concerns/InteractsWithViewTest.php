<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;
use ReflectionProperty;

class InteractsWithViewTest extends TestCase
{
    public function test_resolve_view_derives_a_view_name_from_the_class_convention(): void
    {
        // BooleanColumn::defaultView() returns resolveView(), which make()
        // sets eagerly, so resolveView()'s convention (namespace::group.name)
        // must resolve to the real "datalogix::columns.boolean" view for
        // this to render at all.
        $html = BooleanColumn::make('is_admin')->build((object) ['is_admin' => true]);

        $this->assertStringContainsString('name="check"', $html);
    }

    public function test_an_explicit_view_call_overrides_the_convention_resolution(): void
    {
        // TextColumn never calls resolveView() on its own; setting an
        // explicit view() short-circuits Column::build() into makeView()
        // using that view instead of the convention-derived one.
        $column = TextColumn::make('title')->view('fixtures::simple-view');

        $html = $column->build((object) ['title' => 'Hello']);

        $this->assertSame('<p>Expanded Hello</p>', trim($html));
    }

    public function test_resolve_view_data_merges_array_data_over_the_base_data(): void
    {
        $column = TextColumn::make('title')->view('fixtures::simple-view', [
            'row' => (object) ['title' => 'Overridden'],
        ]);

        // Column::build() passes ['value' => ..., 'row' => $row, 'column' => $this]
        // as the base data; resolveViewData() array_merge()s the extra data
        // on top, so the extra "row" here must win over the row argument.
        $html = $column->build((object) ['title' => 'Original']);

        $this->assertSame('<p>Expanded Overridden</p>', trim($html));
    }

    public function test_resolve_view_data_accepts_a_closure_called_with_the_base_data(): void
    {
        $received = null;

        $column = TextColumn::make('title')->view('fixtures::simple-view', function ($value, $row, $column) use (&$received) {
            $received = [$value, $row, $column];

            return ['row' => (object) ['title' => 'FromClosure']];
        });

        $html = $column->build((object) ['title' => 'Original']);

        $this->assertSame('<p>Expanded FromClosure</p>', trim($html));
        $this->assertSame('Original', $received[0]);
        $this->assertSame($column, $received[2]);
    }

    public function test_a_subclass_of_a_built_in_filter_keeps_its_parents_view(): void
    {
        $filter = ViewResolutionCustomInputFilter::make(name: 'title');

        $html = $filter->render(DataTableState::fromArray([]), null)->render();

        $this->assertSame('datatable::filters.input', $filter->render(DataTableState::fromArray([]), null)->name());
        $this->assertStringContainsString('dataTableStates.filters.title', $html);
    }

    public function test_a_subclass_of_a_built_in_column_keeps_its_parents_view(): void
    {
        $column = ViewResolutionCustomBadgeColumn::make('status');

        $this->assertSame('datatable::columns.badge', (new ReflectionProperty($column, 'view'))->getValue($column));
    }

    public function test_a_subclass_of_a_subclass_still_finds_the_built_in_view(): void
    {
        $column = ViewResolutionDeeperBadgeColumn::make('status');

        $this->assertSame('datatable::columns.badge', (new ReflectionProperty($column, 'view'))->getValue($column));
    }

    public function test_a_class_extending_only_the_abstract_base_has_no_view_to_fall_back_to(): void
    {
        $filter = ViewResolutionBareFilter::make(name: 'name');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to resolve a view for ['.ViewResolutionBareFilter::class.'] automatically');

        $filter->render(DataTableState::fromArray([]), null);
    }

    public function test_a_variadic_view_data_closure_gets_every_remaining_variable(): void
    {
        $received = null;

        $column = TextColumn::make('title')->view('fixtures::simple-view', function ($value, ...$rest) use (&$received) {
            $received = [$value, $rest];

            return [];
        });

        $row = (object) ['title' => 'Original'];

        $this->assertSame('<p>Expanded Original</p>', trim($column->build($row)));
        $this->assertSame(['Original', [$row, $column]], $received);
    }
}

class ViewResolutionCustomInputFilter extends InputFilter {}

class ViewResolutionBareFilter extends Filter {}

class ViewResolutionCustomBadgeColumn extends BadgeColumn {}

class ViewResolutionDeeperBadgeColumn extends ViewResolutionCustomBadgeColumn {}
