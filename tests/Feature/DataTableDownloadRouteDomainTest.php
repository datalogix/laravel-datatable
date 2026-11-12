<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class DataTableDownloadRouteDomainTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('datatable.download.domain', 'files.example.test');
    }

    public function test_the_download_route_follows_the_configured_domain(): void
    {
        $route = Route::getRoutes()->getByName('datatable.download');

        $this->assertSame('files.example.test', $route->getDomain());
        $this->assertSame('http://files.example.test/datatable/download/export/abc', route('datatable.download', ['type' => 'export', 'id' => 'abc']));
    }
}
