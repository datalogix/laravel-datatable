<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Exceptions\UnreadableFileException;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;

uses(TestCase::class);

beforeEach(function () {
    $this->tempPaths = [];
});

function tempPath(string $path): string
{
    test()->target->tempPaths[] = $path;

    return $path;
}

afterEach(function () {
    foreach ($this->tempPaths as $path) {
        is_dir($path) ? File::deleteDirectory($path) : @unlink($path);
    }

    $this->tempPaths = [];

});

test('ensure parent directory exists is a no op for a generic stream wrapper path', function () {
    // s3:// is a stream-wrapper scheme other than file://: there is no directory to create.
    File::shouldReceive('ensureDirectoryExists')->never();

    LocalPath::ensureParentDirectoryExists('s3://bucket/nested/key.csv');
});

test('ensure parent directory exists still processes a file stream wrapper path', function () {
    $root = tempPath(sys_get_temp_dir().'/local-path-test-'.uniqid());
    $nestedFile = $root.'/nested/dir/file.csv';

    $this->assertDirectoryDoesNotExist($root.'/nested/dir');

    LocalPath::ensureParentDirectoryExists('file://'.$nestedFile);

    expect($root.'/nested/dir')->toBeDirectory();
});

test('ensure parent directory exists creates the destination directory for a plain local path', function () {
    $root = tempPath(sys_get_temp_dir().'/local-path-test-'.uniqid());
    $nestedFile = $root.'/nested/dir/file.csv';

    $this->assertDirectoryDoesNotExist($root.'/nested/dir');

    LocalPath::ensureParentDirectoryExists($nestedFile);

    expect($root.'/nested/dir')->toBeDirectory();
});

test('is local disk is true when the driver is unset', function () {
    config(['filesystems.disks.unset-disk' => []]);

    expect(LocalPath::isLocalDisk('unset-disk'))->toBeTrue();
});

test('is local disk is true when the driver is explicitly local', function () {
    config(['filesystems.disks.explicit-local-disk.driver' => 'local']);

    expect(LocalPath::isLocalDisk('explicit-local-disk'))->toBeTrue();
});

test('is local disk is false for any other driver', function () {
    config(['filesystems.disks.test-disk.driver' => 's3']);

    expect(LocalPath::isLocalDisk('test-disk'))->toBeFalse();
});

test('materialize returns the storage path directly for a local disk without creating a temp file', function () {
    Storage::fake('local');
    Storage::disk('local')->put('datatable-exports/source.csv', 'title,slug\nHello,hello\n');

    $before = glob(sys_get_temp_dir().'/datatable-*') ?: [];

    $path = LocalPath::materialize(Storage::disk('local'), 'local', 'datatable-exports/source.csv');

    $after = glob(sys_get_temp_dir().'/datatable-*') ?: [];

    expect($path)->toBe(Storage::disk('local')->path('datatable-exports/source.csv'));
    expect($after)->toBe($before);
});

test('materialize downloads a remote disk file into a new temp file with matching content', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    $content = "title,slug\nHello,hello\n";
    Storage::disk('remote')->put('datatable-imports/source.csv', $content);

    $localPath = tempPath(LocalPath::materialize(Storage::disk('remote'), 'remote', 'datatable-imports/source.csv'));

    $this->assertNotSame(Storage::disk('remote')->path('datatable-imports/source.csv'), $localPath);
    expect(realpath($localPath))->toStartWith(realpath(sys_get_temp_dir()));
    expect($localPath)->toBeFile();
    expect(file_get_contents($localPath))->toBe($content);
});

test('materialize fails instead of importing an empty file when the remote disk gives no stream', function () {
    config(['filesystems.disks.unreadable.driver' => 's3']);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('readStream')->andReturnNull();

    $this->expectException(UnreadableFileException::class);
    $this->expectExceptionMessage('The file [datatable-imports/x.csv] on the [unreadable] disk could not be read.');

    LocalPath::materialize($disk, 'unreadable', 'datatable-imports/x.csv');
});

test('materialize removes its temporary file when the copy fails', function () {
    config(['filesystems.disks.broken.driver' => 's3']);

    // A remote stream that breaks off midway, like a connection reset.
    $wrapper = new class
    {
        public mixed $context;

        public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
        {
            return true;
        }

        public function stream_read(int $count): string
        {
            throw new RuntimeException('Connection reset.');
        }

        public function stream_eof(): bool
        {
            return false;
        }

        public function stream_stat(): array
        {
            return [];
        }
    };

    stream_wrapper_register('broken-read', $wrapper::class);

    try {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('readStream')->andReturn(fopen('broken-read://source.csv', 'r'));

        $before = glob(sys_get_temp_dir().'/datatable-*') ?: [];

        try {
            LocalPath::materialize($disk, 'broken', 'datatable-imports/source.csv');
            $this->fail('The failed copy should have been rethrown.');
        } catch (RuntimeException $exception) {
            expect($exception->getMessage())->toBe('Connection reset.');
        }

        expect(glob(sys_get_temp_dir().'/datatable-*') ?: [])->toBe($before);
    } finally {
        stream_wrapper_unregister('broken-read');
    }
});

test('persist fails instead of finishing without a file when the remote disk refuses the write', function () {
    config(['filesystems.disks.unwritable.driver' => 's3']);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturnFalse();

    $localFile = tempPath(tempnam(sys_get_temp_dir(), 'local-path-persist-'));

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('The file [datatable-exports/x.csv] could not be written to the [unwritable] disk.');

    LocalPath::persist($disk, 'unwritable', 'datatable-exports/x.csv', $localFile);
});

test('persist fails when the local file to upload cannot be opened', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    try {
        LocalPath::persist(Storage::disk('remote'), 'remote', 'datatable-exports/x.csv', sys_get_temp_dir().'/local-path-missing-'.uniqid());
        $this->fail('A local file that cannot be opened should fail the upload.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('The file [datatable-exports/x.csv] could not be written to the [remote] disk.');
    }

    Storage::disk('remote')->assertMissing('datatable-exports/x.csv');
});

test('persist is a no op for a local disk', function () {
    Storage::fake('local');

    $localFile = tempPath(tempnam(sys_get_temp_dir(), 'local-path-persist-'));
    file_put_contents($localFile, 'irrelevant content');

    LocalPath::persist(Storage::disk('local'), 'local', 'datatable-exports/should-not-exist.csv', $localFile);

    Storage::disk('local')->assertMissing('datatable-exports/should-not-exist.csv');
});

test('persist uploads the local file content to the destination on a remote disk', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    $content = 'uploaded,content';
    $localFile = tempPath(tempnam(sys_get_temp_dir(), 'local-path-persist-'));
    file_put_contents($localFile, $content);

    LocalPath::persist(Storage::disk('remote'), 'remote', 'datatable-exports/destination.csv', $localFile);

    Storage::disk('remote')->assertExists('datatable-exports/destination.csv');
    expect(Storage::disk('remote')->get('datatable-exports/destination.csv'))->toBe($content);
});

test('the working path on a local disk is the file itself', function () {
    Storage::fake('local');

    expect(LocalPath::workingPath(Storage::disk('local'), 'local', 'datatable-exports/x.csv'))->toBe(Storage::disk('local')->path('datatable-exports/x.csv'));
});

test('the working path on a remote disk is a temporary file removed at shutdown', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    $path = LocalPath::workingPath(Storage::disk('remote'), 'remote', 'datatable-exports/x.csv');

    $this->assertNotSame(Storage::disk('remote')->path('datatable-exports/x.csv'), $path);
    expect($path)->toBeFile();

    LocalPath::releaseTemporaryFiles();

    $this->assertFileDoesNotExist($path);
});

test('the files left unreleased are removed at shutdown', function () {
    $left = tempPath(tempnam(sys_get_temp_dir(), 'local-path-cleanup-'));
    $released = tempPath(tempnam(sys_get_temp_dir(), 'local-path-cleanup-'));

    LocalPath::registerTemporaryFileCleanup($left);
    LocalPath::registerTemporaryFileCleanup($released);
    LocalPath::releaseTemporaryFile($released);

    $this->assertFileDoesNotExist($released);
    expect($left)->toBeFile();

    LocalPath::releaseTemporaryFiles();

    $this->assertFileDoesNotExist($left);
});

test('one shutdown function covers every temporary file', function () {
    $first = tempPath(tempnam(sys_get_temp_dir(), 'local-path-cleanup-'));
    $second = tempPath(tempnam(sys_get_temp_dir(), 'local-path-cleanup-'));
    $registered = new \ReflectionProperty(LocalPath::class, 'cleanupRegistered');
    $wasRegistered = $registered->getValue();
    $registered->setValue(null, false);

    // The override runs a shutdown function as soon as it is registered: the first file's registers it, and it
    // runs right away; the second file's must not register another one, so that file stays until shutdown.
    OverrideFlags::$runShutdownCallbacksImmediately = true;

    try {
        LocalPath::registerTemporaryFileCleanup($first);
        LocalPath::registerTemporaryFileCleanup($second);

        $this->assertFileDoesNotExist($first);
        expect($second)->toBeFile();
        expect($registered->getValue())->toBeTrue();
    } finally {
        OverrideFlags::$runShutdownCallbacksImmediately = false;
        $registered->setValue(null, $wasRegistered);
        LocalPath::releaseTemporaryFile($second);
    }
});
