<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTableExportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableImportUnauthorized;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * A table whose authorize() denies the current user doesn't offer the export or import at all: no menu item,
 * no modal. Clicking one would only answer 403.
 */
class DataTableExportImportVisibilityTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_an_export_the_user_may_not_run_is_neither_offered_nor_rendered(): void
    {
        $test = Livewire::test(PostsTableExportUnauthorized::class);
        $component = $test->instance();

        $this->assertFalse($component->posts()->canExport());
        $this->assertStringNotContainsString($component->dataTableModalName('export', $component->posts()), $test->html());
        $this->assertStringNotContainsString('prepareDataTableExport', $test->html());
    }

    public function test_an_import_the_user_may_not_run_is_neither_offered_nor_rendered(): void
    {
        $test = Livewire::test(PostsTableImportUnauthorized::class);
        $component = $test->instance();

        $this->assertFalse($component->posts()->canImport());
        $this->assertStringNotContainsString($component->dataTableModalName('import', $component->posts()), $test->html());
    }

    public function test_an_authorized_export_and_import_are_offered(): void
    {
        $test = Livewire::test(VisibleExportImportPostsTable::class);
        $component = $test->instance();

        $this->assertTrue($component->posts()->canExport());
        $this->assertTrue($component->posts()->canImport());
        $this->assertStringContainsString($component->dataTableModalName('export', $component->posts()), $test->html());
        $this->assertStringContainsString($component->dataTableModalName('import', $component->posts()), $test->html());
    }
}

class VisibleExportImportPostsTable extends PostsTableExportUnauthorized
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->authorize(fn () => true))
            ->importable(fn ($config) => $config->authorize(fn () => true));
    }
}
