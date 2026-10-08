<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class DataTableBuilderNamingTest extends TestCase
{
    public function test_unnamed_builders_get_a_unique_name_derived_from_their_key(): void
    {
        $first = $this->firstTable();
        $second = $this->secondTable();

        $this->assertNotSame($first->name, $second->name);
        $this->assertSame($first->key, $first->name);
        $this->assertSame($second->key, $second->name);
        $this->assertSame('firstTable', $first->key);
        $this->assertSame('secondTable', $second->key);
    }

    public function test_an_explicit_name_is_kept_as_is(): void
    {
        $builder = DataTableBuilder::make(name: 'custom', key: 'irrelevant')->for(Post::class);

        $this->assertSame('custom', $builder->name);
    }

    protected function firstTable(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class);
    }

    protected function secondTable(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class);
    }
}
