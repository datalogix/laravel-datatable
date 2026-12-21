<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\InputColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use InvalidArgumentException;

uses(TestCase::class, RendersTallKitStubs::class);

test('a description shows under the value, escaped, from the value and the row', function () {
    $column = TextColumn::make('project.name')
        ->description(fn ($value, $row) => $value.' for '.$row['project']['client']);

    expect($column->build(['project' => ['name' => 'Site', 'client' => '<b>Acme</b>']]))
        ->toBe('<div>Site</div><div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Site for &lt;b&gt;Acme&lt;/b&gt;</div>');
});

test('a null or blank description shows the value alone', function (mixed $description) {
    expect(TextColumn::make('title')->description($description)->build(['title' => 'Hello']))->toBe('Hello');
})->with([null, '', '  ', fn () => null]);

test('the description is not exported', function () {
    $column = TextColumn::make('title')->description('More');

    expect($column->exportValue(['title' => 'Hello']))->toBe('Hello')
        ->and($column->getDescription('Hello', []))->toBe('More');
});

test('a placeholder shows, muted and translated, for a null or blank value', function (mixed $value) {
    app('translator')->addLines(['*.No lead' => 'Sem lead'], 'pt_BR');
    app()->setLocale('pt_BR');

    $column = TextColumn::make('lead.name')->placeholder('No lead');

    expect($column->build(['lead' => ['name' => $value]]))->toBe('<span class="text-zinc-400 dark:text-zinc-500">Sem lead</span>')
        ->and($column->exportValue(['lead' => ['name' => $value]]))->toBe($value);
})->with([null, '', ' ']);

test('0 and false are values, not empty', function () {
    expect(TextColumn::make('views')->placeholder('—')->build(['views' => 0]))->toBe('0')
        ->and(TextColumn::make('featured')->placeholder('—')->build(['featured' => false]))->toBe('0');
});

test('the placeholder can be a closure over the value and the row', function () {
    $column = TextColumn::make('due')->placeholder(fn ($value, $row) => $row['open'] ? 'No due date' : null);

    expect($column->build(['due' => null, 'open' => true]))->toContain('No due date')
        ->and($column->build(['due' => null, 'open' => false]))->toBe('');
});

test('the placeholder replaces the view of a column showing nothing', function () {
    expect(BadgeColumn::make('status')->placeholder('—')->build(['status' => null]))
        ->toBe('<span class="text-zinc-400 dark:text-zinc-500">—</span>');
});

test('an editable cell keeps its field for a blank value', function () {
    $column = ToggleColumn::make('featured')->placeholder('—');

    expect($column->build(['featured' => null]))->toBe('<span class="text-zinc-400 dark:text-zinc-500">—</span>');

    DataTableBuilder::make(key: 'cell-options')->for(Post::class)->column($column);

    expect($column->build(['id' => 1, 'featured' => null]))->toContain('<tk:switch');
});

test('an input column keeps its placeholder in its field', function () {
    $html = InputColumn::make('title')->placeholder(fn ($value, $row) => 'Untitled '.$row['id'])->build(['id' => 3, 'title' => null]);

    expect($html)->toContain('<tk:input')
        ->and($html)->toContain('placeholder="Untitled 3"')
        ->and(InputColumn::make('title')->getPlaceholder())->toBeNull()
        ->and(InputColumn::make('title')->placeholder('')->getPlaceholder())->toBe('');
});

test('color takes a name or a closure over the value and the row', function () {
    $column = TextColumn::make('due')->color(fn ($value, $row) => $row['late'] ? 'red' : null);

    expect($column->build(['due' => 'Mon', 'late' => true]))->toBe('<span class="text-red-600 dark:text-red-400">Mon</span>')
        ->and($column->build(['due' => 'Mon', 'late' => false]))->toBe('Mon')
        ->and(NumberColumn::make('hours')->color('amber')->build(['hours' => 5]))->toBe('<span class="text-amber-600 dark:text-amber-400">5</span>')
        ->and(DateColumn::make('due')->color('green')->getColor(null, []))->toBe('green')
        ->and(TextColumn::make('title')->color(null)->getColor('x', []))->toBeNull();
});

test('the placeholder is not colored', function () {
    expect(TextColumn::make('due')->placeholder('—')->color('red')->build(['due' => null]))
        ->toBe('<span class="text-zinc-400 dark:text-zinc-500">—</span>');
});

test('an unknown color name is refused', function () {
    TextColumn::make('title')->color('brand');
})->throws(InvalidArgumentException::class, 'The column color [brand] must be one of: red, orange');

test('an unknown color name from a closure is refused', function () {
    TextColumn::make('title')->color(fn () => 'brand')->build(['title' => 'x']);
})->throws(InvalidArgumentException::class, 'The column color [brand] must be one of');

test('the description goes under a copyable value', function () {
    $html = TextColumn::make('title')->copyable()->description('More')->build(['title' => 'Hello']);

    expect($html)->toStartWith('<div>')
        ->and($html)->toEndWith('<div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">More</div>');
});
