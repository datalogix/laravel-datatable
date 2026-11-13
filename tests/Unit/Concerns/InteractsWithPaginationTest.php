<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\DataProvider;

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
    }

    public function test_empty_per_page_options_offer_no_page_sizes(): void
    {
        $this->assertSame([], DataTableBuilder::make(key: 'pagination-options-none')->perPageOptions([])->availablePerPageOptions());
    }

    public function test_null_per_page_options_offer_no_page_sizes(): void
    {
        $this->assertSame([], DataTableBuilder::make(key: 'pagination-options-null')->perPageOptions(null)->availablePerPageOptions());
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

    #[DataProvider('requestedPerPages')]
    public function test_allowed_per_page_takes_an_offered_page_size_and_falls_back_to_the_default_otherwise(array $options, int $requested, int $expected): void
    {
        $builder = DataTableBuilder::make(key: 'pagination-allowed-per-page')
            ->for(Post::class)
            ->perPage(15)
            ->perPageOptions($options);

        $rows = $builder->paginate(DataTableState::fromArray(['perPage' => $requested]));

        $this->assertSame($expected, $rows->perPage());
    }

    public static function requestedPerPages(): array
    {
        return [
            'the default' => [[5, 15, 30], 15, 15],
            'an offered size' => [[5, 15, 30], 30, 30],
            'a size not offered' => [[5, 15, 30], 999, 15],
            'no options at all' => [[], 999, 15],
        ];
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
