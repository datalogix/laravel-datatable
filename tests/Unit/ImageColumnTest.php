<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ImageColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

uses(TestCase::class);

test('get url returns null for a blank value', function () {
    $column = ImageColumn::make('avatar');

    expect($column->getUrl(null))->toBeNull();
    expect($column->getUrl(''))->toBeNull();
});

test('get url passes through absolute and data urls untouched', function () {
    $column = ImageColumn::make('avatar');

    expect($column->getUrl('http://example.com/a.png'))->toBe('http://example.com/a.png');
    expect($column->getUrl('https://example.com/a.png'))->toBe('https://example.com/a.png');
    expect($column->getUrl('//example.com/a.png'))->toBe('//example.com/a.png');
    expect($column->getUrl('data:image/png;base64,abc'))->toBe('data:image/png;base64,abc');
});

test('get url drops a data url that is not an image', function () {
    $column = ImageColumn::make('avatar');

    expect($column->getUrl('data:text/html,<script>alert(1)</script>'))->toBeNull();
    expect($column->getUrl('DATA:text/html;base64,PHNjcmlwdD4='))->toBeNull();
});

test('get url resolves a relative path through the configured disk', function () {
    Storage::fake('public');

    $column = ImageColumn::make('avatar');

    expect($column->getUrl('avatars/1.png'))->toBe(Storage::disk('public')->url('avatars/1.png'));
});

test('disk changes which disk is used to resolve the url', function () {
    Storage::fake('other');

    $column = ImageColumn::make('avatar')->disk('other');

    expect($column->getUrl('avatars/1.png'))->toBe(Storage::disk('other')->url('avatars/1.png'));
});

test('classes round trip', function () {
    $column = ImageColumn::make('avatar');

    expect($column->getClasses())->toBe('h-16 w-16');

    $column->classes('h-8 w-8');

    expect($column->getClasses())->toBe('h-8 w-8');
});

test('build renders the image tag when a url resolves', function () {
    $column = ImageColumn::make('avatar');

    $html = $column->build(['avatar' => 'http://example.com/a.png']);

    $this->assertStringContainsString('src="http://example.com/a.png"', $html);
    $this->assertStringContainsString('alt="Avatar"', $html);
    $this->assertStringContainsString('h-16 w-16', $html);
    $this->assertStringContainsString('loading="lazy"', $html);
});

test('build renders nothing when the value is blank', function () {
    $column = ImageColumn::make('avatar');

    expect(trim($column->build(['avatar' => null])))->toBe('');
});

test('build renders no image for a data url that is not an image', function () {
    $this->assertStringNotContainsString('<img', ImageColumn::make('avatar')->build(['avatar' => 'data:text/html,x']));
});

test('a list of images shows each one', function () {
    $html = ImageColumn::make('photos')->build(['photos' => ['http://example.com/a.png', '', 'http://example.com/b.png']]);

    $this->assertStringContainsString('src="http://example.com/a.png"', $html);
    $this->assertStringContainsString('src="http://example.com/b.png"', $html);
    expect(substr_count($html, '<img'))->toBe(2);
});

test('a subclass can build the url from the row', function () {
    $column = TenantImageColumn::make('avatar');

    $this->assertStringContainsString('src="https://cdn.example.com/acme/a.png"', $column->build(['avatar' => 'a.png', 'tenant' => 'acme']));
});

class TenantImageColumn extends ImageColumn
{
    public function getUrl(mixed $value, mixed $row = null): ?string
    {
        return "https://cdn.example.com/{$row['tenant']}/{$value}";
    }
}
