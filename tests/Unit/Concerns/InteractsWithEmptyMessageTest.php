<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class InteractsWithEmptyMessageTest extends TestCase
{
    public function test_it_defaults_to_no_records_found(): void
    {
        $builder = DataTableBuilder::make(key: 'empty-message-default')->for(Post::class);

        $this->assertSame('No records found.', $builder->getEmptyMessage());
    }

    public function test_the_default_comes_from_config(): void
    {
        config(['datatable.empty_message' => 'Nothing yet.']);

        $this->assertSame('Nothing yet.', DataTableBuilder::make(key: 'empty-message-config')->getEmptyMessage());
    }

    public function test_it_can_be_overridden(): void
    {
        $builder = DataTableBuilder::make(key: 'empty-message-custom')
            ->for(Post::class)
            ->emptyMessage('Nothing here.');

        $this->assertSame('Nothing here.', $builder->getEmptyMessage());
    }
}
