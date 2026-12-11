<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Author;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('record key defaults to the models primary key', function () {
    $post = Post::create(['title' => 'Hello']);

    $builder = DataTableBuilder::make(key: 'records-default-key')->for(Post::class);

    expect($builder->recordKey($post))->toBe($post->getKey());
});

test('record key uses a custom key name for a model', function () {
    $post = Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $builder = DataTableBuilder::make(key: 'records-custom-key-model')
        ->for(Post::class)
        ->recordKeyName('slug');

    expect($builder->recordKey($post))->toBe('hello');
});

test('record key defaults to id for a non model row', function () {
    $builder = DataTableBuilder::make(key: 'records-default-key-non-model')->for(Post::class);

    expect($builder->recordKey((object) ['id' => 42]))->toBe(42);
});

test('record key uses a custom key name for a non model row', function () {
    $builder = DataTableBuilder::make(key: 'records-custom-key-non-model')
        ->for(Post::class)
        ->recordKeyName('slug');

    expect($builder->recordKey((object) ['slug' => 'hello']))->toBe('hello');
});

test('resolve record finds a record by its primary key', function () {
    $post = Post::create(['title' => 'Hello']);

    $builder = DataTableBuilder::make(key: 'records-resolve-default')->for(Post::class);

    $resolved = $builder->resolveRecord($post->getKey());

    expect($resolved)->not->toBeNull();
    expect($resolved->getKey())->toBe($post->getKey());
});

test('resolve record returns null for an unknown key', function () {
    $builder = DataTableBuilder::make(key: 'records-resolve-missing')->for(Post::class);

    expect($builder->resolveRecord(999))->toBeNull();
});

test('resolve record uses a custom key name', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $builder = DataTableBuilder::make(key: 'records-resolve-custom-key')
        ->for(Post::class)
        ->recordKeyName('slug');

    $resolved = $builder->resolveRecord('hello');

    expect($resolved)->not->toBeNull();
    expect($resolved->slug)->toBe('hello');
});

test('resolve selected records returns an empty collection for no keys', function () {
    $builder = DataTableBuilder::make(key: 'records-selected-empty')->for(Post::class);

    expect($builder->resolveSelectedRecords([])->isEmpty())->toBeTrue();
});

test('resolve selected records returns only the records that exist', function () {
    $first = Post::create(['title' => 'First']);
    $second = Post::create(['title' => 'Second']);

    $builder = DataTableBuilder::make(key: 'records-selected-mixed')->for(Post::class);

    $records = $builder->resolveSelectedRecords([$first->getKey(), $second->getKey(), 999]);

    expect($records)->toHaveCount(2);
    expect($records->pluck('id')->all())->toBe([$first->getKey(), $second->getKey()]);
});

test('resolved records come with the relations the columns read', function () {
    PostWithRelations::createSchema();

    $author = Author::create(['name' => 'Ada']);
    $post = PostWithRelations::create(['title' => 'Hello', 'author_id' => $author->id]);

    $builder = DataTableBuilder::make(key: 'records-with-relations')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('author.name'));

    // A visible() or authorize() closure reading the author on a run works as it does on render.
    $record = $builder->resolveRecord($post->getKey());
    $selected = $builder->resolveSelectedRecords([$post->getKey()])->sole();

    expect($record->relationLoaded('author'))->toBeTrue();
    expect($selected->relationLoaded('author'))->toBeTrue();
    expect([$record->author->name, $selected->author->name])->toBe(['Ada', 'Ada']);
});

test('selected records query finds nothing for no keys', function () {
    Post::create(['title' => 'Post']);

    $builder = DataTableBuilder::make(key: 'records-selected-empty')->for(Post::class)->column(TextColumn::make('title'));

    expect($builder->selectedRecordsQuery([], DataTableState::fromArray([]))->pluck('title')->all())->toBe([]);
});

test('selected records query sorts the selection the way the table does', function () {
    $ids = [];

    foreach (['Banana', 'Apple', 'Cherry', 'Date'] as $title) {
        $ids[] = Post::create(['title' => $title])->getKey();
    }

    $builder = DataTableBuilder::make(key: 'records-selected-sorted')->for(Post::class)->column(TextColumn::make('title')->sortable());

    expect($builder->selectedRecordsQuery(array_slice($ids, 0, 3), DataTableState::fromArray(['sorts' => ['title' => 'desc']]))->pluck('title')->all())->toBe(['Cherry', 'Banana', 'Apple']);
});

test('normalize record keys keeps only distinct int and non empty string keys', function (array $keys, array $expected) {
    $builder = DataTableBuilder::make(key: 'records-normalize')->for(Post::class);

    expect($builder->normalizeRecordKeys($keys))->toBe($expected);
})->with('recordKeys');

dataset('recordKeys', fn () => [
    'null' => [[1, null], [1]],
    'empty string' => [[1, ''], [1]],
    'zero is a key' => [[0, 2], [0, 2]],
    'duplicates' => [[1, 1, 'a', 'a'], [1, 'a']],
    'not a plain key' => [[1, 1.5, true, ['x']], [1]],
]);

test('record key reads a key name with its table by its attribute', function () {
    $post = Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $builder = DataTableBuilder::make(key: 'records-qualified-key')
        ->for(Post::class)
        ->recordKeyName('posts.slug');

    expect($builder->recordKey($post))->toBe('hello');
    expect($builder->recordKey((object) ['slug' => 'hello']))->toBe('hello');
});

test('matching records without a limit reads past the first chunk', function () {
    Post::query()->insert(array_map(fn (int $i): array => ['title' => "Post {$i}"], range(1, 1001)));

    $builder = DataTableBuilder::make(key: 'records-matching-chunks')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->maxSelection(null);

    // Read 1000 at a time by key: the second chunk starts after the last key of the first.
    expect($builder->matchingRecords(DataTableState::fromArray([]))->count())->toBe(1001);
});
