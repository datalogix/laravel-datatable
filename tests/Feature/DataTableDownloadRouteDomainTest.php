<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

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

    public function test_the_signed_url_points_at_the_configured_domain_and_is_served_there(): void
    {
        Storage::fake('local')->put('datatable-exports/abc.csv', "title\nHello\n");
        DataTableStatusStore::start('export', 'abc', queued: false);
        DataTableStatusStore::finish('export', 'abc', ['path' => 'datatable-exports/abc.csv', 'filename' => 'posts.csv']);

        $url = DataTableDownloadController::url('export', 'abc');

        $this->assertStringStartsWith('http://files.example.test/datatable/download/export/abc?expires=', $url);
        $this->get(str_replace('http://files.example.test', 'http://localhost', $url))->assertNotFound();
        $this->get(str_replace('abc?', 'abd?', $url))->assertForbidden();
        $this->get($url)->assertDownload('posts.csv');
    }
}
