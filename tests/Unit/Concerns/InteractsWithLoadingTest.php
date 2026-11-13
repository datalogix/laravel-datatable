<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class InteractsWithLoadingTest extends TestCase
{
    public function test_it_is_on_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-default')->for(Post::class);

        $this->assertTrue($builder->getLoading());
    }

    public function test_the_default_comes_from_config(): void
    {
        config(['datatable.loading' => 'spinner']);

        $this->assertSame('spinner', DataTableBuilder::make(key: 'loading-config')->getLoading());
    }

    public function test_it_can_be_disabled(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-disabled')
            ->for(Post::class)
            ->loading(false);

        $this->assertFalse($builder->getLoading());
    }

    public function test_it_can_be_explicitly_enabled(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-enabled')
            ->for(Post::class)
            ->loading(true);

        $this->assertTrue($builder->getLoading());
    }

    public function test_it_accepts_a_custom_indicator_string(): void
    {
        $builder = DataTableBuilder::make(key: 'loading-custom')
            ->for(Post::class)
            ->loading('spinner');

        $this->assertSame('spinner', $builder->getLoading());
    }
}
