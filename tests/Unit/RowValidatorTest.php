<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\RowValidator;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('it returns no messages when the configuration has no fields', function () {
    $config = new ImportConfiguration;
    $validator = new RowValidator;

    expect($validator->validate($config, ['title' => '']))->toBe([]);
});

test('it returns no messages when the row satisfies every rule', function () {
    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required());

    $validator = new RowValidator;

    expect($validator->validate($config, ['title' => 'Hello world']))->toBe([]);
});

test('it returns messages when the row fails at least one rule', function () {
    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required());

    $validator = new RowValidator;

    $messages = $validator->validate($config, ['title' => '']);

    expect($messages)->toHaveCount(1);
    expect($messages[0])->toBe('The Title field is required.');
});

test('messages name each field by its label', function () {
    $config = new ImportConfiguration;
    $config->field('first_name', fn ($field) => $field->required()->label('Nome'));

    expect((new RowValidator)->validate($config, ['first_name' => '']))->toBe(['The Nome field is required.']);
});

test('the rules are read once per configuration', function () {
    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required());

    $validator = new RowValidator;
    $validator->validate($config, ['title' => '']);

    // Changed after the first row: the import goes on with the rules it started with.
    $config->field('title', fn ($field) => $field->required(false));

    expect($validator->validate($config, ['title' => '']))->toHaveCount(1);
});

test('another configuration starts from its own rules only', function () {
    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required());

    $validator = new RowValidator;
    expect($validator->validate($config, ['title' => '', 'slug' => '']))->toHaveCount(1);

    $other = new ImportConfiguration;
    $other->field('slug');

    expect($validator->validate($other, ['title' => '', 'slug' => '']))->toBe([]);
});

test('messages use the translated label', function () {
    app('translator')->addLines(['*.Post title' => 'Título do post'], 'en');

    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required()->label('Post title'));

    expect((new RowValidator)->validate($config, ['title' => '']))->toBe(['The Título do post field is required.']);
});

test('it can report multiple failing fields', function () {
    $config = new ImportConfiguration;
    $config->field('title', fn ($field) => $field->required());
    $config->field('slug', fn ($field) => $field->required()->rules(['alpha']));

    $validator = new RowValidator;

    $messages = $validator->validate($config, ['title' => '', 'slug' => '123']);

    expect($messages)->toHaveCount(2);
});

test('a field an exclude rule left out of one row is still checked in the rows after it', function () {
    $config = new ImportConfiguration;
    $config->field('title');
    $config->field('slug', fn ($field) => $field->rules(['exclude_if:title,skip', 'integer']));

    $validator = new RowValidator;

    expect($validator->validate($config, ['title' => 'x', 'slug' => 'abc']))->toHaveCount(1)
        ->and($validator->validate($config, ['title' => 'skip', 'slug' => 'abc']))->toBe([])
        ->and($validator->validate($config, ['title' => 'x', 'slug' => 'abc']))->toHaveCount(1);
});
