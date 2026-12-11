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

uses(TestCase::class);

test('a file under the threshold is imported right away', function () {
    Livewire::test(PostsImportedAsyncFromThree::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
        ->assertSet('dataTableImportJobs.posts.status.created', 2);

    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['One', 'Two']);
});

test('a file at the threshold goes to the queue', function () {
    Bus::fake();

    Livewire::test(PostsImportedAsyncFromThree::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\nThree\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs.posts.status', null);

    Bus::assertDispatched(ImportDataTableJob::class);
    Bus::assertNotDispatchedSync(ImportDataTableJob::class);
});

test('a file that cannot be counted goes to the queue to report why', function () {
    Bus::fake();

    // Prepared with a sound file, then swapped for one whose rows can't be read.
    Livewire::test(PostsImportedAsyncFromThree::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,title\nOne,Two\n"))
        ->call('runDataTableImport', 'posts');

    Bus::assertDispatched(ImportDataTableJob::class);
    Bus::assertNotDispatchedSync(ImportDataTableJob::class);
});

test('without a threshold every import runs right away like an export', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\nTwo\nThree\nFour\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
        ->assertSet('dataTableImportJobs.posts.status.created', 4);
});

test('an import that fails in the request shows as failed instead of breaking it', function () {
    $this->app->bind(DataTableImporter::class, fn () => throw new RuntimeException('boom'));

    Livewire::test(PostsImportedAsyncFromThree::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertOk()
        ->assertSet('dataTableImportJobs.posts.status.status', 'failed');
});

test('a listener that throws leaves the import finished', function () {
    Event::listen(DataTableImportFinished::class, fn () => throw new RuntimeException('boom'));

    Livewire::test(PostsImportedAsyncFromThree::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nOne\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.status', 'finished')
        ->assertSet('dataTableImportJobs.posts.status.created', 1);
});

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
