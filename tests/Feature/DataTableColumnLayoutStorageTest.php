<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class DataTableColumnLayoutStorageTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_the_column_layout_is_kept_under_a_key_of_its_own_component(): void
    {
        $name = app('livewire.finder')->normalizeName(PostsTable::class);

        Livewire::test(PostsTable::class)->assertSeeHtml("persist=\"datatable.{$name}.posts\"");
    }

    public function test_two_components_with_a_same_named_table_keep_separate_layouts(): void
    {
        $first = Livewire::test(PostsTable::class);
        $second = Livewire::test(PostsTableWithFilterableColumn::class);

        $firstKey = $first->instance()->dataTableStorageKey($first->instance()->posts());
        $secondKey = $second->instance()->dataTableStorageKey($second->instance()->posts());

        $this->assertNotSame($firstKey, $secondKey);
        $this->assertStringEndsWith('.posts', $firstKey);
        $this->assertStringEndsWith('.posts', $secondKey);
    }

    public function test_a_persist_key_tells_two_instances_of_one_component_apart(): void
    {
        $component = Livewire::test(PostsTable::class)->instance();
        $builder = $component->posts();

        $this->assertSame('datatable.'.$component->getName().'.posts', $component->dataTableStorageKey($builder));
        $this->assertSame('datatable.'.$component->getName().'.posts.category-1', $component->dataTableStorageKey($builder->persistKey('category-1')));
        $this->assertSame('category-1', $builder->getPersistKey());
        $this->assertNull($builder->persistKey('')->getPersistKey());
    }
}
