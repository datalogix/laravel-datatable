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

uses(TestCase::class, RendersTallKitStubs::class);

test('an export the user may not run is neither offered nor rendered', function () {
    $test = Livewire::test(PostsTableExportUnauthorized::class);
    $component = $test->instance();

    expect($component->posts()->canExport())->toBeFalse();
    $this->assertStringNotContainsString($component->dataTableModalName('export', $component->posts()), $test->html());
    $this->assertStringNotContainsString('prepareDataTableExport', $test->html());
});

test('an import the user may not run is neither offered nor rendered', function () {
    $test = Livewire::test(PostsTableImportUnauthorized::class);
    $component = $test->instance();

    expect($component->posts()->canImport())->toBeFalse();
    $this->assertStringNotContainsString($component->dataTableModalName('import', $component->posts()), $test->html());
});

test('an authorized export and import are offered', function () {
    $test = Livewire::test(VisibleExportImportPostsTable::class);
    $component = $test->instance();

    expect($component->posts()->canExport())->toBeTrue();
    expect($component->posts()->canImport())->toBeTrue();
    $this->assertStringContainsString($component->dataTableModalName('export', $component->posts()), $test->html());
    $this->assertStringContainsString($component->dataTableModalName('import', $component->posts()), $test->html());
});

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
