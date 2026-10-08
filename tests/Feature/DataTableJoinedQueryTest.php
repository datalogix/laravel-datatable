<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A table built on a join has an "id" in both tables: every lookup by the record key has to say which.
 */
class DataTableJoinedQueryTest extends TestCase
{
    protected Post $first;

    protected Post $second;

    protected string $file;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('comments', function ($table) {
            $table->id();
            $table->foreignId('post_id');
            $table->string('body');
        });

        $this->first = Post::create(['title' => 'First', 'slug' => 'first']);
        $this->second = Post::create(['title' => 'Second', 'slug' => 'second']);

        DB::table('comments')->insert([
            ['post_id' => $this->first->id, 'body' => 'Nice'],
            ['post_id' => $this->second->id, 'body' => 'Meh'],
        ]);

        $this->file = tempnam(sys_get_temp_dir(), 'joined-export-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'joined')
            ->for(Post::query()->select('posts.*', 'comments.body')->join('comments', 'comments.post_id', '=', 'posts.id'))
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('body'))
            ->exportable(fn ($config) => $config->chunkSize(1));
    }

    public function test_bulk_actions_find_the_selected_records(): void
    {
        $this->assertSame(['First'], $this->builder()->resolveSelectedRecords([$this->first->id])->pluck('title')->all());
        $this->assertTrue($this->builder()->hasSelectedRecords([$this->second->id]));
        $this->assertSame('posts.id', $this->builder()->recordKeyColumn($this->builder()->query()));
    }

    public function test_a_custom_record_key_is_qualified_too_unless_it_already_names_its_table(): void
    {
        $builder = $this->builder()->recordKeyName('slug');

        $this->assertSame('posts.slug', $builder->recordKeyColumn($builder->query()));
        $this->assertSame('Second', $builder->resolveRecord('second')->title);
        $this->assertSame('comments.post_id', $this->builder()->recordKeyName('comments.post_id')->recordKeyColumn($builder->query()));
    }

    public function test_selecting_everything_matching_works(): void
    {
        $this->assertSame(['First', 'Second'], $this->builder()->matchingRecords(DataTableState::fromArray([]))->pluck('title')->all());
    }

    public function test_the_whole_table_exports_chunk_by_chunk(): void
    {
        $builder = $this->builder();

        (new DataTableExporter)->run($builder, $builder->exportConfiguration(), new CsvExportWriter($this->file));

        $content = file_get_contents($this->file);

        $this->assertStringContainsString('First,Nice', $content);
        $this->assertStringContainsString('Second,Meh', $content);
    }

    public function test_the_selected_rows_export(): void
    {
        $builder = $this->builder();

        (new DataTableExporter)->run($builder, $builder->exportConfiguration(), new CsvExportWriter($this->file), null, [$this->second->id]);

        $content = file_get_contents($this->file);

        $this->assertStringContainsString('Second,Meh', $content);
        $this->assertStringNotContainsString('First', $content);
    }
}
