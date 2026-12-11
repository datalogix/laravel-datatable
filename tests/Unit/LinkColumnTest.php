<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\LinkColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\View\ViewException;

enum LinkStatus: string
{
    case Open = 'open';
}

enum LinkKind
{
    case Draft;
}

class LinkAuthor extends Model
{
    protected $guarded = [];
}

uses(TestCase::class, RendersTallKitStubs::class);

test('get url defaults to the value itself when it is a string', function () {
    $column = LinkColumn::make('website');

    expect($column->getUrl('https://example.com', []))->toBe('https://example.com');
});

test('get url returns null when the value is not a string and no url is configured', function () {
    $column = LinkColumn::make('website');

    expect($column->getUrl(null, []))->toBeNull();
    expect($column->getUrl(42, []))->toBeNull();
    expect($column->getUrl('', []))->toBeNull();
});

test('url accepts a static string overriding the value', function () {
    $column = LinkColumn::make('name')->url('/users/1');

    expect($column->getUrl('Bob', []))->toBe('/users/1');
});

test('url accepts a closure receiving the value and row', function () {
    $column = LinkColumn::make('name')->url(fn ($value, $row) => '/users/'.$row['id']);

    expect($column->getUrl('Bob', ['id' => 7]))->toBe('/users/7');
});

test('get url drops a javascript url coming from the value', function () {
    $column = LinkColumn::make('website');

    expect($column->getUrl('javascript:alert(document.cookie)', []))->toBeNull();
});

test('get url drops an unsafe url built by a closure', function () {
    $column = LinkColumn::make('name')->url(fn ($value, $row) => $row['website']);

    expect($column->getUrl('Bob', ['website' => 'javascript:alert(1)']))->toBeNull();
});

test('build renders an unsafe value as plain text instead of a link', function () {
    $column = LinkColumn::make('website');

    $html = $column->build(['website' => 'javascript:alert(1)']);

    $this->assertStringNotContainsString('href', $html);
    $this->assertStringContainsString('javascript:alert(1)', $html);
});

test('external is off by default and can be turned on and off', function () {
    $column = LinkColumn::make('website');

    expect($column->isExternal())->toBeFalse()
        ->and($column->external()->isExternal())->toBeTrue()
        ->and($column->external(false)->isExternal())->toBeFalse();
});

test('build renders an external link with the resolved url', function () {
    $column = LinkColumn::make('website')->external();

    $html = $column->build(['website' => 'https://example.com']);

    $this->assertStringContainsString('tk:link', $html);
    $this->assertStringContainsString('href="https://example.com"', $html);
    $this->assertStringContainsString('external="external"', $html);
    $this->assertStringContainsString('>https://example.com<', $html);
});

test('build renders an internal link when the column is not external', function () {
    $html = LinkColumn::make('website')->build(['website' => 'https://example.com']);

    $this->assertStringContainsString('href="https://example.com"', $html);
    $this->assertStringNotContainsString('external=', $html);
});

test('build falls back to the plain value when no url resolves', function () {
    $column = LinkColumn::make('rank');

    $html = $column->build(['rank' => 3]);

    $this->assertStringNotContainsString('tk:link', $html);
    expect(trim($html))->toBe('3');
});

test('build shows an enum or a list as the text it exports', function () {
    $column = LinkColumn::make('status');

    expect(trim($column->build(['status' => LinkStatus::Open])))->toBe('open');
    expect(trim($column->build(['status' => LinkKind::Draft])))->toBe('Draft');
    expect(trim($column->build(['status' => ['a', 'b']])))->toBe('a, b');
});

test('build keeps the markup format using gives as the link text', function () {
    $column = LinkColumn::make('website')->formatUsing(fn () => new HtmlString('<b>Site</b>'));

    $html = $column->build(['website' => 'https://example.com']);

    $this->assertStringContainsString('href="https://example.com"', $html);
    $this->assertStringContainsString('><b>Site</b><', $html);
});

test('build refuses a model as the export does', function () {
    $column = LinkColumn::make('author');

    // Thrown inside the view, so wrapped in a ViewException.
    $this->expectException(ViewException::class);
    $this->expectExceptionMessage('The data table column [author] reads a ['.LinkAuthor::class.'] model');

    $column->build(['author' => new LinkAuthor(['name' => 'Ada'])]);
});

test('build renders no link for a blank value', function () {
    $column = LinkColumn::make('website')->url('https://example.com');

    expect(trim($column->build(['website' => null])))->toBe('');
});

test('build links the text to a static url', function () {
    $column = LinkColumn::make('website')->url('https://example.com');

    $this->assertStringContainsString('href="https://example.com"', $column->build(['website' => 'Example']));
});

test('build escapes an entity encoded scheme so the browser reads it as a relative url', function () {
    $html = LinkColumn::make('website')->build(['website' => '&#106;avascript:alert(1)']);

    $this->assertStringContainsString('href="&amp;#106;avascript:alert(1)"', $html);
});
