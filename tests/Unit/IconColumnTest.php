<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\IconColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;

enum FakeIconStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function icon(): string
    {
        return match ($this) {
            self::Open => 'lock-open',
            self::Closed => 'lock',
        };
    }

    public function iconClass(): string
    {
        return match ($this) {
            self::Open => 'text-green-500',
            self::Closed => 'text-red-500',
        };
    }
}

enum FakePureIconStatus
{
    case Pending;

    public function icon(): string
    {
        return 'clock';
    }

    public function iconClass(): string
    {
        return 'text-yellow-500';
    }
}

enum FakeBadgeColorStatus
{
    case Live;

    public function color(): string
    {
        return 'green';
    }
}

uses(TestCase::class, RendersTallKitStubs::class);

test('icon uses a closure when configured', function () {
    $column = IconColumn::make('status')->icons(fn ($value, $row) => 'icon-'.$value.'-'.$row['id']);

    expect($column->getIcon('open', ['id' => 1]))->toBe('icon-open-1');
});

test('icon looks up a scalar key in the icons array', function () {
    $column = IconColumn::make('status')->icons(['open' => 'lock-open', 'closed' => 'lock']);

    expect($column->getIcon('open', []))->toBe('lock-open');
    expect($column->getIcon('closed', []))->toBe('lock');
});

test('icon returns null when nothing matches', function () {
    $column = IconColumn::make('status');

    expect($column->getIcon('anything', []))->toBeNull();
});

test('icon uses a backed enums own icon method when no icons array matches', function () {
    $column = IconColumn::make('status');

    expect($column->getIcon(FakeIconStatus::Open, []))->toBe('lock-open');
    expect($column->getIcon(FakeIconStatus::Closed, []))->toBe('lock');
});

test('the icon class uses a closure when configured', function () {
    $column = IconColumn::make('status')->classes(fn ($value, $row) => 'color-'.$value.'-'.$row['id']);

    expect($column->getIconClass('open', ['id' => 1]))->toBe('color-open-1');
});

test('the icon class follows the same resolution rules as icon', function () {
    $column = IconColumn::make('status')->classes(['open' => 'text-emerald-500']);

    expect($column->getIconClass('open', []))->toBe('text-emerald-500');
    expect($column->getIconClass(FakeIconStatus::Closed, []))->toBe('text-red-500');
    expect($column->getIconClass('unknown', []))->toBeNull();
});

test('build renders the icon with its class', function () {
    $column = IconColumn::make('status')->icons(['open' => 'lock-open'])->classes(['open' => 'text-green-500']);

    $html = $column->build(['status' => 'open']);

    $this->assertStringContainsString('name="lock-open"', $html);
    $this->assertStringContainsString('text-green-500', $html);
});

test('formatUsing changes the accessible name but not the icon and its class, read from the row value', function () {
    $column = IconColumn::make('status')
        ->icons(['open' => 'lock-open'])
        ->classes(['open' => 'text-green-500'])
        ->formatUsing(fn ($status) => ucfirst($status));

    $html = $column->build(['status' => 'open']);

    $this->assertStringContainsString('name="lock-open"', $html);
    $this->assertStringContainsString('text-green-500', $html);
    $this->assertStringContainsString('aria-label="Open"', $html);
});

test('build renders nothing when no icon resolves', function () {
    $column = IconColumn::make('status');

    expect(trim($column->build(['status' => 'unknown'])))->toBe('');
});

test('icon and icon class use a pure enums own methods', function () {
    $column = IconColumn::make('status');

    expect($column->getIcon(FakePureIconStatus::Pending, []))->toBe('clock');
    expect($column->getIconClass(FakePureIconStatus::Pending, []))->toBe('text-yellow-500');
});

test('an enum color is a badge color name, never read as the icon class', function () {
    expect(IconColumn::make('status')->getIconClass(FakeBadgeColorStatus::Live, []))->toBeNull();
});

test('build names the icon after the value for screen readers', function () {
    $column = IconColumn::make('status')->icons(['open' => 'lock-open']);

    $this->assertStringContainsString('aria-label="open"', $column->build(['status' => 'open']));
    $this->assertStringContainsString('aria-label="closed"', $column->build(['status' => FakeIconStatus::Closed]));
});
