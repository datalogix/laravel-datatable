<?php

namespace Datalogix\DataTable\Tests\Unit\View\Components;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\PlainLivewireComponent;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use LogicException;

class DataTableTest extends TestCase
{
    public function test_make_view_throws_when_the_current_livewire_component_does_not_use_interacts_with_data_table(): void
    {
        $plainComponent = Livewire::test(PlainLivewireComponent::class)->instance();

        HandleComponents::$componentStack[] = $plainComponent;

        try {
            $builder = DataTableBuilder::make(key: 'plain-component-guard')->for(Post::class);

            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('The Livewire component must use InteractsWithDataTable to render <x-datatable>.');

            $builder->toHtml();
        } finally {
            array_pop(HandleComponents::$componentStack);
        }
    }
}
