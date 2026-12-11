<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('it defaults to no records found', function () {
    $builder = DataTableBuilder::make(key: 'empty-message-default')->for(Post::class);

    expect($builder->getEmptyMessage())->toBe('No records found.');
});

test('the default comes from config', function () {
    config(['datatable.empty_message' => 'Nothing yet.']);

    expect(DataTableBuilder::make(key: 'empty-message-config')->getEmptyMessage())->toBe('Nothing yet.');
});

test('it can be overridden', function () {
    $builder = DataTableBuilder::make(key: 'empty-message-custom')
        ->for(Post::class)
        ->emptyMessage('Nothing here.');

    expect($builder->getEmptyMessage())->toBe('Nothing here.');
});
