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

uses(TestCase::class);

test('resolve view derives a view name from the class convention', function () {
    // BooleanColumn::defaultView() returns resolveView(), which make() sets eagerly: the convention
    // (namespace::group.name) must name the real "datatable::columns.boolean" view for it to render.
    $column = BooleanColumn::make('is_admin');

    expect((new ReflectionProperty($column, 'view'))->getValue($column))->toBe('datatable::columns.boolean');
    $this->assertStringContainsString('<tk:icon', $column->build((object) ['is_admin' => true]));
});

test('an explicit view call overrides the convention resolution', function () {
    // TextColumn never calls resolveView() on its own; setting an
    // explicit view() short-circuits Column::build() into makeView()
    // using that view instead of the convention-derived one.
    $column = TextColumn::make('title')->view('fixtures::simple-view');

    $html = $column->build((object) ['title' => 'Hello']);

    expect(trim($html))->toBe('<p>Expanded Hello</p>');
});

test('resolve view data merges array data over the base data', function () {
    $column = TextColumn::make('title')->view('fixtures::simple-view', [
        'row' => (object) ['title' => 'Overridden'],
    ]);

    // Column::build() passes ['value' => ..., 'row' => $row, 'column' => $this]
    // as the base data; resolveViewData() array_merge()s the extra data
    // on top, so the extra "row" here must win over the row argument.
    $html = $column->build((object) ['title' => 'Original']);

    expect(trim($html))->toBe('<p>Expanded Overridden</p>');
});

test('resolve view data accepts a closure called with the base data', function () {
    $received = null;

    $column = TextColumn::make('title')->view('fixtures::simple-view', function ($value, $row, $column) use (&$received) {
        $received = [$value, $row, $column];

        return ['row' => (object) ['title' => 'FromClosure']];
    });

    $html = $column->build((object) ['title' => 'Original']);

    expect(trim($html))->toBe('<p>Expanded FromClosure</p>');
    expect($received[0])->toBe('Original');
    expect($received[2])->toBe($column);
});

test('a view data closure parameter named after a variable gets that variable', function () {
    $received = null;
    $row = (object) ['title' => 'Original'];

    // $row is the second variable, but the name wins over the position.
    TextColumn::make('title')->view('fixtures::simple-view', function ($row) use (&$received) {
        $received = $row;

        return [];
    })->build($row);

    expect($received)->toBe($row);
});

test('a subclass of a built in filter keeps its parents view', function () {
    $filter = ViewResolutionCustomInputFilter::make(name: 'title');

    $view = $filter->render(DataTableState::fromArray([]), null);

    expect($view->getName())->toBe('datatable::filters.input');
    $this->assertStringContainsString('dataTableStates.filters.title', $view->render());
});

test('a subclass of a subclass still finds the built in view', function () {
    $column = ViewResolutionDeeperBadgeColumn::make('status');

    expect((new ReflectionProperty($column, 'view'))->getValue($column))->toBe('datatable::columns.badge');
});

test('a class extending only the abstract base has no view to fall back to', function () {
    $filter = ViewResolutionBareFilter::make(name: 'name');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Unable to resolve a view for ['.ViewResolutionBareFilter::class.'] automatically');

    $filter->render(DataTableState::fromArray([]), null);
});

test('a variadic view data closure gets every remaining variable', function () {
    $received = null;

    $column = TextColumn::make('title')->view('fixtures::simple-view', function ($value, ...$rest) use (&$received) {
        $received = [$value, $rest];

        return [];
    });

    $row = (object) ['title' => 'Original'];

    expect(trim($column->build($row)))->toBe('<p>Expanded Original</p>');
    expect($received)->toBe(['Original', [$row, $column, 'Original']]);
});

class ViewResolutionCustomInputFilter extends InputFilter {}

class ViewResolutionBareFilter extends Filter {}

class ViewResolutionCustomBadgeColumn extends BadgeColumn {}

class ViewResolutionDeeperBadgeColumn extends ViewResolutionCustomBadgeColumn {}
