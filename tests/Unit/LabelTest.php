<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Import\ImportField;
use Datalogix\DataTable\Support\Label;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('dots underscores and wildcards all become spaces', function () {
    expect(Label::fromName('author.first_name'))->toBe('Author First Name');
    expect(Label::fromName('tags.*.name'))->toBe('Tags Name');
    expect(Label::fromName('createdAt'))->toBe('Created At');
});

test('columns filters actions and import fields get the same label from the same name', function () {
    expect([
        TextColumn::make('author.first_name')->getLabel(),
        InputFilter::make('author.first_name')->getLabel(),
        Action::make('author.first_name')->getLabel(),
        ImportField::make('author.first_name')->getLabel(),
    ])->toBe([
        'Author First Name',
        'Author First Name',
        'Author First Name',
        'Author First Name',
    ]);
});
