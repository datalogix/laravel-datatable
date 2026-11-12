<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class DataTableDownloadRouteTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('datatable.download.prefix', '/files/');
        $app['config']->set('datatable.download.middleware', ['web', 'auth']);
    }

    public function test_the_download_route_follows_the_configured_prefix_and_middleware(): void
    {
        $route = Route::getRoutes()->getByName('datatable.download');

        $this->assertSame('files/download/{type}/{id}', $route->uri());
        $this->assertSame(['web', 'auth', 'signed:relative'], $route->middleware());
    }

    public function test_the_download_route_only_serves_exports_and_imports(): void
    {
        $this->get('/files/download/other/abc')->assertNotFound();
    }
}
