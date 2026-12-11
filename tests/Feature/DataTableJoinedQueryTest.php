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

uses(TestCase::class);

beforeEach(function () {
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
});

afterEach(function () {
    @unlink($this->file);

});

function joinedQueryBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'joined')
        ->for(Post::query()->select('posts.*', 'comments.body')->join('comments', 'comments.post_id', '=', 'posts.id'))
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('body'))
        ->exportable(fn ($config) => $config->chunkSize(1));
}

test('bulk actions find the selected records', function () {
    expect(joinedQueryBuilder()->resolveSelectedRecords([$this->first->id])->pluck('title')->all())->toBe(['First']);
    expect(joinedQueryBuilder()->hasSelectedRecords([$this->second->id]))->toBeTrue();
    expect(joinedQueryBuilder()->recordKeyColumn(joinedQueryBuilder()->getQuery()))->toBe('posts.id');
});

test('a custom record key is qualified too unless it already names its table', function () {
    $builder = joinedQueryBuilder()->recordKeyName('slug');

    expect($builder->recordKeyColumn($builder->getQuery()))->toBe('posts.slug');
    expect($builder->resolveRecord('second')->title)->toBe('Second');
    expect(joinedQueryBuilder()->recordKeyName('comments.post_id')->recordKeyColumn($builder->getQuery()))->toBe('comments.post_id');
});

test('a custom record key the joined table also has finds the record', function () {
    Schema::table('comments', fn ($table) => $table->string('slug')->nullable());
    DB::table('comments')->update(['slug' => 'nice']);

    expect(joinedQueryBuilder()->recordKeyName('slug')->resolveRecord('second')->title)->toBe('Second');
});

test('selecting everything matching works', function () {
    expect(joinedQueryBuilder()->matchingRecords(DataTableState::fromArray([]))->pluck('title')->all())->toBe(['First', 'Second']);
});

test('selecting everything matching without a selection limit works on a join', function () {
    $records = joinedQueryBuilder()->maxSelection(null)->matchingRecords(DataTableState::fromArray([]));

    expect($records->pluck('title')->all())->toBe(['First', 'Second']);
});

test('the whole table exports chunk by chunk', function () {
    $builder = joinedQueryBuilder();

    (new DataTableExporter)->run($builder, $builder->getExportConfiguration(), new CsvExportWriter($this->file));

    $content = file_get_contents($this->file);

    $this->assertStringContainsString('First,Nice', $content);
    $this->assertStringContainsString('Second,Meh', $content);
});

test('the selected rows export', function () {
    $builder = joinedQueryBuilder();

    (new DataTableExporter)->run($builder, $builder->getExportConfiguration(), new CsvExportWriter($this->file), null, [$this->second->id]);

    $content = file_get_contents($this->file);

    $this->assertStringContainsString('Second,Meh', $content);
    $this->assertStringNotContainsString('First', $content);
});
