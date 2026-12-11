<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\CheckboxColumn;
use Datalogix\DataTable\Columns\InputColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\SelectColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

enum EditableColumnStatus: string
{
    case Draft = 'draft';
    case Live = 'live';
}

uses(TestCase::class, RendersTallKitStubs::class);

test('a column outside a table shows its value without letting it change', function () {
    $column = ToggleColumn::make('is_admin');

    expect($column->isEditable(['is_admin' => true]))->toBeFalse()
        ->and($column->getUpdateCall(['id' => 1], '$event.target.checked'))->toBeNull();

    $html = $column->build(['is_admin' => true]);

    $this->assertStringContainsString('<tk:switch', $html);
    $this->assertStringContainsString('checked="checked"', $html);
    $this->assertStringContainsString('disabled="disabled"', $html);
    $this->assertStringNotContainsString('wire:change', $html);
});

test('editable takes a bool or a closure over the row', function () {
    $column = ToggleColumn::make('is_admin');
    DataTableBuilder::make(key: 'editable-columns')->for(Post::class)->column($column);

    expect($column->isEditable([]))->toBeTrue()
        ->and($column->editable(false)->isEditable([]))->toBeFalse()
        ->and($column->editable(fn (array $row) => $row['open'])->isEditable(['open' => true]))->toBeTrue();
});

test('authorize defaults to allowing and gets the record and the value', function () {
    $column = ToggleColumn::make('is_admin');

    expect($column->isAuthorized([], true))->toBeTrue()
        ->and($column->authorize(fn ($record, $value) => $record['id'] === 1 && $value)->isAuthorized(['id' => 1], true))->toBeTrue()
        ->and($column->isAuthorized(['id' => 1], false))->toBeFalse();
});

test('update saves through update using when given', function () {
    $saved = null;
    $column = ToggleColumn::make('author.active')->updateUsing(function ($record, $value, $column) use (&$saved) {
        $saved = [$record, $value, $column->getName()];
    });

    $column->update(['id' => 1], true);

    expect($saved)->toBe([['id' => 1], true, 'author.active']);
});

test('update refuses a relation column or a row that is not a model without update using', function (string $name, mixed $record) {
    ToggleColumn::make($name)->update($record, true);
})->with([
    'a relation' => fn () => ['author.active', new Post],
    'an array row' => fn () => ['is_admin', ['id' => 1]],
])->throws(LogicException::class, "can't save to that row itself");

test('a toggle accepts only a bool and filters as a boolean', function () {
    $column = ToggleColumn::make('is_admin')->filterable();

    expect($column->acceptedValue(true))->toBeTrue()
        ->and($column->acceptedValue(false))->toBeFalse()
        ->and($column->acceptedValue('1'))->toBeNull()
        ->and($column->getFilter())->toBeInstanceOf(BooleanFilter::class);
});

test('a select accepts only its options and filters by them', function () {
    $column = SelectColumn::make('status')->options(EditableColumnStatus::class)->filterable();

    expect($column->acceptedValue('live'))->toBe('live')
        ->and($column->acceptedValue('gone'))->toBeNull()
        ->and($column->acceptedValue(['live']))->toBeNull()
        ->and($column->getFilter())->toBeInstanceOf(SelectFilter::class)
        ->and($column->getFilter()->getOptions())->toBe(['draft' => 'Draft', 'live' => 'Live']);
});

test('a select marks the row value selected', function () {
    $column = SelectColumn::make('status')->options(EditableColumnStatus::class);

    expect($column->getSelected(EditableColumnStatus::Live))->toBe('live')
        ->and($column->getSelected(3))->toBe('3')
        ->and($column->getSelected(null))->toBeNull();

    $this->assertStringContainsString('value="live"', $column->build(['status' => EditableColumnStatus::Live]));
});

test('a text field accepts text and a numeric one only numbers', function () {
    $text = InputColumn::make('title');
    $number = InputColumn::make('price')->numeric();

    expect($text->acceptedValue(' Hi '))->toBe('Hi')
        ->and($text->acceptedValue(12))->toBe('12')
        ->and($text->acceptedValue(['Hi']))->toBeNull()
        ->and($number->acceptedValue('12'))->toBe(12)
        ->and($number->acceptedValue('1.5'))->toBe(1.5)
        ->and($number->acceptedValue(''))->toBeNull()
        ->and($number->acceptedValue('abc'))->toBeNull();
});

test('a numeric field lines up right and filters by range', function () {
    expect(InputColumn::make('price')->numeric()->getAlign())->toBe('right')
        ->and(InputColumn::make('price')->numeric()->filterable()->getFilter())->toBeInstanceOf(NumberRangeFilter::class)
        ->and(InputColumn::make('title')->getAlign())->toBeNull()
        ->and(InputColumn::make('title')->filterable()->getFilter())->toBeInstanceOf(InputFilter::class)
        ->and(InputColumn::make('price')->isNumeric())->toBeFalse();
});

test('a field shows its placeholder', function () {
    $column = InputColumn::make('title')->placeholder('Untitled');

    expect($column->getPlaceholder())->toBe('Untitled')
        ->and(InputColumn::make('title')->getPlaceholder())->toBeNull();

    $this->assertStringContainsString('placeholder="Untitled"', $column->build(['title' => null]));
});

test('rules give the reason a value is refused, under the column label', function () {
    $column = InputColumn::make('email')->rules(['email']);

    expect($column->getValidationError('ada@example.com'))->toBeNull()
        ->and($column->getValidationError('not an email'))->toBe('The Email field must be a valid email address.')
        ->and(InputColumn::make('title')->getValidationError('anything'))->toBeNull();
});

test('a rating is read only unless editable', function () {
    $column = RatingColumn::make('score');
    DataTableBuilder::make(key: 'editable-rating')->for(Post::class)->column($column);

    expect($column->isEditable([]))->toBeFalse()
        ->and($column->editable()->isEditable([]))->toBeTrue()
        ->and($column->acceptedValue(5))->toBe(5)
        ->and($column->acceptedValue('3'))->toBe(3);
});

test('a checkbox renders a checkbox', function () {
    $html = CheckboxColumn::make('is_admin')->build(['is_admin' => 1]);

    $this->assertStringContainsString('<tk:checkbox', $html);
    $this->assertStringContainsString('checked="checked"', $html);
});

test('a select with searchable options is a combobox that saves what is picked', function () {
    $column = SelectColumn::make('status')->options(EditableColumnStatus::class)->searchableOptions();
    DataTableBuilder::make(key: 'searchable-select')->for(Post::class)->column($column);

    expect($column->hasSearchableOptions())->toBeTrue()
        ->and(SelectColumn::make('status')->hasSearchableOptions())->toBeFalse()
        ->and($column->isSearchable())->toBeFalse();

    $html = html_entity_decode($column->build((new Post)->forceFill(['id' => 1, 'status' => 'live'])));

    $this->assertStringContainsString('<tk:combobox', $html);
    $this->assertStringContainsString('value="live"', $html);
    $this->assertStringContainsString("wire:picked=\"updateDataTableCell('searchable-select', 'status', 1, \$event.detail.value)\"", $html);
    $this->assertStringContainsString('data-datatable-saved="live"', $html);
    $this->assertStringContainsString('wire:key="dataTableCells.searchable-select.status.1.'.md5('live').'"', $html);
    $this->assertStringContainsString('disabled', SelectColumn::make('status')->searchableOptions()->build(['status' => 'live']));
});

test('a numeric field compares its number with its rules, not its length', function () {
    $column = InputColumn::make('stock')->numeric()->rules('max:1000');

    expect($column->getValidationError(999))->toBeNull()
        ->and($column->getValidationError(5000))->toBe('The Stock field must not be greater than 1000.')
        ->and(InputColumn::make('stock')->numeric()->rules(['min:0'])->getValidationError(-1))->toBe('The Stock field must be at least 0.')
        ->and(InputColumn::make('code')->rules('max:3')->getValidationError('1234'))->toBe('The Code field must not be greater than 3 characters.');
});

test('rules apply to the other editable columns as given', function () {
    $column = SelectColumn::make('status')->options(EditableColumnStatus::class)->rules('in:live');

    expect($column->getValidationError('live'))->toBeNull()
        ->and($column->getValidationError('draft'))->toBe('The selected Status is invalid.');
});

test('a rating compares its stars with its rules, not their length', function () {
    $column = RatingColumn::make('score')->editable()->rules('max:3');

    expect($column->getValidationError(3))->toBeNull()
        ->and($column->getValidationError(4))->toBe('The Score field must not be greater than 3.');
});

test('esc puts a field back to its saved value, where it can be changed', function () {
    $column = InputColumn::make('title');
    DataTableBuilder::make(key: 'escape-input')->for(Post::class)->column($column);

    $this->assertStringContainsString('x-on:keydown.escape="$el.value = $el.defaultValue"', html_entity_decode($column->build((new Post)->forceFill(['id' => 1, 'title' => 'Hi']))));
    $this->assertStringNotContainsString('keydown.escape', InputColumn::make('title')->build(['title' => 'Hi']));
});

test('the rows pass a refused cell\'s error id to its field views', function () {
    $post = (new Post)->forceFill(['id' => 1, 'title' => 'Hi', 'status' => 'live', 'is_admin' => true, 'featured' => false, 'score' => 2]);
    $columns = [
        InputColumn::make('title'),
        ToggleColumn::make('is_admin'),
        CheckboxColumn::make('featured'),
        SelectColumn::make('status')->options(EditableColumnStatus::class),
        RatingColumn::make('score')->editable(),
    ];
    DataTableBuilder::make(key: 'described')->for(Post::class)->column(...$columns);

    foreach ($columns as $column) {
        $this->assertStringContainsString('aria-describedby="the-error"', $column->build($post, ['describedBy' => 'the-error']));
        $this->assertStringNotContainsString('aria-describedby', $column->build($post));
    }

    $combobox = SelectColumn::make('status')->options(EditableColumnStatus::class)->searchableOptions();
    DataTableBuilder::make(key: 'described-combobox')->for(Post::class)->column($combobox);

    $this->assertStringContainsString('trigger:aria-describedby="the-error"', $combobox->build($post, ['describedBy' => 'the-error']));
    $this->assertStringContainsString('wire:key="dataTableCells.described-combobox.status.1.'.md5('live').'.refused"', $combobox->build($post, ['describedBy' => 'the-error']));
});
