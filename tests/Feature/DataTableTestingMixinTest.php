<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Testing\TestedDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\AssertionFailedError;

uses(TestCase::class);

test('a table is searched, filtered, sorted and paged by its key', function () {
    $hello = Post::create(['title' => 'Hello', 'slug' => 'greeting']);
    $bye = Post::create(['title' => 'Bye', 'slug' => 'farewell']);
    $hi = Post::create(['title' => 'Hi', 'slug' => 'greeting']);

    Livewire::test(MixinPostsTable::class)
        ->assertDataTableCount('posts', 3)
        ->searchDataTable('posts', 'H')
        ->assertDataTableSees('posts', $hello, $hi)
        ->assertDataTableDoesntSee('posts', $bye)
        ->searchDataTable('posts', '')
        ->filterDataTable('posts', 'slug', 'farewell')
        ->assertDataTableSees('posts', $bye)
        ->assertDataTableCount('posts', 1)
        ->filterDataTable('posts', 'slug', '')
        ->sortDataTable('posts', 'title')
        ->pageDataTable('posts', 2)
        ->assertDataTableSees('posts', $hi)
        ->assertDataTableDoesntSee('posts', [$bye, $hello]);
});

test('a table with its own name is found by its key too', function () {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(MixinNamedPostsTable::class)
        ->searchDataTable('posts', 'nothing')
        ->assertSet('dataTableStates.archive.search', 'nothing')
        ->assertDataTableDoesntSee('posts', $post)
        ->assertDataTableCount('posts', 0);
});

test('row and bulk actions run on records, and their visibility is checked per record', function () {
    $mine = Post::create(['title' => 'Mine']);
    $locked = Post::create(['title' => 'Locked']);

    Livewire::test(MixinPostsTable::class)
        ->assertDataTableActionVisible('posts', 'rename', $mine)
        ->assertDataTableActionHidden('posts', 'rename', $locked->getKey())
        ->callDataTableAction('posts', 'rename', $mine)
        ->callDataTableBulkAction('posts', 'delete', [$locked]);

    expect($mine->fresh()->title)->toBe('Mine, renamed')
        ->and($locked->fresh())->toBeNull();
});

test('the assertions fail with what the table lists', function () {
    $post = Post::create(['title' => 'Hello']);
    $test = Livewire::test(MixinPostsTable::class);

    expect(fn () => $test->assertDataTableDoesntSee('posts', $post))->toThrow(AssertionFailedError::class, 'Data table [posts] lists the record [1] on its current page.')
        ->and(fn () => $test->assertDataTableSees('posts', 99))->toThrow(AssertionFailedError::class, "Data table [posts] doesn't list the record [99]")
        ->and(fn () => $test->assertDataTableCount('posts', 2))->toThrow(AssertionFailedError::class, 'Data table [posts] lists 1 records, not 2.')
        ->and(fn () => $test->assertDataTableActionHidden('posts', 'rename', $post))->toThrow(AssertionFailedError::class)
        ->and(fn () => $test->assertDataTableActionVisible('posts', 'missing', $post))->toThrow(AssertionFailedError::class, 'Data table [posts] has no action named [missing].')
        ->and(fn () => $test->assertDataTableActionVisible('posts', 'rename', 99))->toThrow(AssertionFailedError::class, "Data table [posts] doesn't list that record.");
});

test('a table without pagination is counted and listed whole', function () {
    $this->createPosts(3);

    Livewire::test(MixinUnpaginatedPostsTable::class)
        ->assertDataTableCount('posts', 3)
        ->assertDataTableSees('posts', 1, '2', 3);
});

test('a component without data tables is refused', function () {
    expect(fn () => Livewire::test(MixinPlainComponent::class)->assertDataTableCount('posts', 0))
        ->toThrow(\LogicException::class, MixinPlainComponent::class.' does not use InteractsWithDataTable.');
});

test('a testing method called outside of a Livewire test is refused', function () {
    expect(fn () => TestedDataTable::testable(new \stdClass))
        ->toThrow(\LogicException::class, 'A data table testing method is called on Livewire::test().');
});

class MixinPlainComponent extends Component
{
    public function render()
    {
        return '<div></div>';
    }
}

class MixinPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->perPage(2)
            ->column(TextColumn::make('title')->searchable()->sortable())
            ->filter(SelectFilter::make('slug')->options(['greeting' => 'Greeting', 'farewell' => 'Farewell']))
            ->action(Action::make('rename')
                ->visible(fn (Post $post) => $post->title !== 'Locked')
                ->handleUsing(fn (Post $post) => $post->update(['title' => "{$post->title}, renamed"])))
            ->bulkAction(BulkAction::make('delete')->handleUsing(fn ($posts) => $posts->each->delete()));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class MixinNamedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'archive')
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class MixinUnpaginatedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->paginated(false);
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
