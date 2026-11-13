<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\View\ComponentAttributeBag;

class InteractsWithAttributesTest extends TestCase
{
    public function test_attributes_defaults_to_the_configured_table_attributes(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-default')->for(Post::class);

        $this->assertSame(config('datatable.table'), $builder->attributes());
    }

    public function test_set_attributes_replaces_the_whole_attributes_bag(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-set')
            ->for(Post::class)
            ->setAttributes(['class' => 'foo']);

        $this->assertSame(['class' => 'foo'], $builder->attributes());
    }

    public function test_the_magic_call_method_adds_a_fluent_attribute(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-magic-call')
            ->for(Post::class)
            ->setAttributes([])
            ->class('my-class');

        $this->assertSame(['class' => 'my-class'], $builder->attributes());
    }

    public function test_the_magic_call_method_defaults_to_true_when_no_argument_is_given(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-magic-call-true')
            ->for(Post::class)
            ->setAttributes([])
            ->disabled();

        $this->assertSame(['disabled' => true], $builder->attributes());
    }

    public function test_the_magic_call_method_with_null_leaves_the_attribute_out(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-magic-call-null')
            ->for(Post::class)
            ->setAttributes([])
            ->disabled(null);

        // Null, not true: the attribute bag leaves a null attribute out of the tag.
        $this->assertSame(['disabled' => null], $builder->attributes());
        $this->assertSame('', (string) $builder->attributesBag());
    }

    public function test_the_magic_call_method_is_chainable_and_accumulates_attributes(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-magic-call-chain')
            ->for(Post::class)
            ->setAttributes([])
            ->class('foo')
            ->id('bar');

        $this->assertSame(['class' => 'foo', 'id' => 'bar'], $builder->attributes());
    }

    public function test_attributes_bag_returns_a_component_attribute_bag(): void
    {
        $builder = DataTableBuilder::make(key: 'attributes-bag')
            ->for(Post::class)
            ->setAttributes(['class' => 'foo']);

        $bag = $builder->attributesBag();

        $this->assertInstanceOf(ComponentAttributeBag::class, $bag);
        $this->assertSame('foo', $bag->get('class'));
    }
}
