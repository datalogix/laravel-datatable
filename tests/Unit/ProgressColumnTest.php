<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ProgressColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\HtmlString;

uses(TestCase::class, RendersTallKitStubs::class);

test('percent returns zero for a blank value', function () {
    $column = ProgressColumn::make('completion');

    expect($column->getPercent(null))->toBe(0.0);
    expect($column->getPercent(''))->toBe(0.0);
});

test('percent computes the share of the default max of 100', function () {
    $column = ProgressColumn::make('completion');

    expect($column->getPercent(42))->toBe(42.0);
});

test('percent uses a custom max', function () {
    $column = ProgressColumn::make('completion')->max(50);

    expect($column->getPercent(20))->toBe(40.0);
});

test('a max of zero or less is one', function () {
    expect(ProgressColumn::make('completion')->max(0)->getPercent(1))->toBe(100.0);
    expect(ProgressColumn::make('completion')->max(-5)->getPercent(0.5))->toBe(50.0);
});

test('percent clamps between zero and a hundred', function () {
    $column = ProgressColumn::make('completion');

    expect($column->getPercent(150))->toBe(100.0);
    expect($column->getPercent(-10))->toBe(0.0);
});

test('color and thresholds round trip', function () {
    $column = ProgressColumn::make('completion');

    expect([$column->getColor(), $column->getThresholds()])->toBe([null, null]);

    $column->color('blue')->thresholds([80 => 'amber', 100 => 'red']);

    expect([$column->getColor(), $column->getThresholds()])->toBe(['blue', [80 => 'amber', 100 => 'red']]);
});

test('build renders the computed percent in its color', function () {
    $html = ProgressColumn::make('completion')->color('green')->build(['completion' => 25]);

    $this->assertStringContainsString('tk:progress', $html);
    $this->assertStringContainsString('value="25"', $html);
    $this->assertStringContainsString('color="green"', $html);
    $this->assertStringNotContainsString('variant=', $html);
    $this->assertStringContainsString('label="Completion"', $html);
});

test('the accent color is tallkit variant', function () {
    $html = ProgressColumn::make('completion')->color('accent')->build(['completion' => 25]);

    $this->assertStringContainsString('variant="accent"', $html);
    $this->assertStringNotContainsString('color=', $html);
});

test('build renders nothing for a blank value but an empty bar for zero', function () {
    $column = ProgressColumn::make('completion');

    expect(trim($column->build(['completion' => null])))->toBe('');
    expect(trim($column->build(['completion' => ''])))->toBe('');
    $this->assertStringContainsString('value="0"', $column->build(['completion' => 0]));
});

test('build reads the number out of markup format using gives', function () {
    $column = ProgressColumn::make('completion')->formatUsing(fn ($value) => new HtmlString("<b>{$value}</b>"));

    expect($column->getPercent(new HtmlString('<b>40</b>')))->toBe(40.0);
    $this->assertStringContainsString('value="40"', $column->build(['completion' => 40]));
});

test('get max reads the max, one at least', function () {
    expect(ProgressColumn::make('completion')->getMax())->toBe(100.0)
        ->and(ProgressColumn::make('completion')->max(200)->getMax())->toBe(200.0)
        ->and(ProgressColumn::make('completion')->max(0)->getMax())->toBe(1.0);
});
