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

class LocalPathTest extends TestCase
{
    public function test_ensure_parent_directory_exists_is_a_no_op_for_a_generic_stream_wrapper_path(): void
    {
        // s3:// is a stream-wrapper scheme other than file://, so this must
        // not attempt to touch the real local filesystem at all (no exception,
        // and no "bucket" directory materializes on the real disk).
        LocalPath::ensureParentDirectoryExists('s3://bucket/nested/key.csv');

        $this->assertDirectoryDoesNotExist(sys_get_temp_dir().'/bucket');
    }

    public function test_ensure_parent_directory_exists_still_processes_a_file_stream_wrapper_path(): void
    {
        $root = sys_get_temp_dir().'/local-path-test-'.uniqid();
        $nestedFile = $root.'/nested/dir/file.csv';

        $this->assertDirectoryDoesNotExist($root.'/nested/dir');

        LocalPath::ensureParentDirectoryExists('file://'.$nestedFile);

        $this->assertDirectoryExists($root.'/nested/dir');

        File::deleteDirectory($root);
    }

    public function test_ensure_parent_directory_exists_creates_the_destination_directory_for_a_plain_local_path(): void
    {
        $root = sys_get_temp_dir().'/local-path-test-'.uniqid();
        $nestedFile = $root.'/nested/dir/file.csv';

        $this->assertDirectoryDoesNotExist($root.'/nested/dir');

        LocalPath::ensureParentDirectoryExists($nestedFile);

        $this->assertDirectoryExists($root.'/nested/dir');

        File::deleteDirectory($root);
    }

    public function test_is_local_disk_is_true_when_the_driver_is_unset(): void
    {
        config(['filesystems.disks.unset-disk' => []]);

        $this->assertTrue(LocalPath::isLocalDisk('unset-disk'));
    }

    public function test_is_local_disk_is_true_when_the_driver_is_explicitly_local(): void
    {
        config(['filesystems.disks.explicit-local-disk.driver' => 'local']);

        $this->assertTrue(LocalPath::isLocalDisk('explicit-local-disk'));
    }

    public function test_is_local_disk_is_false_for_any_other_driver(): void
    {
        config(['filesystems.disks.test-disk.driver' => 's3']);

        $this->assertFalse(LocalPath::isLocalDisk('test-disk'));
    }

    public function test_materialize_returns_the_storage_path_directly_for_a_local_disk_without_creating_a_temp_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('datatable-exports/source.csv', 'title,slug\nHello,hello\n');

        $before = glob(sys_get_temp_dir().'/datatable-*') ?: [];

        $path = LocalPath::materialize(Storage::disk('local'), 'local', 'datatable-exports/source.csv');

        $after = glob(sys_get_temp_dir().'/datatable-*') ?: [];

        $this->assertSame(Storage::disk('local')->path('datatable-exports/source.csv'), $path);
        $this->assertSame($before, $after);
    }

    public function test_materialize_downloads_a_remote_disk_file_into_a_new_temp_file_with_matching_content(): void
    {
        Storage::fake('remote');
        config(['filesystems.disks.remote.driver' => 's3']);

        $content = "title,slug\nHello,hello\n";
        Storage::disk('remote')->put('datatable-imports/source.csv', $content);

        $localPath = LocalPath::materialize(Storage::disk('remote'), 'remote', 'datatable-imports/source.csv');

        $this->assertNotSame(Storage::disk('remote')->path('datatable-imports/source.csv'), $localPath);
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()), realpath($localPath));
        $this->assertFileExists($localPath);
        $this->assertSame($content, file_get_contents($localPath));

        @unlink($localPath);
    }

    public function test_materialize_fails_instead_of_importing_an_empty_file_when_the_remote_disk_gives_no_stream(): void
    {
        config(['filesystems.disks.unreadable.driver' => 's3']);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('readStream')->andReturnNull();

        $this->expectException(UnreadableFileException::class);
        $this->expectExceptionMessage('The file [datatable-imports/x.csv] on the [unreadable] disk could not be read.');

        LocalPath::materialize($disk, 'unreadable', 'datatable-imports/x.csv');
    }

    public function test_materialize_removes_its_temporary_file_when_the_copy_fails(): void
    {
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
                $this->assertSame('Connection reset.', $exception->getMessage());
            }

            $this->assertSame($before, glob(sys_get_temp_dir().'/datatable-*') ?: []);
        } finally {
            stream_wrapper_unregister('broken-read');
        }
    }

    public function test_persist_fails_instead_of_finishing_without_a_file_when_the_remote_disk_refuses_the_write(): void
    {
        config(['filesystems.disks.unwritable.driver' => 's3']);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturnFalse();

        $localFile = tempnam(sys_get_temp_dir(), 'local-path-persist-');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('The file [datatable-exports/x.csv] could not be written to the [unwritable] disk.');

            LocalPath::persist($disk, 'unwritable', 'datatable-exports/x.csv', $localFile);
        } finally {
            @unlink($localFile);
        }
    }

    public function test_persist_is_a_no_op_for_a_local_disk(): void
    {
        Storage::fake('local');

        $localFile = tempnam(sys_get_temp_dir(), 'local-path-persist-');
        file_put_contents($localFile, 'irrelevant content');

        LocalPath::persist(Storage::disk('local'), 'local', 'datatable-exports/should-not-exist.csv', $localFile);

        Storage::disk('local')->assertMissing('datatable-exports/should-not-exist.csv');

        @unlink($localFile);
    }

    public function test_persist_uploads_the_local_file_content_to_the_destination_on_a_remote_disk(): void
    {
        Storage::fake('remote');
        config(['filesystems.disks.remote.driver' => 's3']);

        $content = 'uploaded,content';
        $localFile = tempnam(sys_get_temp_dir(), 'local-path-persist-');
        file_put_contents($localFile, $content);

        LocalPath::persist(Storage::disk('remote'), 'remote', 'datatable-exports/destination.csv', $localFile);

        Storage::disk('remote')->assertExists('datatable-exports/destination.csv');
        $this->assertSame($content, Storage::disk('remote')->get('datatable-exports/destination.csv'));

        @unlink($localFile);
    }

    public function test_the_working_path_on_a_local_disk_is_the_file_itself(): void
    {
        Storage::fake('local');

        $this->assertSame(
            Storage::disk('local')->path('datatable-exports/x.csv'),
            LocalPath::workingPath(Storage::disk('local'), 'local', 'datatable-exports/x.csv'),
        );
    }

    public function test_the_working_path_on_a_remote_disk_is_a_temporary_file_removed_at_shutdown(): void
    {
        Storage::fake('remote');
        config(['filesystems.disks.remote.driver' => 's3']);

        $path = LocalPath::workingPath(Storage::disk('remote'), 'remote', 'datatable-exports/x.csv');

        $this->assertNotSame(Storage::disk('remote')->path('datatable-exports/x.csv'), $path);
        $this->assertFileExists($path);

        LocalPath::releaseTemporaryFiles();

        $this->assertFileDoesNotExist($path);
    }

    public function test_register_temporary_file_cleanup_does_not_throw_and_leaves_the_file_in_place_immediately_after(): void
    {
        // Under the real register_shutdown_function(), the cleanup only runs once
        // the PHP process ends - so right after registering it, the file must
        // still be untouched.
        $file = tempnam(sys_get_temp_dir(), 'local-path-cleanup-');

        LocalPath::registerTemporaryFileCleanup($file);

        $this->assertFileExists($file);

        @unlink($file);
    }

    public function test_the_files_left_unreleased_are_removed_at_shutdown(): void
    {
        $left = tempnam(sys_get_temp_dir(), 'local-path-cleanup-');
        $released = tempnam(sys_get_temp_dir(), 'local-path-cleanup-');

        LocalPath::registerTemporaryFileCleanup($left);
        LocalPath::registerTemporaryFileCleanup($released);
        LocalPath::releaseTemporaryFile($released);

        $this->assertFileDoesNotExist($released);
        $this->assertFileExists($left);

        LocalPath::releaseTemporaryFiles();

        $this->assertFileDoesNotExist($left);
    }

    public function test_one_shutdown_function_covers_every_temporary_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'local-path-cleanup-');
        $registered = new \ReflectionProperty(LocalPath::class, 'cleanupRegistered');
        $registered->setValue(null, false);

        // The override runs the shutdown function right away, so the one registered here runs once, now.
        OverrideFlags::$runShutdownCallbacksImmediately = true;

        try {
            LocalPath::registerTemporaryFileCleanup($file);
        } finally {
            OverrideFlags::$runShutdownCallbacksImmediately = false;
        }

        $this->assertFileDoesNotExist($file);
        $this->assertTrue($registered->getValue());
    }
}
