<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\RelationColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Stringable;

enum RelationTagStatus: string
{
    case Open = 'open';
}

enum RelationTagKind
{
    case Pinned;
}

uses(TestCase::class, RendersTallKitStubs::class);

test('items wraps a plain array and stringifies each entry', function () {
    $column = RelationColumn::make('tags');

    expect($column->getItems(['a', 'b'])->all())->toBe(['a', 'b']);
});

test('items accepts a collection', function () {
    $column = RelationColumn::make('tags');

    expect($column->getItems(new Collection(['a', 'b']))->all())->toBe(['a', 'b']);
});

test('items stringifies stringable objects', function () {
    $column = RelationColumn::make('tags');

    $tag = new class implements Stringable
    {
        public function __toString(): string
        {
            return 'php';
        }
    };

    expect($column->getItems([$tag])->all())->toBe(['php']);
});

test('items wraps a single scalar', function () {
    $column = RelationColumn::make('tags');

    expect($column->getItems('solo')->all())->toBe(['solo']);
});

test('visible items shows everything by default', function () {
    $column = RelationColumn::make('tags');

    expect($column->getVisibleItems(['a', 'b', 'c'])->all())->toBe(['a', 'b', 'c']);
    expect($column->getRemainingCount(['a', 'b', 'c']))->toBe(0);
});

test('limit truncates the visible items and counts the remainder', function () {
    $column = RelationColumn::make('tags')->limit(2);

    expect($column->getVisibleItems(['a', 'b', 'c', 'd'])->all())->toBe(['a', 'b']);
    expect($column->getRemainingCount(['a', 'b', 'c', 'd']))->toBe(2);
});

test('a limit below one shows one', function () {
    $column = RelationColumn::make('tags')->limit(-1);

    expect($column->getVisibleItems(['a', 'b', 'c'])->all())->toBe(['a']);
    expect($column->getRemainingCount(['a', 'b', 'c']))->toBe(2);
});

test('a null limit shows every item again', function () {
    $column = RelationColumn::make('tags')->limit(1)->limit(null);

    expect($column->getVisibleItems(['a', 'b'])->all())->toBe(['a', 'b']);
});

test('filterable matches the attribute of the related records', function () {
    expect(RelationColumn::make('tags')->attribute('name')->filterable()->getFilter()->getColumn())->toBe('tags.name');
});

test('remaining count is zero when the limit is not exceeded', function () {
    $column = RelationColumn::make('tags')->limit(5);

    expect($column->getRemainingCount(['a', 'b']))->toBe(0);
});

test('build renders tallkits badge group', function () {
    $column = RelationColumn::make('tags');

    $this->assertStringContainsString('<tk:badge.group items="[&quot;a&quot;,&quot;b&quot;]" />', $column->build(['tags' => ['a', 'b']]));
});

test('markup from format using is kept in the items', function () {
    $column = RelationColumn::make('tags')->formatUsing(fn (array $tags) => [new HtmlString('<b>'.implode(',', $tags).'</b>')]);

    expect($column->getItems(new HtmlString('<i>x</i>'))->first())->toBeInstanceOf(HtmlString::class);
});

test('build gives the limit to the badge group', function () {
    $this->assertStringContainsString('max="1" />', RelationColumn::make('tags')->limit(1)->build(['tags' => ['a', 'b', 'c']]));
});

test('build renders nothing for an empty list', function () {
    $column = RelationColumn::make('tags');

    expect(trim($column->build(['tags' => []])))->toBe('');
});

test('an enum attribute is listed by its value and blank items are dropped', function () {
    $column = RelationColumn::make('tags')->attribute('status');

    $row = ['tags' => [['status' => RelationTagStatus::Open], ['status' => null], ['status' => ''], ['status' => RelationTagKind::Pinned]]];

    expect($column->value($row))->toBe(['open', 'Pinned']);
    expect($column->getItems($column->value($row))->all())->toBe(['open', 'Pinned']);
});

test('a list of only blank items renders nothing', function () {
    $column = RelationColumn::make('tags')->attribute('name');

    expect(trim($column->build(['tags' => [['name' => null], ['name' => ' ']]])))->toBe('');
});

test('avatars shows the items as an avatar group up to the limit', function () {
    $column = RelationColumn::make('tags')->avatars()->limit(2);

    expect($column->hasAvatars())->toBeTrue()
        ->and($column->getLimit())->toBe(2)
        ->and(RelationColumn::make('tags')->hasAvatars())->toBeFalse();

    $html = $column->build(['tags' => ['Ada', 'Grace', 'Linus']]);

    $this->assertStringContainsString('<tk:avatar.group', $html);
    $this->assertStringContainsString('max="2"', $html);
    expect(trim($column->build(['tags' => []])))->toBe('');
});

test('color paints every badge, the more one included', function () {
    $column = RelationColumn::make('tags')->color('blue')->limit(1);

    expect($column->getColor())->toBe('blue');
    $this->assertStringContainsString('max="1" color="blue" />', $column->build(['tags' => ['php', 'laravel']]));
});
