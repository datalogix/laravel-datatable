<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use LogicException;
use ReflectionMethod;

class DataTableBuilderTest extends TestCase
{
    public function test_it_throws_when_no_key_can_be_derived_from_a_closure_call_site(): void
    {
        $fn = function () {
            return DataTableBuilder::make();
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to automatically determine a unique key for this data table.');

        $fn();
    }

    public function test_an_explicit_key_avoids_the_closure_derivation_exception(): void
    {
        $builder = $this->makeFromClosure();

        $this->assertSame('explicit-key', $builder->key);
        $this->assertSame('explicit-key', $builder->name);
    }

    public function test_a_name_with_a_dot_is_refused_with_a_name_that_works_instead(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table name [admin.users] can\'t contain a dot: name it like [admin_users] instead.');

        DataTableBuilder::make(name: 'admin.users', key: 'users');
    }

    public function test_a_key_with_a_dot_and_no_name_is_refused_too_since_the_name_comes_from_it(): void
    {
        $this->expectException(LogicException::class);

        DataTableBuilder::make(key: 'admin.users');
    }

    protected function makeFromClosure(): DataTableBuilder
    {
        $fn = fn () => DataTableBuilder::make(key: 'explicit-key');

        return $fn();
    }

    public function test_resolve_calling_function_returns_null_when_the_call_stack_is_exhausted(): void
    {
        // debug_backtrace() can never actually return an empty array from any
        // real call site reachable in a test (there is always at least a
        // PHPUnit-internal frame above make()/__construct()), so this forces
        // it via a namespaced override - see tests/Support/OverrideFlags.php.
        $builder = DataTableBuilder::make(key: 'reflection-target');
        $method = new ReflectionMethod($builder, 'resolveCallingFunction');

        OverrideFlags::$emptyBacktrace = true;

        try {
            $this->assertNull($method->invoke($builder));
        } finally {
            OverrideFlags::$emptyBacktrace = false;
        }
    }

    public function test_a_closure_named_the_way_php_before_8_4_names_it_gets_no_key(): void
    {
        // PHP 8.2 and 8.3 name a closure in a namespace Namespace\{closure}; 8.4 names it {closure:file:line}.
        $builder = DataTableBuilder::make(key: 'reflection-target');
        $method = new ReflectionMethod($builder, 'deriveKey');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to automatically determine a unique key for this data table.');

        $method->invoke($builder, 'App\Livewire\{closure}', null);
    }

    public function test_to_html_throws_outside_of_a_livewire_render_cycle(): void
    {
        $builder = DataTableBuilder::make(key: 'unit-builder-no-livewire')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must be rendered inside a Livewire component');

        $builder->toHtml();
    }

    public function test_to_html_renders_non_empty_html_inside_a_livewire_render_cycle(): void
    {
        $livewireComponent = Livewire::test(PostsTable::class)->instance();

        // Simulate being inside a Livewire render cycle by pushing the
        // component onto Livewire's internal component stack, the same
        // way Livewire itself does around mount()/render(). This lets us
        // exercise DataTableBuilder::toHtml() directly, since it relies on
        // Livewire::current() resolving to a component that uses
        // InteractsWithDataTable.
        HandleComponents::$componentStack[] = $livewireComponent;

        try {
            $builder = DataTableBuilder::make(key: 'unit-builder-with-livewire')
                ->for(Post::class)
                ->column(TextColumn::make('title'));

            $html = $builder->toHtml();

            $this->assertNotSame('', $html);
            $this->assertStringContainsString('<tk:table.columns.row>', $html);
        } finally {
            array_pop(HandleComponents::$componentStack);
        }
    }

    public function test___to_string_renders_non_empty_html_inside_a_livewire_render_cycle(): void
    {
        $livewireComponent = Livewire::test(PostsTable::class)->instance();

        HandleComponents::$componentStack[] = $livewireComponent;

        try {
            $builder = DataTableBuilder::make(key: 'unit-builder-tostring')
                ->for(Post::class)
                ->column(TextColumn::make('title'));

            $html = (string) $builder;

            $this->assertNotSame('', $html);
            $this->assertStringContainsString('<tk:table.columns.row>', $html);
        } finally {
            array_pop(HandleComponents::$componentStack);
        }
    }

    public function test_max_selection_comes_from_the_config_and_can_be_overridden_per_table(): void
    {
        $this->assertSame(1000, DataTableBuilder::make(key: 'max-selection-default')->getMaxSelection());

        config(['datatable.max_selection' => null]);
        $this->assertNull(DataTableBuilder::make(key: 'max-selection-off')->getMaxSelection());

        $builder = DataTableBuilder::make(key: 'max-selection-custom');
        $this->assertSame(50, $builder->maxSelection(50)->getMaxSelection());
        $this->assertSame(1, $builder->maxSelection(0)->getMaxSelection());
        $this->assertNull($builder->maxSelection(null)->getMaxSelection());
    }

    public function test_two_columns_with_the_same_name_are_refused(): void
    {
        $builder = DataTableBuilder::make(key: 'duplicate-columns')->column(TextColumn::make('title'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table already has a column named [title]. Give each column its own name.');

        $builder->column(TextColumn::make('title', 'Another label'));
    }
}
