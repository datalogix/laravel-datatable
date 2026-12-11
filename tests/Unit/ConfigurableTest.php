<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    DataTableBuilder::flushConfigurations();
    Column::flushConfigurations();
});

test('configure using sets a default for every table made after it, which the table itself still overrides', function () {
    DataTableBuilder::configureUsing(fn (DataTableBuilder $table) => $table->perPage(25));

    expect(DataTableBuilder::make(key: 'configured')->getPerPage())->toBe(25)
        ->and(DataTableBuilder::make(key: 'overridden')->perPage(50)->getPerPage())->toBe(50);
});

test('a column class configured runs for its own columns and its subclasses, a parent one for every column', function () {
    $calls = [];
    Column::configureUsing(function (Column $column) use (&$calls) {
        $calls[] = 'column:'.$column->getName();
    });
    TextColumn::configureUsing(function (TextColumn $column) use (&$calls) {
        $calls[] = 'text:'.$column->getName();
        $column->sortable();
    });

    $title = TextColumn::make('title');
    $date = DateColumn::make('created_at');

    expect($calls)->toBe(['column:title', 'text:title', 'column:created_at'])
        ->and($title->isSortable())->toBeTrue()
        ->and($date->isSortable())->toBeFalse();
});

test('flush configurations forgets every callback', function () {
    TextColumn::configureUsing(fn (TextColumn $column) => $column->sortable());
    Column::flushConfigurations();

    expect(TextColumn::make('title')->isSortable())->toBeFalse();
});
