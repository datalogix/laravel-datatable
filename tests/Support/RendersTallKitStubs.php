<?php

namespace Datalogix\DataTable\Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;

/**
 * The tests don't load tallkit's service provider, which compiles `<tk:...>`
 * tags, so they normally render as inert literal markup. This rewrites them into
 * TallKitStub components, which evaluate the bound attributes.
 *
 * Compiled views are cached on disk across tests, so the cache is cleared on
 * both ends: a view compiled with the stub must never leak into a test that
 * expects the inert markup, and vice versa.
 */
trait RendersTallKitStubs
{
    protected function setUpRendersTallKitStubs(): void
    {
        Artisan::call('view:clear');

        Blade::component('tk-stub', TallKitStub::class);

        Blade::prepareStringsForCompilationUsing(fn (string $value) => preg_replace(
            ['/<tk:([\w.-]+)/', '/<\/tk:[\w.-]+\s*>/'],
            ['<x-tk-stub tk-tag="$1"', '</x-tk-stub>'],
            $value,
        ));
    }

    protected function tearDownRendersTallKitStubs(): void
    {
        Artisan::call('view:clear');
    }
}
