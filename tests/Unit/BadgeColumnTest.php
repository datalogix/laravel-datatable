<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\View\ViewException;
use ReflectionProperty;

enum FakeStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function color(): string
    {
        return match ($this) {
            self::Open => 'green',
            self::Closed => 'red',
        };
    }
}

enum FakePureStatus
{
    case Pending;

    public function color(): string
    {
        return 'yellow';
    }
}

uses(TestCase::class, RendersTallKitStubs::class);

test('color uses a closure when configured', function () {
    $column = BadgeColumn::make('status')->colors(fn ($value, $row) => 'closure-color-'.$value.'-'.$row['id']);

    expect($column->getColor('open', ['id' => 1]))->toBe('closure-color-open-1');
});

test('color looks up a scalar key in the colors array', function () {
    $column = BadgeColumn::make('status')->colors(['open' => 'green', 'closed' => 'red']);

    expect($column->getColor('open', []))->toBe('green');
    expect($column->getColor('closed', []))->toBe('red');
});

test('color returns null when the array key is missing', function () {
    $column = BadgeColumn::make('status')->colors(['open' => 'green']);

    expect($column->getColor('unknown', []))->toBeNull();
});

test('color looks up a float key by its text, never truncated', function () {
    $column = BadgeColumn::make('rating')->colors([1 => 'red', '1.5' => 'amber']);

    expect($column->getColor(1.0, []))->toBe('red')
        ->and($column->getColor(1.5, []))->toBe('amber')
        ->and($column->getColor(1.9, []))->toBeNull();
});

test('color uses a backed enums own color method when no colors array matches', function () {
    $column = BadgeColumn::make('status');

    expect($column->getColor(FakeStatus::Open, []))->toBe('green');
    expect($column->getColor(FakeStatus::Closed, []))->toBe('red');
});

test('color prefers the colors array over a backed enums color method via enum value', function () {
    $column = BadgeColumn::make('status')->colors(['open' => 'purple']);

    expect($column->getColor(FakeStatus::Open, []))->toBe('purple');
});

test('color returns null when nothing matches', function () {
    $column = BadgeColumn::make('status');

    expect($column->getColor('anything', []))->toBeNull();
    expect($column->getColor(null, []))->toBeNull();
});

test('build renders the value in a badge with its color', function () {
    $column = BadgeColumn::make('status')->colors(['open' => 'green']);

    $this->assertStringContainsString('<tk:badge color="green">open</tk:badge>', $column->build(['status' => 'open']));
});

test('formatUsing changes the text but not the color and icon, read from the row value', function () {
    $column = BadgeColumn::make('status')
        ->colors(['open' => 'green'])
        ->icons(['open' => 'lock-open'])
        ->formatUsing(fn ($status) => ucfirst($status));

    $html = $column->build(['status' => 'open']);

    $this->assertStringContainsString('color="green"', $html);
    $this->assertStringContainsString('icon="lock-open"', $html);
    $this->assertStringContainsString('>Open</tk:badge>', $html);
    $this->assertStringContainsString('color="green"', $column->dot()->build(['status' => 'open']));
});

test('build renders nothing for a blank value', function () {
    expect(trim(BadgeColumn::make('status')->build(['status' => null])))->toBe('');
});

test('color uses a pure enums own color method', function () {
    $column = BadgeColumn::make('status');

    expect($column->getColor(FakePureStatus::Pending, []))->toBe('yellow');
    $this->assertStringContainsString('Pending', $column->build(['status' => FakePureStatus::Pending]));
});

test('build refuses a model as the export does', function () {
    $column = BadgeColumn::make('author');

    // Thrown inside the view, so wrapped in a ViewException.
    $this->expectException(ViewException::class);
    $this->expectExceptionMessage('The data table column [author] reads a ['.Post::class.'] model');

    $column->build(['author' => new Post(['title' => 'Hello'])]);
});

test('build shows false as the text it exports', function () {
    $column = BadgeColumn::make('active');

    $this->assertStringContainsString('>0</tk:badge>', $column->build(['active' => false]));
    $this->assertStringContainsString('>a, b</tk:badge>', $column->build(['active' => [['a'], 'b']]));
});

test('a subclass overriding configure keeps the badge view', function () {
    $column = StatusBadgeColumn::make('status');

    expect((new ReflectionProperty($column, 'view'))->getValue($column))->toBe('datatable::columns.badge');
    expect($column->getColor('open', []))->toBe('green');
});

class StatusBadgeColumn extends BadgeColumn
{
    protected function configure(): static
    {
        return $this->colors(['open' => 'green']);
    }
}

test('icons resolve per value like colors', function () {
    $column = BadgeColumn::make('status')->icons(['open' => 'lock-open']);

    expect($column->getIcon('open', []))->toBe('lock-open')
        ->and($column->getIcon('closed', []))->toBeNull()
        ->and(BadgeColumn::make('status')->getIcon('open', []))->toBeNull();
});

test('size, solid and rounded reach the badge', function () {
    $column = BadgeColumn::make('status')->icons(['open' => 'lock-open'])->size('sm')->solid()->rounded();

    expect([$column->getSize(), $column->isSolid(), $column->isRounded()])->toBe(['sm', true, true]);

    $html = $column->build(['status' => 'open']);

    $this->assertStringContainsString('icon="lock-open"', $html);
    $this->assertStringContainsString('size="sm"', $html);
    $this->assertStringContainsString('solid="solid"', $html);
    $this->assertStringContainsString('rounded="rounded"', $html);
    $this->assertStringContainsString('>open</tk:badge>', $html);
});

test('dot shows only a colored dot named after the value', function () {
    $column = BadgeColumn::make('status')->colors(['open' => 'green'])->dot(pulse: true);

    expect([$column->isDot(), $column->isPulse()])->toBe([true, true])
        ->and($column->dot(false, pulse: true)->isPulse())->toBeFalse();

    $html = $column->dot(pulse: true)->build(['status' => 'open']);

    $this->assertStringContainsString('dot="dot"', $html);
    $this->assertStringContainsString('pulse="pulse"', $html);
    $this->assertStringContainsString('color="green"', $html);
    $this->assertStringContainsString('label="open"', $html);
    expect(trim($column->build(['status' => null])))->toBe('');
});
