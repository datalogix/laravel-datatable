<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\UpsertStrategy;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use InvalidArgumentException;

uses(TestCase::class);

test('the primary key is always excluded regardless of only', function () {
    $config = new ImportConfiguration(
        [TextColumn::make('id'), TextColumn::make('title'), TextColumn::make('slug')],
        fn (): string => 'id',
    );

    $config->only(['id', 'title']);

    expect(array_keys($config->getFields()))->toBe(['title']);
});

test('the primary key is always excluded regardless of except', function () {
    $config = new ImportConfiguration(
        [TextColumn::make('id'), TextColumn::make('title'), TextColumn::make('slug')],
        fn (): string => 'id',
    );

    $config->except(['slug']);

    expect(array_keys($config->getFields()))->toBe(['title']);
});

test('only restricts fields to the given names', function () {
    $config = new ImportConfiguration([
        TextColumn::make('title'),
        TextColumn::make('slug'),
    ]);

    $config->only(['slug']);

    expect(array_keys($config->getFields()))->toBe(['slug']);
});

test('except removes the given names', function () {
    $config = new ImportConfiguration([
        TextColumn::make('title'),
        TextColumn::make('slug'),
    ]);

    $config->except(['slug']);

    expect(array_keys($config->getFields()))->toBe(['title']);
});

test('primary key returns null without a resolver', function () {
    $config = new ImportConfiguration([TextColumn::make('title')]);

    expect($config->getPrimaryKey())->toBeNull();
});

test('chunk size defaults from config and is clamped to a minimum of one', function () {
    config(['datatable.import.chunk_size' => 0]);

    $config = new ImportConfiguration;

    expect($config->getChunkSize())->toBe(1);
});

test('chunk size uses the configured default when positive', function () {
    config(['datatable.import.chunk_size' => 50]);

    $config = new ImportConfiguration;

    expect($config->getChunkSize())->toBe(50);
});

test('the explicit chunk size setter is also clamped to a minimum of one', function () {
    $config = new ImportConfiguration;

    $config->chunkSize(-5);

    expect($config->getChunkSize())->toBe(1);
});

test('the explicit chunk size setter accepts a valid size', function () {
    $config = new ImportConfiguration;

    $config->chunkSize(25);

    expect($config->getChunkSize())->toBe(25);
});

test('upsert configures strategy keys columns and fast flag together', function () {
    $config = new ImportConfiguration;

    $config->upsert(uniqueBy: ['email'], updateColumns: ['title', 'slug'], fast: true);

    expect($config->getStrategy())->toBe(UpsertStrategy::Upsert);
    expect($config->getUpsertKeys())->toBe(['email']);
    expect($config->getUpsertColumns())->toBe(['title', 'slug']);
    expect($config->isFastUpsert())->toBeTrue();
});

test('upsert defaults update columns to null and fast to false', function () {
    $config = new ImportConfiguration;

    $config->upsert(uniqueBy: ['email']);

    expect($config->getStrategy())->toBe(UpsertStrategy::Upsert);
    expect($config->getUpsertKeys())->toBe(['email']);
    expect($config->getUpsertColumns())->toBeNull();
    expect($config->isFastUpsert())->toBeFalse();
});

test('upsert refuses an empty unique by', function () {
    $this->expectException(InvalidArgumentException::class);

    (new ImportConfiguration)->upsert(uniqueBy: []);
});

test('strategy defaults to create only', function () {
    $config = new ImportConfiguration;

    expect($config->getStrategy())->toBe(UpsertStrategy::CreateOnly);
    expect($config->getUpsertKeys())->toBe([]);
});

test('authorized returns true when no callback is set', function () {
    $config = new ImportConfiguration;

    expect($config->isAuthorized())->toBeTrue();
});

test('authorized delegates to the configured callback with its arguments', function () {
    $config = new ImportConfiguration;
    $received = null;

    $config->authorize(function ($user) use (&$received) {
        $received = $user;

        return $user === 'admin';
    });

    expect($config->isAuthorized('admin'))->toBeTrue();
    expect($received)->toBe('admin');
    expect($config->isAuthorized('guest'))->toBeFalse();
});

test('field adds a brand new field not derived from any column', function () {
    $config = new ImportConfiguration([TextColumn::make('title')]);

    $config->field('email', fn ($field) => $field->required());

    $fields = $config->getFields();

    expect($fields)->toHaveKey('email');
    expect($fields['email']->isRequired())->toBeTrue();
});

test('field mutates an existing field in place instead of replacing it', function () {
    $config = new ImportConfiguration([TextColumn::make('title', 'Post Title')]);

    $config->field('title', fn ($field) => $field->required());

    $field = $config->findField('title');

    // The column-derived label survives, proving it's the SAME field instance, get-or-create.
    expect($field->getLabel())->toBe('Post Title');
    expect($field->isRequired())->toBeTrue();
});

test('field without a callback still creates or keeps the field', function () {
    $config = new ImportConfiguration;

    $config->field('email');

    expect($config->getFields())->toHaveKey('email');
});

test('with mount state stores the given properties', function () {
    $config = new ImportConfiguration;

    $config->withMountState(['foo' => 'bar']);

    expect($config->getMountStateProperties())->toBe(['foo' => 'bar']);
});

test('find field returns null for an unknown field', function () {
    $config = new ImportConfiguration;

    expect($config->findField('unknown'))->toBeNull();
});

test('field called again keeps what the first call configured', function () {
    $config = new ImportConfiguration;

    $config->field('email', fn ($field) => $field->required());
    $config->field('email', fn ($field) => $field->label('E-mail'));

    $field = $config->findField('email');

    expect($field->isRequired())->toBeTrue();
    expect($field->getLabel())->toBe('E-mail');
});

test('a label set on the field wins over the columns', function () {
    $config = new ImportConfiguration([TextColumn::make('title', 'Post Title')]);

    $config->field('title', fn ($field) => $field->label('Headline'));

    expect($config->findField('title')->getLabel())->toBe('Headline');
});

test('upserting by the primary key keeps the field declared for it', function () {
    $config = new ImportConfiguration([TextColumn::make('title')], fn (): string => 'id');

    $config->upsert(uniqueBy: ['id']);
    $config->field('id', fn ($field) => $field->rules(['integer']));

    expect($config->findField('id')->getValidationRules())->toBe(['nullable', 'integer']);
});

test('a date time exported in the display timezone imports back to the stored one', function () {
    config(['app.timezone' => 'UTC']);

    $column = DateColumn::make('published_at')->timezone('America/Sao_Paulo');
    $exported = $column->exportValue((new Post(['title' => 'x']))->forceFill(['published_at' => '2026-01-01 12:00:00']));

    expect($exported)->toBe('2026-01-01 09:00:00');
    expect((new ImportConfiguration([$column]))->findField('published_at')->cast($exported))->toBe('2026-01-01 12:00:00');
});

dataset('dateCastProvider', fn () => [
    'a date alone on a date-time column is left as is' => ['published_at', '2026-01-01', '2026-01-01'],
    'a date column is not shifted' => ['born_on', '2026-01-01 09:00:00', '2026-01-01 09:00:00'],
    'a value that is not a date is left as is' => ['published_at', 'not a date', 'not a date'],
]);

test('a date column reads its value back', function (string $name, string $input, string $expected) {
    config(['app.timezone' => 'UTC']);

    $config = new ImportConfiguration([
        DateColumn::make('published_at')->timezone('America/Sao_Paulo'),
        DateColumn::make('born_on')->timezone('America/Sao_Paulo')->date(),
    ]);

    expect($config->findField($name)->cast($input))->toBe($expected);
})->with('dateCastProvider');

dataset('numberCastProvider', fn () => [
    'a decimal comma becomes a point' => ['en', 'price', '-1234,5', '-1234.5'],
    'a thousands comma is left as is' => ['en', 'price', '1,500', '1,500'],
    'a decimal point is left as is' => ['en', 'price', '1234.5', '1234.5'],
    'a text column is not a number' => ['en', 'code', '1,5', '1,5'],
    'pt_BR reads a comma as decimal' => ['pt_BR', 'price', '1,500', '1.500'],
]);

test('a number with a decimal comma imports with a point', function (string $locale, string $name, string $input, string $expected) {
    $config = new ImportConfiguration([NumberColumn::make('price'), TextColumn::make('code')]);

    app()->setLocale($locale);

    expect($config->findField($name)->cast($input))->toBe($expected);
})->with('numberCastProvider');

test('async threshold defaults to the import config', function () {
    expect((new ImportConfiguration)->getAsyncThreshold())->toBeNull();

    config(['datatable.import.async_threshold' => 20]);
    expect((new ImportConfiguration)->getAsyncThreshold())->toBe(20);
});
