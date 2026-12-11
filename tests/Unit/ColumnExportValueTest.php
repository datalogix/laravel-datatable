<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use LogicException;

/**
 * @return array<string, array{0: string}>
 */
dataset('formulaLikeValues', fn () => [
    'an equals sign' => ['=cmd'],
    'a plus sign' => ['+1+1'],
    'a minus sign' => ['-2+2'],
    'an at sign' => ['@SUM(A1)'],
]);

test('it leaves formula like values to the writers that guard them', function (string $value) {
    expect(TextColumn::make('note')->exportValue(['note' => $value]))->toBe($value);
})->with('formulaLikeValues');

test('a date exports as y m d h i s', function () {
    $column = TextColumn::make('created_at');

    $value = $column->exportValue(['created_at' => Carbon::create(2024, 1, 2, 3, 4, 5)]);

    expect($value)->toBe('2024-01-02 03:04:05');
});

test('an object that is not stringable exports as json', function () {
    expect(TextColumn::make('meta')->exportValue(['meta' => (object) ['a' => 1]]))->toBe('{"a":1}');
});

test('markup is exported as the text it shows', function () {
    $column = TextColumn::make('note')->exportUsing(fn () => new HtmlString('<b>Fish &amp; chips</b> '));

    expect($column->exportValue(['note' => 'x']))->toBe('Fish & chips');
});

test('a column reading a whole model asks for the attribute to show', function () {
    $author = new class extends Model {};

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table column [author] reads a ['.$author::class.'] model: name the attribute to show, like [author.name], or use a RelationColumn.');

    TextColumn::make('author')->exportValue(['author' => $author]);
});

test('rendering a whole model asks for the attribute too', function () {
    $this->expectException(LogicException::class);

    TextColumn::make('author')->build(['author' => new class extends Model {}]);
});
