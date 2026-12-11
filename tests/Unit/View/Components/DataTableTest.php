<?php

namespace Datalogix\DataTable\Tests\Unit\View\Components;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\PlainLivewireComponent;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use LogicException;

uses(TestCase::class);

test('make view throws when the current livewire component does not use interacts with data table', function () {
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
});
