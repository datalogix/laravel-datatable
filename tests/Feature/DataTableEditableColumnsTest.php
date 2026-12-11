<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Events\DataTableCellUpdated;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithEditableColumns;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFieldColumns;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\ExpectationFailedException;

uses(TestCase::class, RendersTallKitStubs::class);

test('a switch saves the new value on the row', function () {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->call('updateDataTableCell', 'posts', 'is_admin', $post->id, true)
        ->assertOk();

    expect((bool) $post->fresh()->is_admin)->toBeTrue();
});

test('a select saves one of its options', function () {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->call('updateDataTableCell', 'posts', 'slug', $post->id, 'live');

    expect($post->fresh()->slug)->toBe('live');
});

test('a value the column does not offer is refused', function (string $column, mixed $value) {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->editDataTableCell('posts', $column, $post, $value)
        ->assertDataTableCellRefused('posts', $column, $post, 'This value is not accepted.')
        ->assertDispatched('datatable-cell-refused', cell: "dataTableCells.posts.{$column}.{$post->id}");

    expect($post->fresh()->only('is_admin', 'slug'))->toEqual(['is_admin' => false, 'slug' => null]);
})->with([
    'a string for a switch' => ['is_admin', 'yes'],
    'an unknown option' => ['slug', 'deleted'],
    'several options' => ['slug', ['draft', 'live']],
]);

test('a row the column does not let be edited is forbidden', function () {
    $post = Post::create(['title' => 'Locked']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->call('updateDataTableCell', 'posts', 'slug', $post->id, 'live')
        ->assertForbidden();

    expect($post->fresh()->slug)->toBeNull();
});

test('a change the column does not authorize is refused in the cell', function () {
    $post = Post::create(['title' => 'Guarded']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->editDataTableCell('posts', 'is_admin', $post, true)
        ->assertDataTableCellRefused('posts', 'is_admin', $post, 'You may not make this change.')
        ->assertSeeHtmlInOrder([
            'id="datatable-error-'.md5("dataTableCells.posts.is_admin.{$post->id}").'"',
            'role="alert"',
            'class="mt-1 w-0 min-w-full text-xs whitespace-normal text-red-600 dark:text-red-400"',
            'You may not make this change.',
        ]);

    expect((bool) $post->fresh()->is_admin)->toBeFalse();
});

test('a row that is gone is not found', function (mixed $recordKey) {
    Livewire::test(PostsTableWithEditableColumns::class)
        ->call('updateDataTableCell', 'posts', 'is_admin', $recordKey, true)
        ->assertNotFound();
})->with([
    'missing' => [999],
    'an array of keys' => [[1, 2]],
    'empty' => [''],
]);

test('a column that is not editable cannot be changed', function () {
    $post = Post::create(['title' => 'Hello']);

    expect(fn () => Livewire::test(PostsTableWithEditableColumns::class)->call('updateDataTableCell', 'posts', 'title', $post->id, 'Hacked'))
        ->toThrow(LogicException::class, 'Data table [posts] has no editable column named [title].');

    expect($post->fresh()->title)->toBe('Hello');
});

test('the cells call back with the table, the column and the row', function () {
    Post::create(['title' => 'Hello']);
    Post::create(['title' => 'Locked']);

    $html = html_entity_decode(Livewire::test(PostsTableWithEditableColumns::class)->html());

    expect($html)->toContain("updateDataTableCell('posts', 'is_admin', 1, \$event.target.checked)")
        ->toContain("updateDataTableCell('posts', 'slug', 1, \$event.target.value)")
        ->not->toContain("updateDataTableCell('posts', 'slug', 2,");
});

test('a text field saves its trimmed text within its rules', function () {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithFieldColumns::class)
        ->call('updateDataTableCell', 'posts', 'title', $post->id, ' Hi there ')
        ->assertOk()
        ->call('updateDataTableCell', 'posts', 'title', $post->id, 'Far too long a title')
        ->assertDataTableCellRefused('posts', 'title', $post, 'The Title field must not be greater than 10 characters.')
        ->call('updateDataTableCell', 'posts', 'title', $post->id, 'Short')
        ->assertHasNoErrors();

    expect($post->fresh()->title)->toBe('Short');
});

test('a checkbox and stars save from the table', function () {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithFieldColumns::class)
        ->call('updateDataTableCell', 'posts', 'is_admin', $post->id, true)
        ->call('updateDataTableCell', 'posts', 'slug', $post->id, '2')
        ->assertOk();

    expect((bool) $post->fresh()->is_admin)->toBeTrue()
        ->and($post->fresh()->slug)->toBe('2');
});

test('stars past the max or a part of one are refused', function (mixed $stars) {
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithFieldColumns::class)
        ->editDataTableCell('posts', 'slug', $post, $stars)
        ->assertDataTableCellRefused('posts', 'slug', $post);
})->with([[0], [4], ['2.5'], ['two']]);

test('the field cells call back with what the user typed, checked or clicked', function () {
    Post::create(['title' => 'Hello', 'slug' => '2']);

    $html = html_entity_decode(Livewire::test(PostsTableWithFieldColumns::class)->html());

    expect($html)->toContain('<tk:input type="text" value="Hello"')
        ->toContain("updateDataTableCell('posts', 'title', 1, \$event.target.value)")
        ->toContain("updateDataTableCell('posts', 'is_admin', 1, \$event.target.checked)")
        ->toContain("updateDataTableCell('posts', 'slug', 1, \$event.target.value)")
        ->toMatch('/<tk:checkbox[^>]*aria-label="Is Admin"/')
        ->toMatch('/<tk:rating value="2" max="3"/');
});

test('a saved change is announced with the value before it', function () {
    Event::fake([DataTableCellUpdated::class]);
    $post = Post::create(['title' => 'Hello', 'slug' => 'draft']);

    Livewire::test(PostsTableWithEditableColumns::class)->editDataTableCell('posts', 'slug', $post, 'live');

    Event::assertDispatched(DataTableCellUpdated::class, fn (DataTableCellUpdated $event) => $event->dataTableKey === 'posts'
        && $event->column === 'slug'
        && $event->record->is($post)
        && $event->value === 'live'
        && $event->previousValue === 'draft'
        && $event->componentName === app('livewire.finder')->normalizeName(PostsTableWithEditableColumns::class));
});

test('a refused change is not announced', function () {
    Event::fake([DataTableCellUpdated::class]);
    $post = Post::create(['title' => 'Hello']);

    Livewire::test(PostsTableWithEditableColumns::class)->editDataTableCell('posts', 'slug', $post, 'gone');

    Event::assertNotDispatched(DataTableCellUpdated::class);
});

test('a refused change goes back to the saved value in the browser', function () {
    Post::create(['title' => 'Hello']);

    $html = html_entity_decode(Livewire::test(PostsTableWithEditableColumns::class)->html());

    // One listener for the table, finding the cell by its key.
    expect(substr_count($html, 'x-on:datatable-cell-refused.window'))->toBe(1)
        ->and($html)->toContain('x-on:datatable-cell-refused.window="cellRefused($event.detail.cell)"')
        ->toContain('data-datatable-cell="dataTableCells.posts.is_admin.1"')
        ->toContain('class="has-[[data-loading]]:pointer-events-none has-[[data-loading]]:animate-pulse"')
        ->and(DataTableScript::contents())->toContain('field.checked = field.defaultChecked');
});

test('the testing helpers tell an editable cell from a read only one', function () {
    $open = Post::create(['title' => 'Hello']);
    $locked = Post::create(['title' => 'Locked']);

    Livewire::test(PostsTableWithEditableColumns::class)
        ->assertDataTableCellEditable('posts', 'slug', $open)
        ->assertDataTableCellReadonly('posts', 'slug', $locked->id);
});

test('the testing helpers fail on what the table does not have', function (string $column, mixed $record, string $message) {
    $post = Post::create(['title' => 'Hello']);

    expect(fn () => Livewire::test(PostsTableWithEditableColumns::class)->assertDataTableCellEditable('posts', $column, $record ?? $post))
        ->toThrow(ExpectationFailedException::class, $message);
})->with([
    'a column that is not editable' => ['title', null, 'Data table [posts] has no editable column named [title].'],
    'a record it does not list' => ['slug', 999, "Data table [posts] doesn't list that record."],
]);

test('the testing helpers fail when the cell says otherwise', function () {
    $open = Post::create(['title' => 'Hello']);
    $locked = Post::create(['title' => 'Locked']);

    expect(fn () => Livewire::test(PostsTableWithEditableColumns::class)->assertDataTableCellEditable('posts', 'slug', $locked))
        ->toThrow(ExpectationFailedException::class, "Data table [posts] doesn't let [slug] be changed on that record.")
        ->and(fn () => Livewire::test(PostsTableWithEditableColumns::class)->assertDataTableCellReadonly('posts', 'slug', $open))
        ->toThrow(ExpectationFailedException::class, 'Data table [posts] lets [slug] be changed on that record.')
        ->and(fn () => Livewire::test(PostsTableWithEditableColumns::class)->editDataTableCell('posts', 'slug', $open, 'live')->assertDataTableCellRefused('posts', 'slug', $open))
        ->toThrow(ExpectationFailedException::class, "Data table [posts] didn't refuse the change of [slug] on that record.");
});

test('a refused field is described by its reason', function () {
    $post = Post::create(['title' => 'Guarded']);
    $errorId = 'datatable-error-'.md5("dataTableCells.posts.is_admin.{$post->id}");

    $component = Livewire::test(PostsTableWithEditableColumns::class)->assertDontSeeHtml($errorId);

    $component->editDataTableCell('posts', 'is_admin', $post, true)->assertSeeHtml('aria-describedby="'.$errorId.'"');
});
