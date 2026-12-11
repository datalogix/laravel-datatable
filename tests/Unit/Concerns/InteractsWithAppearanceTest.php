<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('dense, striped and sticky header are off by default', function () {
    $builder = DataTableBuilder::make(key: 'appearance-default')->for(Post::class);

    expect([$builder->isDense(), $builder->isStriped(), $builder->hasStickyHeader()])->toBe([false, false, false]);
});

test('dense, striped and sticky header become table attributes', function () {
    $builder = DataTableBuilder::make(key: 'appearance-on')->for(Post::class)->dense()->striped()->stickyHeader();

    expect([$builder->isDense(), $builder->isStriped(), $builder->hasStickyHeader()])->toBe([true, true, true])
        ->and($builder->getAttributes())->toMatchArray(['dense' => true, 'striped' => true, 'sticky' => true]);

    $builder->dense(false)->striped(false)->stickyHeader(false);

    expect([$builder->isDense(), $builder->isStriped(), $builder->hasStickyHeader()])->toBe([false, false, false]);
});
