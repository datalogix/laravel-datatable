<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\HtmlString;

uses(TestCase::class, RendersTallKitStubs::class);

test('max defaults to five', function () {
    $column = RatingColumn::make('score');

    expect($column->getMax())->toBe(5);
});

test('the rating is rounded to the nearest half star', function () {
    $column = RatingColumn::make('score');

    expect($column->getRating(3))->toBe(3.0)
        ->and($column->getRating(3.6))->toBe(3.5)
        ->and($column->getRating(3.8))->toBe(4.0)
        ->and($column->getRating(3.2))->toBe(3.0);
});

test('the rating stays between zero and max', function () {
    $column = RatingColumn::make('score')->max(3);

    expect($column->getRating(-2))->toBe(0.0)
        ->and($column->getRating(20))->toBe(3.0);
});

test('a max below one is one star', function () {
    expect(RatingColumn::make('rating')->max(0)->getMax())->toBe(1);
});

test('color and size round trip', function () {
    $column = RatingColumn::make('score');

    expect($column->getColor())->toBeNull()
        ->and($column->getSize())->toBe('sm')
        ->and($column->color('red')->size('lg')->getColor())->toBe('red')
        ->and($column->getSize())->toBe('lg');
});

test('build renders a read-only tallkit rating', function () {
    $html = RatingColumn::make('score')->max(10)->color('red')->size('md')->build(['score' => 4.5]);

    $this->assertStringContainsString('<tk:rating', $html);
    $this->assertStringContainsString('value="4.5"', $html);
    $this->assertStringContainsString('max="10"', $html);
    $this->assertStringContainsString('color="red"', $html);
    $this->assertStringContainsString('size="md"', $html);
    $this->assertStringContainsString('readonly', $html);
});

test('build renders nothing for a blank value but a rating for zero', function () {
    $column = RatingColumn::make('score');

    expect(trim($column->build(['score' => null])))->toBe('')
        ->and(trim($column->build(['score' => ''])))->toBe('');
    $this->assertStringContainsString('value="0"', $column->build(['score' => 0]));
});

test('build reads the number out of markup format using gives', function () {
    $column = RatingColumn::make('score')->formatUsing(fn ($value) => new HtmlString("<b>{$value}</b>"));

    expect($column->getRating(new HtmlString('<b>3</b>')))->toBe(3.0);
    $this->assertStringContainsString('value="3"', $column->build(['score' => 3]));
});
