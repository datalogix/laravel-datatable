<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class InteractsWithPaginationTest extends TestCase
{
    public function test_per_page_is_clamped_to_a_minimum_of_one(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-per-page-clamp')
            ->for(Post::class)
            ->perPage(0);

        $this->assertSame(1, $builder->getPerPage());

        $builder->perPage(-5);

        $this->assertSame(1, $builder->getPerPage());
    }

    public function test_the_per_page_options_default_comes_from_config(): void
    {
        config(['datatable.per_page_options' => [10, 25]]);

        $this->assertSame([10, 15, 25], DataTableBuilder::make(key: 'pagination-options-config')->availablePerPageOptions());
    }

    public function test_per_page_options_are_clamped_and_normalized(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-options-clamp')
            ->for(Post::class)
            ->perPageOptions([0, -1, '10', 20]);

        // Only whole numbers of at least 1, each once, smallest first, with the default page size (15) among them.
        $this->assertSame([10, 15, 20], $builder->availablePerPageOptions());
    }

    public function test_per_page_options_are_deduplicated_sorted_and_include_the_default(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-options-sorted')
            ->for(Post::class)
            ->perPage(25)
            ->perPageOptions([50, 10, 50]);

        $this->assertSame([10, 25, 50], $builder->availablePerPageOptions());
        $this->assertSame([], DataTableBuilder::make(key: 'pagination-options-none')->perPageOptions([])->availablePerPageOptions());
    }

    public function test_has_per_page_options_is_false_with_only_one_option(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-single-option')
            ->for(Post::class)
            ->perPageOptions([15]);

        $this->assertFalse($builder->hasPerPageOptions());
    }

    public function test_has_per_page_options_is_true_with_more_than_one_option(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-multiple-options')
            ->for(Post::class)
            ->perPageOptions([15, 30]);

        $this->assertTrue($builder->hasPerPageOptions());
    }

    public function test_has_per_page_options_is_false_when_pagination_is_disabled(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-disabled-options')
            ->for(Post::class)
            ->perPageOptions([15, 30])
            ->withoutPagination();

        $this->assertFalse($builder->hasPerPageOptions());
    }

    public function test_without_pagination_returns_a_plain_collection_instead_of_a_paginator(): void
    {
        Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        $builder = DataTableBuilder::make(key: 'pagination-without')
            ->for(Post::class)
            ->withoutPagination();

        $rows = $builder->paginate(DataTableState::fromArray([]));

        $this->assertInstanceOf(EloquentCollection::class, $rows);
        $this->assertNotInstanceOf(LengthAwarePaginator::class, $rows);
        $this->assertCount(2, $rows);
    }

    public function test_with_pagination_re_enables_pagination_after_without_pagination(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-with-pagination')
            ->for(Post::class)
            ->withoutPagination()
            ->withPagination();

        $this->assertTrue($builder->hasPagination());

        $rows = $builder->paginate(DataTableState::fromArray([]));

        $this->assertInstanceOf(LengthAwarePaginator::class, $rows);
    }

    public function test_normalize_per_page_keeps_the_requested_value_when_it_matches_the_builder_default(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-normalize-default')
            ->for(Post::class)
            ->perPage(15)
            ->perPageOptions([5, 15, 30]);

        $rows = $builder->paginate(DataTableState::fromArray(['perPage' => 15]));

        $this->assertSame(15, $rows->perPage());
    }

    public function test_normalize_per_page_keeps_a_requested_value_present_in_the_options(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-normalize-present')
            ->for(Post::class)
            ->perPage(15)
            ->perPageOptions([5, 15, 30]);

        $rows = $builder->paginate(DataTableState::fromArray(['perPage' => 30]));

        $this->assertSame(30, $rows->perPage());
    }

    public function test_normalize_per_page_falls_back_to_the_builder_default_when_the_requested_value_is_absent(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-normalize-absent')
            ->for(Post::class)
            ->perPage(15)
            ->perPageOptions([5, 15, 30]);

        $rows = $builder->paginate(DataTableState::fromArray(['perPage' => 999]));

        $this->assertSame(15, $rows->perPage());
    }

    public function test_normalize_per_page_falls_back_to_the_builder_default_when_there_are_no_options(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-normalize-no-options')
            ->for(Post::class)
            ->perPage(15)
            ->perPageOptions([]);

        $rows = $builder->paginate(DataTableState::fromArray(['perPage' => 999]));

        $this->assertSame(15, $rows->perPage());
    }

    public function test_paginate_clamps_an_out_of_range_page_to_the_last_page(): void
    {
        Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        $builder = DataTableBuilder::make(key: 'pagination-clamp-page')
            ->for(Post::class)
            ->perPage(1);

        $rows = $builder->paginate(DataTableState::fromArray(['page' => 999, 'perPage' => 1]));

        $this->assertSame(2, $rows->currentPage());
    }

    public function test_paginate_defaults_to_page_one_when_there_are_no_records(): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-no-records')
            ->for(Post::class);

        $rows = $builder->paginate(DataTableState::fromArray(['page' => 999]));

        $this->assertSame(1, $rows->currentPage());
        $this->assertCount(0, $rows);
    }
}
