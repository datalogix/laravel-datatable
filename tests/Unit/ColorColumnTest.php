<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ColorColumn;
use Datalogix\DataTable\Tests\TestCase;

enum ColorName: string
{
    case Red = 'red';
}

uses(TestCase::class);

test('with text defaults to false', function () {
    $column = ColorColumn::make('color');

    expect($column->hasText())->toBeFalse();
});

test('with text toggles on and off', function () {
    $column = ColorColumn::make('color')->withText();

    expect($column->hasText())->toBeTrue();

    $column->withText(false);

    expect($column->hasText())->toBeFalse();
});

test('build renders a swatch for the value', function () {
    $column = ColorColumn::make('color');

    $html = $column->build(['color' => '#ff0000']);

    $this->assertStringContainsString('background-color: #ff0000', $html);
    $this->assertStringNotContainsString('#ff0000<', $html);
});

test('build also shows the raw value when with text is enabled', function () {
    $column = ColorColumn::make('color')->withText();

    $html = $column->build(['color' => '#ff0000']);

    $this->assertStringContainsString('background-color: #ff0000', $html);
    $this->assertStringContainsString('>#ff0000<', $html);
});

test('build renders nothing for a blank value', function () {
    $column = ColorColumn::make('color');

    expect(trim($column->build(['color' => null])))->toBe('');
    expect(trim($column->build(['color' => ''])))->toBe('');
});

dataset('plainColors', fn () => [
    'short hex' => ['#fff'],
    'upper case hex' => ['#FFAA00'],
    'hex with alpha' => ['#ffaa0080'],
    'named' => ['red'],
    'long name' => ['rebeccapurple'],
    'rgb' => ['rgb(255, 0, 0)'],
    'rgba' => ['rgba(255 0 0 / 50%)'],
    'rgb with signs and an exponent' => ['rgb(1e2 +5 0)'],
    'hsl' => ['hsl(120deg 50% 50%)'],
    'hsla' => ['hsla(1,2%,3%,0.5)'],
    'hwb' => ['hwb(1 2% 3%)'],
    'lab' => ['lab(50% 40 59.5)'],
    'lch' => ['lch(52% 40 30)'],
    'oklab' => ['oklab(0.4 0.1 -0.1)'],
    'oklch' => ['oklch(0.7 0.1 200)'],
    'color' => ['color(display-p3 1 0 0)'],
]);

test('css color accepts plain colors', function (string $color) {
    expect(ColorColumn::make('color')->getCssColor($color))->toBe($color);
})->with('plainColors');

test('css color trims the value', function () {
    expect(ColorColumn::make('color')->getCssColor('  #fff  '))->toBe('#fff');
});

dataset('unsafeColors', fn () => [
    'extra declaration' => ['red; background-image: url(https://example.com/track)'],
    'url' => ['url(https://example.com/x.png)'],
    'declaration after a function' => ['rgb(0,0,0); position: fixed'],
    'expression' => ['expression(alert(1))'],
    'important' => ['red!important'],
    'invalid hex' => ['#ggg'],
    'hex too short' => ['#ff'],
    'hex of one digit' => ['#f'],
    'hex too long' => ['#fffffffff'],
    'empty string' => [''],
    'null' => [null],
    'integer' => [42],
    'array' => [['red']],
]);

test('css color rejects anything that could add a declaration', function (mixed $value) {
    expect(ColorColumn::make('color')->getCssColor($value))->toBeNull();
})->with('unsafeColors');

test('build shows no swatch for an unsafe value but still its text', function () {
    $column = ColorColumn::make('color')->withText();

    $html = $column->build(['color' => 'red; background-image: url(https://example.com/track)']);

    $this->assertStringNotContainsString('style=', $html);
    $this->assertStringContainsString('background-image: url(https://example.com/track)', $html);
});

test('the text of an enum or a list is the text it exports', function () {
    $column = ColorColumn::make('color')->withText();

    $this->assertStringContainsString('>red<', $column->build(['color' => ColorName::Red]));
    $this->assertStringContainsString('>red, blue<', $column->build(['color' => ['red', 'blue']]));
});

test('build renders a swatch for an enum value', function () {
    $column = ColorColumn::make('color');

    $this->assertStringContainsString('background-color: red', $column->build(['color' => ColorName::Red]));
});

test('build shows the text of a value without a swatch even without with text', function () {
    $column = ColorColumn::make('color');

    $html = $column->build(['color' => 'not a color']);

    $this->assertStringNotContainsString('style=', $html);
    $this->assertStringContainsString('<span>not a color</span>', $html);
});

test('a swatch without text is named after its color', function () {
    $html = ColorColumn::make('color')->build(['color' => '#ff0000']);

    $this->assertStringContainsString('role="img"', $html);
    $this->assertStringContainsString('aria-label="#ff0000"', $html);
});

test('a swatch next to its text has no name of its own', function () {
    $html = ColorColumn::make('color')->withText()->build(['color' => '#ff0000']);

    $this->assertStringNotContainsString('role="img"', $html);
    $this->assertStringNotContainsString('aria-label=', $html);
});
