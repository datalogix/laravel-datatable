<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\FlagColumn;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Locale;

enum FlagColumnCountry: string
{
    case Brazil = 'BR';
}

uses(TestCase::class, RendersTallKitStubs::class);

test('the country is a two letter code in lower case, or nothing', function () {
    $column = FlagColumn::make('country');

    expect($column->getCountry('BR'))->toBe('br')
        ->and($column->getCountry(' us '))->toBe('us')
        ->and($column->getCountry(FlagColumnCountry::Brazil))->toBe('br')
        ->and($column->getCountry('BRA'))->toBeNull()
        ->and($column->getCountry(null))->toBeNull()
        ->and($column->getCountry(55))->toBeNull();
});

test('the country is named in the app language', function () {
    $column = FlagColumn::make('country');

    expect($column->getCountryName('br'))->toBe('Brazil')
        ->and($column->getCountryName('xx'))->toBe('XX');

    app()->setLocale('pt_BR');

    expect($column->getCountryName('br'))->toBe('Brasil');
});

test('without intl the country is named by its code', function () {
    OverrideFlags::$unavailableClasses = [Locale::class];

    try {
        expect(FlagColumn::make('country')->getCountryName('br'))->toBe('BR');
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('circle, size and text round trip', function () {
    $column = FlagColumn::make('country');

    expect([$column->isCircle(), $column->getSize(), $column->hasText()])->toBe([false, null, false]);

    $column->circle()->size('sm')->withText();

    expect([$column->isCircle(), $column->getSize(), $column->hasText()])->toBe([true, 'sm', true]);
});

test('build renders the flag named after the country', function () {
    $html = FlagColumn::make('country')->circle()->size('lg')->build(['country' => 'BR']);

    $this->assertStringContainsString('<tk:flag', $html);
    $this->assertStringContainsString('country="br"', $html);
    $this->assertStringContainsString('circle="circle"', $html);
    $this->assertStringContainsString('size="lg"', $html);
    $this->assertStringContainsString('alt="Brazil"', $html);
});

test('build with text names the country next to the flag instead', function () {
    $html = FlagColumn::make('country')->withText()->build(['country' => 'br']);

    $this->assertStringNotContainsString('alt=', $html);
    $this->assertStringContainsString('<span>Brazil</span>', $html);
    expect(trim(FlagColumn::make('country')->build(['country' => 'Brazil'])))->toBe('');
});
