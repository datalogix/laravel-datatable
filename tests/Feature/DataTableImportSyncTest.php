<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Livewire\Component;
use Livewire\Livewire;
use RuntimeException;

/**
 * An import runs in the request itself, so the modal shows the result at once. With $config->async($rows), a
 * file of that many rows or more goes to the queue instead.
 */
class DataTableImportSyncTest extends TestCase
{
    public function test_a_file_under_the_threshold_is_imported_right_away(): void
    {
        Livewire::test(PostsImportedAsyncFromThree::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts')
            ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
            ->assertSet('dataTableImportJobs.posts.status.created', 2);

        $this->assertSame(['One', 'Two'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_a_file_at_the_threshold_goes_to_the_queue(): void
    {
        Bus::fake();

        Livewire::test(PostsImportedAsyncFromThree::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\nThree\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts')
            ->assertSet('dataTableImportJobs.posts.status', null);

        Bus::assertDispatched(ImportDataTableJob::class);
        Bus::assertNotDispatchedSync(ImportDataTableJob::class);
    }

    public function test_a_file_that_cannot_be_counted_goes_to_the_queue_to_report_why(): void
    {
        Bus::fake();

        // Prepared with a sound file, then swapped for one whose rows can't be read.
        Livewire::test(PostsImportedAsyncFromThree::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,title\nOne,Two\n"))
            ->call('runDataTableImport', 'posts');

        Bus::assertDispatched(ImportDataTableJob::class);
    }

    public function test_without_a_threshold_every_import_runs_right_away_like_an_export(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\nThree\nFour\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts')
            ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
            ->assertSet('dataTableImportJobs.posts.status.created', 4);
    }

    public function test_an_import_that_fails_in_the_request_shows_as_failed_instead_of_breaking_it(): void
    {
        $this->app->bind(DataTableImporter::class, fn () => throw new RuntimeException('boom'));

        Livewire::test(PostsImportedAsyncFromThree::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts')
            ->assertOk()
            ->assertSet('dataTableImportJobs.posts.status.status', 'failed');
    }

    public function test_a_listener_that_throws_leaves_the_import_finished(): void
    {
        Event::listen(DataTableImportFinished::class, fn () => throw new RuntimeException('boom'));

        Livewire::test(PostsImportedAsyncFromThree::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts')
            ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
            ->assertSet('dataTableImportJobs.posts.status.created', 1);
    }
}

class PostsImportedAsyncFromThree extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->async(3));
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}
