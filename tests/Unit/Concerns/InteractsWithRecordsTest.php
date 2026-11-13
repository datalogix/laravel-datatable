<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Author;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;

class InteractsWithRecordsTest extends TestCase
{
    public function test_record_key_defaults_to_the_models_primary_key(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $builder = DataTableBuilder::make(key: 'records-default-key')->for(Post::class);

        $this->assertSame($post->getKey(), $builder->recordKey($post));
    }

    public function test_record_key_uses_a_custom_key_name_for_a_model(): void
    {
        $post = Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $builder = DataTableBuilder::make(key: 'records-custom-key-model')
            ->for(Post::class)
            ->recordKeyName('slug');

        $this->assertSame('hello', $builder->recordKey($post));
    }

    public function test_record_key_defaults_to_id_for_a_non_model_row(): void
    {
        $builder = DataTableBuilder::make(key: 'records-default-key-non-model')->for(Post::class);

        $this->assertSame(42, $builder->recordKey((object) ['id' => 42]));
    }

    public function test_record_key_uses_a_custom_key_name_for_a_non_model_row(): void
    {
        $builder = DataTableBuilder::make(key: 'records-custom-key-non-model')
            ->for(Post::class)
            ->recordKeyName('slug');

        $this->assertSame('hello', $builder->recordKey((object) ['slug' => 'hello']));
    }

    public function test_resolve_record_finds_a_record_by_its_primary_key(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $builder = DataTableBuilder::make(key: 'records-resolve-default')->for(Post::class);

        $resolved = $builder->resolveRecord($post->getKey());

        $this->assertNotNull($resolved);
        $this->assertSame($post->getKey(), $resolved->getKey());
    }

    public function test_resolve_record_returns_null_for_an_unknown_key(): void
    {
        $builder = DataTableBuilder::make(key: 'records-resolve-missing')->for(Post::class);

        $this->assertNull($builder->resolveRecord(999));
    }

    public function test_resolve_record_uses_a_custom_key_name(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $builder = DataTableBuilder::make(key: 'records-resolve-custom-key')
            ->for(Post::class)
            ->recordKeyName('slug');

        $resolved = $builder->resolveRecord('hello');

        $this->assertNotNull($resolved);
        $this->assertSame('hello', $resolved->slug);
    }

    public function test_resolve_selected_records_returns_an_empty_collection_for_no_keys(): void
    {
        $builder = DataTableBuilder::make(key: 'records-selected-empty')->for(Post::class);

        $this->assertTrue($builder->resolveSelectedRecords([])->isEmpty());
    }

    public function test_resolve_selected_records_returns_only_the_records_that_exist(): void
    {
        $first = Post::create(['title' => 'First']);
        $second = Post::create(['title' => 'Second']);

        $builder = DataTableBuilder::make(key: 'records-selected-mixed')->for(Post::class);

        $records = $builder->resolveSelectedRecords([$first->getKey(), $second->getKey(), 999]);

        $this->assertCount(2, $records);
        $this->assertSame(
            [$first->getKey(), $second->getKey()],
            $records->pluck('id')->all(),
        );
    }

    public function test_resolved_records_come_with_the_relations_the_columns_read(): void
    {
        PostWithRelations::createSchema();

        $author = Author::create(['name' => 'Ada']);
        $post = PostWithRelations::create(['title' => 'Hello', 'author_id' => $author->id]);

        $builder = DataTableBuilder::make(key: 'records-with-relations')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('author.name'));

        Model::preventLazyLoading();

        try {
            // A visible() or authorize() closure reading the author on a run works as it does on render.
            $this->assertSame('Ada', $builder->resolveRecord($post->getKey())->author->name);
            $this->assertSame(['Ada'], $builder->resolveSelectedRecords([$post->getKey()])->map(fn ($record) => $record->author->name)->all());
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_selected_records_query_finds_nothing_for_no_keys(): void
    {
        Post::create(['title' => 'Post']);

        $builder = DataTableBuilder::make(key: 'records-selected-empty')->for(Post::class)->column(TextColumn::make('title'));

        $this->assertSame([], $builder->selectedRecordsQuery([], DataTableState::fromArray([]))->pluck('title')->all());
    }

    public function test_selected_records_query_sorts_the_selection_the_way_the_table_does(): void
    {
        $ids = [];

        foreach (['Banana', 'Apple', 'Cherry', 'Date'] as $title) {
            $ids[] = Post::create(['title' => $title])->getKey();
        }

        $builder = DataTableBuilder::make(key: 'records-selected-sorted')->for(Post::class)->column(TextColumn::make('title')->sortable());

        $this->assertSame(
            ['Cherry', 'Banana', 'Apple'],
            $builder->selectedRecordsQuery(array_slice($ids, 0, 3), DataTableState::fromArray(['sorts' => ['title' => 'desc']]))->pluck('title')->all(),
        );
    }

    #[DataProvider('recordKeys')]
    public function test_normalize_record_keys_keeps_only_distinct_int_and_non_empty_string_keys(array $keys, array $expected): void
    {
        $builder = DataTableBuilder::make(key: 'records-normalize')->for(Post::class);

        $this->assertSame($expected, $builder->normalizeRecordKeys($keys));
    }

    public static function recordKeys(): array
    {
        return [
            'null' => [[1, null], [1]],
            'empty string' => [[1, ''], [1]],
            'zero is a key' => [[0, 2], [0, 2]],
            'duplicates' => [[1, 1, 'a', 'a'], [1, 'a']],
            'not a plain key' => [[1, 1.5, true, ['x']], [1]],
        ];
    }

    public function test_record_key_reads_a_key_name_with_its_table_by_its_attribute(): void
    {
        $post = Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $builder = DataTableBuilder::make(key: 'records-qualified-key')
            ->for(Post::class)
            ->recordKeyName('posts.slug');

        $this->assertSame('hello', $builder->recordKey($post));
        $this->assertSame('hello', $builder->recordKey((object) ['slug' => 'hello']));
    }

    public function test_matching_records_without_a_limit_reads_past_the_first_chunk(): void
    {
        Post::query()->insert(array_map(fn (int $i): array => ['title' => "Post {$i}"], range(1, 1001)));

        $builder = DataTableBuilder::make(key: 'records-matching-chunks')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->maxSelection(null);

        // Read 1000 at a time by key: the second chunk starts after the last key of the first.
        $this->assertSame(1001, $builder->matchingRecords(DataTableState::fromArray([]))->count());
    }
}
