<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class InteractsWithEmptyMessageTest extends TestCase
{
    public function test_it_defaults_to_the_config_value(): void
    {
        $builder = DataTableBuilder::make(key: 'empty-message-default')->for(Post::class);

        $this->assertSame(config('datatable.empty_message'), $builder->getEmptyMessage());
    }

    public function test_it_can_be_overridden(): void
    {
        $builder = DataTableBuilder::make(key: 'empty-message-custom')
            ->for(Post::class)
            ->emptyMessage('Nothing here.');

        $this->assertSame('Nothing here.', $builder->getEmptyMessage());
    }
}
