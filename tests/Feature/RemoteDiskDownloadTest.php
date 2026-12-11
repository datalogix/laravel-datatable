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

uses(TestCase::class);

beforeEach(function () {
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
});

test('a finished export on a remote disk is streamed and then deleted', function () {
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

    expect($response->streamedContent())->toBe("title\nHello\n");

    $this->remote->assertMissing('datatable-exports/abc.csv');
});

test('an import error report on a remote disk is streamed and then deleted', function () {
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

    expect($response->streamedContent())->toBe("row,errors\n1,failed\n");

    $this->remote->assertMissing('datatable-imports/errors.csv');
});

test('an xlsx file gets its spreadsheet content type', function () {
    $this->remote->put('report.xlsx', 'binary');

    $response = DiskDownload::once('remote', 'report.xlsx', 'report.xlsx');

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('an upper case extension still gets its content type', function () {
    $this->remote->put('REPORT.XLSX', 'binary');

    $response = DiskDownload::once('remote', 'REPORT.XLSX', 'report.xlsx');

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('an unknown extension is sent as a generic binary', function () {
    $this->remote->put('report.bin', 'binary');

    $response = DiskDownload::once('remote', 'report.bin', 'report.bin');

    expect($response->headers->get('Content-Type'))->toBe('application/octet-stream');
});

test('a file that is already gone is reported instead of sending an empty download', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The file [missing.csv] is no longer available on the [remote] disk.');

    DiskDownload::once('remote', 'missing.csv', 'missing.csv');
});

test('a file that cannot be opened is an error before the download starts', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andReturnTrue();
    $disk->shouldReceive('readStream')->andReturnNull();
    Storage::set('unreadable', $disk);

    $this->expectException(UnreadableFileException::class);
    $this->expectExceptionMessage('The file [datatable-exports/x.csv] on the [unreadable] disk could not be read.');

    DiskDownload::once('unreadable', 'datatable-exports/x.csv', 'x.csv');
});

test('a file someone else claimed meanwhile is not sent', function () {
    $this->remote->put('report.csv', 'a,b');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('was handed out already');

    DiskDownload::once('remote', 'report.csv', 'report.csv', claim: fn () => null);
});

test('the stream of a file someone else claimed is closed', function () {
    $stream = fopen('php://memory', 'r+');
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andReturnTrue();
    $disk->shouldReceive('readStream')->andReturn($stream);
    Storage::set('claimed', $disk);

    try {
        DiskDownload::once('claimed', 'report.csv', 'report.csv', claim: fn () => null);
        $this->fail('A file claimed by someone else was expected to be refused.');
    } catch (LogicException) {
        expect(is_resource($stream))->toBeFalse();
    }
});

test('the stream is closed once the file is sent', function () {
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, 'a,b');
    rewind($stream);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andReturnTrue();
    $disk->shouldReceive('readStream')->andReturn($stream);
    $disk->shouldReceive('delete')->once()->with('report.csv');
    Storage::set('sent', $disk);

    ob_start();

    try {
        DiskDownload::once('sent', 'report.csv', 'report.csv')->sendContent();
    } finally {
        $sent = ob_get_clean();
    }

    expect($sent)->toBe('a,b');
    expect(is_resource($stream))->toBeFalse();
});

test('the file is sent ignoring a user abort and the setting is restored afterwards', function () {
    stream_wrapper_register('datatable-recording', RecordingStream::class);
    $previous = ignore_user_abort(false);

    try {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnTrue();
        $disk->shouldReceive('readStream')->andReturn(fopen('datatable-recording://x', 'r'));
        $disk->shouldReceive('delete')->once();
        Storage::set('recording', $disk);

        ob_start();

        try {
            DiskDownload::once('recording', 'report.csv', 'report.csv')->sendContent();
        } finally {
            ob_end_clean();
        }

        expect(RecordingStream::$ignoreUserAbortWhileRead)->toBe('1');
        expect(ignore_user_abort())->toBe(0);
    } finally {
        ignore_user_abort((bool) $previous);
        RecordingStream::$ignoreUserAbortWhileRead = null;
        stream_wrapper_unregister('datatable-recording');
    }
});

test('a stream that fails midway keeps the file and gives it back', function () {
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

        expect($unclaimed)->toBeTrue();
    } finally {
        stream_wrapper_unregister('datatable-failing');
    }
});

test('a download the user left keeps the file and gives it back', function () {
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

    expect($unclaimed)->toBe('claim-1');
    $this->remote->assertExists('report.csv');
});

test('a download url whose file cannot be read is not found and can be asked for again', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andReturnTrue();
    $disk->shouldReceive('readStream')->andReturnNull();
    Storage::set('unreadable', $disk);

    DataTableStatusStore::start('export', 'unreadable', queued: false);
    DataTableStatusStore::finish('export', 'unreadable', ['disk' => 'unreadable', 'path' => 'datatable-exports/x.csv']);

    $this->get(DataTableDownloadController::url('export', 'unreadable'))->assertNotFound();

    expect(DataTableStatusStore::get('export', 'unreadable')['status'])->toBe('finished');
});

test('an export download that fails midway can be asked for again', function () {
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

        expect(DataTableStatusStore::get('export', 'cut')['status'])->toBe('finished');
    } finally {
        stream_wrapper_unregister('datatable-failing');
    }
});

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

/**
 * Records the `ignore_user_abort` setting in force while the download reads it.
 */
class RecordingStream
{
    public static ?string $ignoreUserAbortWhileRead = null;

    public $context;

    protected bool $read = false;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
        static::$ignoreUserAbortWhileRead = (string) ini_get('ignore_user_abort');

        if ($this->read) {
            return '';
        }

        $this->read = true;

        return 'a,b';
    }

    public function stream_eof(): bool
    {
        return $this->read;
    }

    public function stream_stat(): array
    {
        return [];
    }
}
