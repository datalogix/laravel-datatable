<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Exceptions\UnreadableFileException;
use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\DiskDownload;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Mockery;
use RuntimeException;

/**
 * On a remote disk (S3...), path() is only the object key, not a file this server can open. These use a
 * disk that behaves that way, so a download that goes through path() fails here the way it would there.
 */
class RemoteDiskDownloadTest extends TestCase
{
    protected FilesystemAdapter $remote;

    protected function setUp(): void
    {
        parent::setUp();

        $fake = Storage::fake('remote');

        $this->remote = new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig()) extends FilesystemAdapter
        {
            public function path($path)
            {
                return $path;
            }
        };

        Storage::set('remote', $this->remote);
        Bus::fake();
    }

    public function test_a_finished_export_on_a_remote_disk_is_streamed_and_then_deleted(): void
    {
        $this->remote->put('datatable-exports/abc.csv', "title\nHello\n");

        Post::create(['title' => 'Hello']);

        $test = Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');
        $exportId = $test->get('dataTableExportJobs.posts.id');

        DataTableStatusStore::finish('export', $exportId, [
            'disk' => 'remote',
            'path' => 'datatable-exports/abc.csv',
            'filename' => 'posts.csv',
        ]);

        $test->call('downloadDataTableExport', 'posts');

        $response = $this->get($test->effects['redirect'])->assertDownload('posts.csv')->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->assertSame("title\nHello\n", $response->streamedContent());

        $this->remote->assertMissing('datatable-exports/abc.csv');
    }

    public function test_an_import_error_report_on_a_remote_disk_is_streamed_and_then_deleted(): void
    {
        $this->remote->put('datatable-imports/errors.csv', "row,errors\n1,failed\n");

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');

        DataTableStatusStore::finish('import', $test->get('dataTableImportJobs.posts.id'), [
            'errorCount' => 1,
            'errorReportPath' => 'datatable-imports/errors.csv',
            'errorReportDisk' => 'remote',
        ]);

        $test->call('downloadDataTableImportErrors', 'posts');

        $response = $this->get($test->effects['redirect'])->assertDownload('import-errors.csv');

        $this->assertSame("row,errors\n1,failed\n", $response->streamedContent());

        $this->remote->assertMissing('datatable-imports/errors.csv');
    }

    public function test_an_xlsx_file_gets_its_spreadsheet_content_type(): void
    {
        $this->remote->put('report.xlsx', 'binary');

        $response = DiskDownload::once('remote', 'report.xlsx', 'report.xlsx');

        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
    }

    public function test_an_unknown_extension_is_sent_as_a_generic_binary(): void
    {
        $this->remote->put('report.bin', 'binary');

        $response = DiskDownload::once('remote', 'report.bin', 'report.bin');

        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
    }

    public function test_a_file_that_is_already_gone_is_reported_instead_of_sending_an_empty_download(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The file [missing.csv] is no longer available on the [remote] disk.');

        DiskDownload::once('remote', 'missing.csv', 'missing.csv');
    }

    public function test_a_file_that_cannot_be_opened_is_an_error_before_the_download_starts(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnTrue();
        $disk->shouldReceive('readStream')->andReturnNull();
        Storage::set('unreadable', $disk);

        $this->expectException(UnreadableFileException::class);
        $this->expectExceptionMessage('The file [datatable-exports/x.csv] on the [unreadable] disk could not be read.');

        DiskDownload::once('unreadable', 'datatable-exports/x.csv', 'x.csv');
    }

    public function test_a_file_someone_else_claimed_meanwhile_is_not_sent(): void
    {
        $this->remote->put('report.csv', 'a,b');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('was handed out already');

        DiskDownload::once('remote', 'report.csv', 'report.csv', claim: fn () => null);
    }

    public function test_a_stream_that_fails_midway_keeps_the_file_and_gives_it_back(): void
    {
        stream_wrapper_register('datatable-failing', FailingStream::class);

        try {
            $disk = Mockery::mock(Filesystem::class);
            $disk->shouldReceive('exists')->andReturnTrue();
            $disk->shouldReceive('readStream')->andReturn(fopen('datatable-failing://x', 'r'));
            $disk->shouldNotReceive('delete');
            Storage::set('failing', $disk);

            $unclaimed = false;
            $response = DiskDownload::once('failing', 'report.csv', 'report.csv', claim: fn () => true, unclaim: function () use (&$unclaimed) {
                $unclaimed = true;
            });

            ob_start();

            try {
                $response->sendContent();
                $this->fail('The stream was expected to fail.');
            } catch (RuntimeException) {
                // As the stream threw.
            } finally {
                ob_end_clean();
            }

            $this->assertTrue($unclaimed);
        } finally {
            stream_wrapper_unregister('datatable-failing');
        }
    }

    public function test_a_download_the_user_left_keeps_the_file_and_gives_it_back(): void
    {
        $this->remote->put('report.csv', 'a,b');

        $unclaimed = null;
        $response = DiskDownload::once('remote', 'report.csv', 'report.csv', claim: fn () => 'claim-1', unclaim: function ($claim) use (&$unclaimed) {
            $unclaimed = $claim;
        });

        OverrideFlags::$connectionAborted = true;
        ob_start();

        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
            OverrideFlags::$connectionAborted = false;
        }

        $this->assertSame('claim-1', $unclaimed);
        $this->remote->assertExists('report.csv');
    }

    public function test_a_download_url_whose_file_cannot_be_read_is_not_found_and_can_be_asked_for_again(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnTrue();
        $disk->shouldReceive('readStream')->andReturnNull();
        Storage::set('unreadable', $disk);

        DataTableStatusStore::start('export', 'unreadable', queued: false);
        DataTableStatusStore::finish('export', 'unreadable', ['disk' => 'unreadable', 'path' => 'datatable-exports/x.csv']);

        $this->get(DataTableDownloadController::url('export', 'unreadable'))->assertNotFound();

        $this->assertSame('finished', DataTableStatusStore::get('export', 'unreadable')['status']);
    }

    public function test_an_export_download_that_fails_midway_can_be_asked_for_again(): void
    {
        stream_wrapper_register('datatable-failing', FailingStream::class);

        try {
            $disk = Mockery::mock(Filesystem::class);
            $disk->shouldReceive('exists')->andReturnTrue();
            $disk->shouldReceive('readStream')->andReturn(fopen('datatable-failing://x', 'r'));
            $disk->shouldNotReceive('delete');
            Storage::set('failing', $disk);

            DataTableStatusStore::start('export', 'cut', queued: false);
            DataTableStatusStore::finish('export', 'cut', ['disk' => 'failing', 'path' => 'datatable-exports/cut.csv']);

            $response = $this->get(DataTableDownloadController::url('export', 'cut'));

            ob_start();

            try {
                $response->baseResponse->sendContent();
                $this->fail('The stream was expected to fail.');
            } catch (RuntimeException) {
                // As the stream threw.
            } finally {
                ob_end_clean();
            }

            $this->assertSame('finished', DataTableStatusStore::get('export', 'cut')['status']);
        } finally {
            stream_wrapper_unregister('datatable-failing');
        }
    }
}

class FailingStream
{
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
        throw new RuntimeException('The disk went away.');
    }

    public function stream_eof(): bool
    {
        return false;
    }

    public function stream_stat(): array
    {
        return [];
    }
}
