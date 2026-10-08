<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * Modals listen for their name on the whole document: two components on one page, each with a posts()
 * table, must not open each other's confirm, export or import modal.
 */
class DataTableModalNameTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_a_modal_name_carries_the_component_id_and_the_table_key(): void
    {
        $component = Livewire::test(PostsTable::class)->instance();

        $this->assertSame(
            "datatable-export-{$component->getId()}-posts",
            $component->dataTableModalName('export', $component->posts()),
        );
    }

    public function test_two_components_with_the_same_table_get_different_modal_names(): void
    {
        $first = Livewire::test(PostsTable::class)->instance();
        $second = Livewire::test(PostsTable::class)->instance();

        $this->assertNotSame(
            $first->dataTableModalName('confirm', $first->posts()),
            $second->dataTableModalName('confirm', $second->posts()),
        );
    }

    public function test_the_modals_are_rendered_and_opened_by_their_scoped_name(): void
    {
        $test = Livewire::test(PostsTable::class);
        $component = $test->instance();
        $html = html_entity_decode($test->html(), ENT_QUOTES);

        foreach (['confirm', 'export', 'import'] as $modal) {
            $name = $component->dataTableModalName($modal, $component->posts());

            $this->assertStringContainsString("name=\"{$name}\"", $html);
            $this->assertStringContainsString("{ name: '{$name}' }", $html);
        }
    }
}
