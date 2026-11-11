<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\UniqueIndexes;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UniqueIndexesTest extends TestCase
{
    public function test_it_lists_the_primary_key_and_unique_indexes_but_not_plain_ones(): void
    {
        Schema::table('posts', function ($table) {
            $table->unique(['slug', 'title']);
            $table->index('is_admin');
        });

        $indexes = UniqueIndexes::for(new Post);

        $this->assertEqualsCanonicalizing([['id'], ['slug', 'title']], $indexes->columns());
        $this->assertFalse($indexes->hasExpressionIndex());
    }

    public function test_a_partial_unique_index_is_left_out(): void
    {
        DB::statement('create unique index posts_slug_unique on posts (slug) where slug is not null');

        $this->assertSame([['id']], UniqueIndexes::for(new Post)->columns());
    }

    public function test_a_unique_index_on_an_expression_is_only_flagged(): void
    {
        DB::statement('create unique index posts_title_lower_unique on posts (lower(title))');

        $indexes = UniqueIndexes::for(new Post);

        $this->assertSame([['id']], $indexes->columns());
        $this->assertTrue($indexes->hasExpressionIndex());
    }
}
