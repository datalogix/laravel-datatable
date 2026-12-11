<?php

namespace Datalogix\DataTable\Tests\Unit;

use Closure;
use Datalogix\DataTable\Import\ImportField;

test('label defaults to a headline version of the field name', function () {
    $field = ImportField::make('is_admin');

    expect($field->getLabel())->toBe('Is Admin');
});

test('label defaults to a headline version when the name contains dots', function () {
    $field = ImportField::make('user.full_name');

    expect($field->getLabel())->toBe('User Full Name');
});

test('an explicit label overrides the default', function () {
    $field = ImportField::make('title')->label('Post Title');

    expect($field->getLabel())->toBe('Post Title');
});

dataset('validationRulesProvider', fn () => [
    'required toggles the first validation rule' => [fn (ImportField $field) => $field->required(), true, ['required']],
    'required can be toggled off explicitly' => [fn (ImportField $field) => $field->required()->required(false), false, ['nullable']],
    'it defaults to not required' => [fn (ImportField $field) => $field, false, ['nullable']],
    'custom rules are appended after the synthesized required rule' => [fn (ImportField $field) => $field->required()->rules(['max:10', 'string']), true, ['required', 'max:10', 'string']],
    'custom rules are appended when not required too' => [fn (ImportField $field) => $field->rules(['max:10']), false, ['nullable', 'max:10']],
]);

test('validation rules start with required or nullable then the custom ones', function (Closure $configure, bool $required, array $rules) {
    $field = $configure(ImportField::make('title'));

    expect($field->isRequired())->toBe($required);
    expect($field->getValidationRules())->toBe($rules);
})->with('validationRulesProvider');

test('a custom caster replaces the default casting logic', function () {
    $field = ImportField::make('title')->castUsing(fn ($value) => strtoupper((string) $value));

    expect($field->cast('hello'))->toBe('HELLO');
    expect($field->cast(''))->toBe('');
});

test('default casting turns empty string into null', function () {
    $field = ImportField::make('title');

    expect($field->cast(''))->toBeNull();
});

dataset('passedThroughValuesProvider', fn () => [
    'string zero' => ['0'],
    'integer zero' => [0],
    'false' => [false],
    'plain string' => ['hello'],
    'null' => [null],
]);

test('default casting passes other values through unchanged', function (mixed $value) {
    expect(ImportField::make('title')->cast($value))->toBe($value);
})->with('passedThroughValuesProvider');

test('name returns the original field name', function () {
    $field = ImportField::make('title');

    expect($field->getName())->toBe('title');
});

test('the column caster reads a value back unless cast using replaces it', function () {
    $field = ImportField::make('price')->castFromColumn(fn ($value) => "read {$value}");

    expect($field->cast('1'))->toBe('read 1');
    expect($field->cast(''))->toBeNull();
    expect($field->castUsing(fn ($value) => "own {$value}")->cast('1'))->toBe('own 1');
});
