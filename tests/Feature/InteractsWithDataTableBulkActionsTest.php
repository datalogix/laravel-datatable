<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsAuthorizedActionsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class, RendersTallKitStubs::class);

test('running a bulk action passes all the selected records to the callback', function () {
    $first = Post::create(['title' => 'First post']);
    $second = Post::create(['title' => 'Second post']);
    Post::create(['title' => 'Untouched post']);

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete', [$first->id, $second->id])
        ->assertReturned(2);

    expect(Post::count())->toBe(1);
    expect(Post::sole()->title)->toBe('Untouched post');
});

test('running a bulk action without keys takes the selection the bulk bar set', function () {
    $first = Post::create(['title' => 'First post']);
    Post::create(['title' => 'Untouched post']);

    Livewire::test(PostsActionsTable::class)
        ->set('dataTableBulkRecordKeys', [$first->id])
        ->call('runDataTableBulkAction', 'actionsTable', 'delete')
        ->assertReturned(1);

    expect(Post::sole()->title)->toBe('Untouched post');
});

test('running a bulk action without arguments takes select all from the bulk bar', function () {
    $this->createPosts(3);

    Livewire::test(PostsActionsTable::class)
        ->set('dataTableBulkAllMatching', true)
        ->call('runDataTableBulkAction', 'actionsTable', 'count')
        ->assertReturned(3);
});

test('the selection the bulk bar set is forgotten once the action ran', function () {
    $first = Post::create(['title' => 'First post']);

    Livewire::test(PostsActionsTable::class)
        ->set('dataTableBulkRecordKeys', [$first->id])
        ->set('dataTableBulkAllMatching', true)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete')
        ->assertSet('dataTableBulkRecordKeys', [])
        ->assertSet('dataTableBulkAllMatching', false);
});

test('a bulk action without keys and no selection set is not found', function () {
    Post::create(['title' => 'First post']);

    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete')
        ->assertNotFound();

    expect(Post::count())->toBe(1);
});

test('running a bulk action with no selected records is not found', function () {
    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete', [])
        ->assertNotFound();
});

test('running a bulk action with only nonexistent record keys is not found', function () {
    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete', [999999])
        ->assertNotFound();
});

test('the confirm message is null when the bulk action has none configured', function () {
    $post = Post::create(['title' => 'First post']);

    Livewire::test(PostsActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'count', [$post->id])
        ->assertReturned(null);
});

test('requesting a confirm message for an unknown bulk action throws a logic exception', function () {
    $post = Post::create(['title' => 'First post']);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [actionsTable] has no bulk action named [missing].');

    Livewire::test(PostsActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'missing', [$post->id]);
});

test('requesting a confirm message with no selected records is not found', function () {
    Livewire::test(PostsActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [])
        ->assertNotFound();
});

test('a fixed confirm message does not load the selected records', function () {
    $post = Post::create(['title' => 'First post']);
    $test = Livewire::test(PostsActionsTable::class);

    DB::enableQueryLog();

    $test->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [$post->id])
        ->assertReturned('Are you sure you want to delete these records?');

    // The call also re-renders the table (a count and a page of rows); only the lookup of the
    // selected keys filters by them.
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, '" in ('));

    expect($queries)->toHaveCount(1);
    expect($queries->first())->toStartWith('select exists');
});

test('a fixed confirm message still refuses keys that match no record', function () {
    Livewire::test(PostsActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [999999])
        ->assertNotFound();
});

test('a confirm closure still receives the selected records', function () {
    $first = Post::create(['title' => 'A']);
    $second = Post::create(['title' => 'B']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [$first->id, $second->id])
        ->assertReturned('Archive 2?');
});

test('the confirm message without keys takes the selection the bulk bar set and forgets it', function () {
    $first = Post::create(['title' => 'A']);
    Post::create(['title' => 'B']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->set('dataTableBulkRecordKeys', [$first->id])
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive')
        ->assertReturned('Archive 1?')
        ->assertSet('dataTableBulkRecordKeys', [])
        ->assertSet('dataTableBulkAllMatching', false);
});

test('the confirm message without arguments takes select all from the bulk bar', function () {
    Post::create(['title' => 'A']);
    Post::create(['title' => 'B']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->set('dataTableBulkAllMatching', true)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive')
        ->assertReturned('Archive 2?');
});

test('a confirm closure refuses keys that match no record', function () {
    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [999999])
        ->assertNotFound();
});

test('a bulk action with a fixed or no message confirms without asking the server', function () {
    $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("runBulkAction('delete', { selectedIds, allMatching, confirm: 'Are you sure you want to delete these records?', danger: false, keepSelection: false })", $html);
    $this->assertStringContainsString("runBulkAction('count', { selectedIds, allMatching, confirm: null, danger: false, keepSelection: false })", $html);
    $this->assertStringContainsString('if (!resolveConfirm) return confirmThenRun(confirm)', DataTableScript::contents());
    $this->assertStringNotContainsString('resolveConfirm: true', $html);
    $this->assertStringContainsString('wire:target="runDataTableBulkAction(\'actionsTable\', \'delete\')"', $html);
});

test('a bulk action with a confirm or authorize closure asks the server first', function () {
    $html = html_entity_decode(Livewire::test(PostsAuthorizedActionsTable::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("runBulkAction('archive', { selectedIds, allMatching, resolveConfirm: true, danger: false, keepSelection: false })", $html);
    expect(DataTableScript::contents())
        ->toContain('.resolveDataTableBulkConfirmMessage(this.key, name)')
        ->toContain('.resolveDataTableBulkConfirmMessage(this.key, name).then(confirmThenRun)');
    $this->assertStringContainsString('wire:target="runDataTableBulkAction(\'actionsTable\', \'archive\'), resolveDataTableBulkConfirmMessage(\'actionsTable\', \'archive\')"', $html);
});

test('select all runs the bulk action on every matching record across pages', function () {
    $this->createPosts(20);

    // The table shows 15 per page: select all takes the 20 of both pages.
    Livewire::test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'count', [], true)
        ->assertReturned(20);
});

test('select all follows the current search', function () {
    Post::create(['title' => 'Keep me']);
    Post::create(['title' => 'Keep me too']);
    Post::create(['title' => 'Other']);

    Livewire::withQueryParams(['search' => ['actionsTable' => 'keep']])
        ->test(PostsActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'delete', [], true)
        ->assertReturned(2);

    expect(Post::pluck('title')->all())->toBe(['Other']);
});

test('select all with nothing matching is refused', function () {
    Livewire::test(PostsActionsTable::class)->call('runDataTableBulkAction', 'actionsTable', 'count', [], true)
        ->assertNotFound();
});

test('select all past the selection limit is refused', function () {
    foreach (['A', 'B', 'C'] as $title) {
        Post::create(['title' => $title]);
    }

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('runDataTableBulkAction', 'actionsTable', 'archive', [], true)
        ->assertStatus(422);

    expect(Post::where('slug', 'archived')->count())->toBe(0);
});

test('select all without a selection limit hands the records over lazily', function () {
    foreach (['C', 'A', 'B'] as $title) {
        Post::create(['title' => $title]);
    }

    Livewire::withQueryParams(['sort' => ['posts' => 'title']])
        ->test(PostsBulkTableWithoutSelectionLimit::class)
        ->call('runDataTableBulkAction', 'posts', 'archive', [], true)
        ->assertReturned([LazyCollection::class, 3]);

    expect(Post::pluck('slug')->all())->toBe(['archived', 'archived', 'archived']);
});

test('select all without a selection limit takes every record once whatever the sort', function () {
    // More records than one lazyById() chunk (1000): a chunk read in the sort order would skip or repeat some.
    Post::query()->insert(array_map(fn (int $i): array => ['title' => "Post {$i}"], range(1, 1001)));

    $builder = DataTableBuilder::make(key: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->maxSelection(null);

    $ids = $builder->matchingRecords(DataTableState::fromArray(['sorts' => ['title' => 'desc']]))->pluck('id');

    expect($ids->count())->toBe(1001);
    expect($ids->unique()->count())->toBe(1001);
});

test('select all without a selection limit is still authorized record by record', function () {
    Post::create(['title' => 'A']);
    Post::create(['title' => 'Locked']);

    Livewire::test(PostsBulkTableWithoutSelectionLimit::class)
        ->call('runDataTableBulkAction', 'posts', 'archive', [], true)
        ->assertForbidden();

    expect(Post::pluck('slug')->all())->toBe([null, null]);
});

test('select all within a selection limit loads a collection', function () {
    Post::create(['title' => 'A']);

    $builder = DataTableBuilder::make(key: 'posts')->for(Post::class)->column(TextColumn::make('title'));

    expect($builder->maxSelection(5)->matchingRecords(DataTableState::fromArray([])))->toBeInstanceOf(Collection::class);
    expect($builder->maxSelection(null)->matchingRecords(DataTableState::fromArray([])))->toBeInstanceOf(LazyCollection::class);
});

test('select all gets the confirm message for every matching record', function () {
    Post::create(['title' => 'A']);
    Post::create(['title' => 'B']);

    Livewire::test(PostsAuthorizedActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [], true)
        ->assertReturned('Archive 2?');

    Livewire::test(PostsActionsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [], true)
        ->assertReturned('Are you sure you want to delete these records?');
});

test('the bulk bar offers select all only when more records match than the page shows', function () {
    $this->createPosts(16);

    $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);
    $this->assertStringContainsString('label="Select all 16 results"', $html);
    $this->assertStringContainsString('selectedIds.length === 15', $html);

    Post::query()->limit(1)->delete();

    $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);
    $this->assertStringNotContainsString('label="Select all', $html);
});

test('the selected count is put into the translated text on the client', function () {
    app()->setLocale('pt_BR');
    Post::create(['title' => 'A']);

    $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("(selectedIds.length === 1 ? '__COUNT__ selecionado' : '__COUNT__ selecionados').replace('__COUNT__', selectedIds.length)", $html);
});

class PostsBulkTableWithoutSelectionLimit extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->maxSelection(null)
            ->bulkAction(
                BulkAction::make('archive')
                    ->call('archiveSelected')
                    ->authorize(fn (Enumerable $records): bool => $records->every(fn (Post $post): bool => $post->title !== 'Locked'))
            );
    }

    /**
     * @return array{0: class-string, 1: int}
     */
    public function archiveSelected(Enumerable $records): array
    {
        $records->each(fn (Post $post) => $post->update(['slug' => 'archived']));

        return [$records::class, $records->count()];
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}
