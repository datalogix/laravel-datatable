<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('a modal name carries the component id and the table key', function () {
    $component = Livewire::test(PostsTable::class)->instance();

    expect($component->dataTableModalName('export', $component->posts()))->toBe("datatable-export-{$component->getId()}-posts");
});

test('the modals are rendered and opened by their scoped name', function () {
    $test = Livewire::test(PostsTable::class);
    $component = $test->instance();
    $html = html_entity_decode($test->html(), ENT_QUOTES);
    $names = [];

    foreach (['export', 'import'] as $modal) {
        $names[$modal] = $component->dataTableModalName($modal, $component->posts());

        $this->assertStringContainsString("name=\"{$names[$modal]}\"", $html);
    }

    // The table's methods open them by these names.
    expect($this->dataTableConfig($test->html())['modals'])->toBe($names);
});
