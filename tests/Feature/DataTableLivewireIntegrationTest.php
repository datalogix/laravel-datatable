<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutExport;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutImport;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('the settings menu offers export and import only when the table does', function () {
    $html = livewireIntegrationHtml(PostsTable::class);

    $this->assertStringContainsString('label="Export"', $html);
    $this->assertStringContainsString('label="Import"', $html);
    $this->assertStringNotContainsString('label="Export"', livewireIntegrationHtml(PostsTableWithoutExport::class));
    $this->assertStringNotContainsString('label="Import"', livewireIntegrationHtml(PostsTableWithoutImport::class));
});

test('the settings menu offers only what the table allows', function () {
    $importOnly = livewireIntegrationHtml(PostsTableWithoutExport::class);
    $exportOnly = livewireIntegrationHtml(PostsTableWithoutImport::class);

    $this->assertStringContainsString('tooltip="Settings"', $importOnly);
    $this->assertStringContainsString('icon="upload"', $importOnly);
    $this->assertStringNotContainsString('icon="download"', $importOnly);

    $this->assertStringContainsString('tooltip="Settings"', $exportOnly);
    $this->assertStringContainsString('icon="download"', $exportOnly);
    $this->assertStringNotContainsString('icon="upload"', $exportOnly);
});

test('the settings menu separates the column items from import and export only when it has both', function () {
    $this->assertStringNotContainsString('<tk:menu.separator', livewireIntegrationHtml(PostsTable::class));

    config(['datatable.draggable_columns' => true]);

    $this->assertStringContainsString('<tk:menu.separator', livewireIntegrationHtml(PostsTable::class));
});

test('the settings button spins only while its own tables modal opens', function () {
    $this->assertStringContainsString(
        "wire:target=\"openDataTableExport('posts'),openDataTableImport('posts')\"",
        livewireIntegrationHtml(PostsTable::class),
    );
});

test('opening the export hands over the column layout on screen', function () {
    $this->assertStringContainsString("this.\$wire.\$set('dataTableExportColumnOrder', this.exportLayout ?? [], false)", DataTableScript::contents());
});

/**
 * The component as it renders through <x-datatable>, entities decoded.
 */
function livewireIntegrationHtml(string $component): string
{
    return html_entity_decode(Livewire::test($component)->assertOk()->html(), ENT_QUOTES);
}
