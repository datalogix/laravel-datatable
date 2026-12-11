<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('it is on by default', function () {
    $builder = DataTableBuilder::make(key: 'loading-default')->for(Post::class);

    expect($builder->getLoading())->toBeTrue();
});

test('the default comes from config', function () {
    config(['datatable.loading' => 'spinner']);

    expect(DataTableBuilder::make(key: 'loading-config')->getLoading())->toBe('spinner');
});

test('it can be disabled', function () {
    $builder = DataTableBuilder::make(key: 'loading-disabled')
        ->for(Post::class)
        ->loading(false);

    expect($builder->getLoading())->toBeFalse();
});

test('it accepts a custom indicator string', function () {
    $builder = DataTableBuilder::make(key: 'loading-custom')
        ->for(Post::class)
        ->loading('spinner');

    expect($builder->getLoading())->toBe('spinner');
});
