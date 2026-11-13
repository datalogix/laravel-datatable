<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Datalogix\DataTable\Tests\Fixtures\ComputedPostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Container\BindingResolutionException;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

class DataTableBuilderResolverSubBuilder extends DataTableBuilder {}

class DataTableBuilderResolverNotABuilder
{
    public bool $mounted = false;

    public function posts(): string
    {
        return 'not-a-data-table-builder';
    }

    public function mount(): void
    {
        $this->mounted = true;
    }

    public function untyped()
    {
        return DataTableBuilder::make(key: 'untyped');
    }

    public function union(): DataTableBuilder|string
    {
        return DataTableBuilder::make(key: 'union');
    }

    public function nullable(): ?DataTableBuilder
    {
        return null;
    }

    public static function staticTable(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'static');
    }

    public function withParameter(string $type): DataTableBuilder
    {
        return DataTableBuilder::make(key: $type);
    }

    public function withOptionalParameter(string $type = 'optional'): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'withOptionalParameter');
    }

    public function subclass(): DataTableBuilderResolverSubBuilder
    {
        return DataTableBuilderResolverSubBuilder::make(key: 'subclass');
    }

    protected function hidden(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'hidden');
    }
}

class DataTableBuilderResolverTest extends TestCase
{
    public function test_it_resolves_the_builder_returned_by_a_plain_public_method_matching_the_key(): void
    {
        $builder = DataTableBuilderResolver::resolve(new PostsTable, 'posts');

        $this->assertInstanceOf(DataTableBuilder::class, $builder);
        $this->assertSame('posts', $builder->key);
    }

    public function test_it_throws_when_the_key_names_a_method_that_does_not_exist_on_the_component(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [missing] is not defined on the component.');

        DataTableBuilderResolver::resolve(new PostsTable, 'missing');
    }

    public function test_a_key_spelled_in_another_case_than_the_method_is_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [POSTS] is not defined on the component.');

        DataTableBuilderResolver::resolve(new PostsTable, 'POSTS');
    }

    public function test_a_key_spelled_in_another_case_than_a_computed_method_is_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [POSTS] is not defined on the component.');

        DataTableBuilderResolver::resolve(new ComputedPostsTable, 'POSTS');
    }

    public function test_the_browser_cant_call_a_method_taking_a_builder(): void
    {
        $this->expectException(BindingResolutionException::class);

        Livewire::test(PostsTable::class)->call('resolveDataTableState');
    }

    public function test_it_throws_when_the_method_exists_but_does_not_return_a_data_table_builder(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] must be a public method without required parameters declaring a DataTableBuilder return type.');

        DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'posts');
    }

    public function test_a_key_naming_another_method_never_runs_it(): void
    {
        $component = new DataTableBuilderResolverNotABuilder;

        try {
            DataTableBuilderResolver::resolve($component, 'mount');
            $this->fail('mount() should have been refused.');
        } catch (LogicException) {
            $this->assertFalse($component->mounted);
        }
    }

    #[DataProvider('refusedMethods')]
    public function test_only_a_public_instance_method_declaring_a_builder_return_type_is_accepted(string $key): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Data table [{$key}] must be a public method without required parameters declaring a DataTableBuilder return type.");

        DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, $key);
    }

    public static function refusedMethods(): array
    {
        return [
            'no return type' => ['untyped'],
            'a union return type' => ['union'],
            'a nullable return type' => ['nullable'],
            'a static method' => ['staticTable'],
            'a protected method' => ['hidden'],
            'a required parameter' => ['withParameter'],
        ];
    }

    public function test_a_method_declaring_a_subclass_of_the_builder_is_accepted(): void
    {
        $builder = DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'subclass');

        $this->assertInstanceOf(DataTableBuilderResolverSubBuilder::class, $builder);
        $this->assertSame('subclass', $builder->key);
    }

    public function test_a_method_whose_parameters_are_all_optional_is_accepted(): void
    {
        $builder = DataTableBuilderResolver::resolve(new DataTableBuilderResolverNotABuilder, 'withOptionalParameter');

        $this->assertSame('withOptionalParameter', $builder->key);
    }

    public function test_it_reads_a_computed_method_as_a_property_instead_of_calling_it_directly(): void
    {
        $component = Livewire::test(ComputedPostsTable::class)->instance();

        $builder = DataTableBuilderResolver::resolve($component, 'posts');

        $this->assertInstanceOf(DataTableBuilder::class, $builder);
        $this->assertSame('posts', $builder->key);
    }

    public function test_a_computed_builder_is_built_once_per_request_even_when_an_action_resolves_it_too(): void
    {
        $test = Livewire::test(ComputedPostsTable::class);

        ComputedPostsTable::$builds = 0;

        try {
            // The action resolves the table, then the render reads it again: both get the same computed builder.
            $test->call('sortDataTableBy', 'posts', 'title');

            $this->assertSame(1, ComputedPostsTable::$builds);
        } finally {
            ComputedPostsTable::$builds = 0;
        }
    }
}
