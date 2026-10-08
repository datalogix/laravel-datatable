<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class InteractsWithLoadingTest extends TestCase
{
    public function test_it_defaults_to_the_config_value(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-default')->for(Post::class);

        $this->assertSame(config('datatable.loading'), $builder->getLoadingIndicator());
    }

    public function test_it_can_be_disabled(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-disabled')
            ->for(Post::class)
            ->loading(false);

        $this->assertFalse($builder->getLoadingIndicator());
    }

    public function test_it_can_be_explicitly_enabled(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-enabled')
            ->for(Post::class)
            ->loading(true);

        $this->assertTrue($builder->getLoadingIndicator());
    }

    public function test_it_accepts_a_custom_indicator_string(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-custom')
            ->for(Post::class)
            ->loading('spinner');

        $this->assertSame('spinner', $builder->getLoadingIndicator());
    }
}
