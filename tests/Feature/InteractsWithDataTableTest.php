<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use LogicException;

class InteractsWithDataTableTest extends TestCase
{
    public function test_resolving_a_data_table_method_that_does_not_exist_on_the_component_throws_a_logic_exception(): void
    {
        $post = Post::create(['title' => 'First post']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Livewire data table [missing] is not defined on the component.');

        Livewire::test(PostsTable::class)
            ->call('runDataTableAction', 'missing', 'approve', $post->id);
    }

    public function test_resolving_a_method_that_does_not_return_a_builder_throws_a_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Livewire data table [render] must be a public method without required parameters declaring a DataTableBuilder return type.');

        Livewire::test(PostsTable::class)
            ->call('runDataTableAction', 'render', 'approve', 1);
    }
}
