<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DataTableStateTest extends TestCase
{
    public function test_an_empty_array_gives_every_default(): void
    {
        $state = DataTableState::fromArray([]);

        $this->assertSame([], $state->sorts);
        $this->assertSame([], $state->filters);
        $this->assertSame('', $state->search);
        $this->assertSame(15, $state->perPage);
        $this->assertSame(1, $state->page);
        $this->assertSame('page', $state->pageName);
    }

    public function test_the_per_page_defaults_to_the_configured_one_however_the_state_is_built(): void
    {
        config(['datatable.per_page' => 30]);

        $this->assertSame(30, DataTableState::fromArray([])->perPage);
        $this->assertSame(30, (new DataTableState)->perPage);
        $this->assertSame(10, (new DataTableState(perPage: 10))->perPage);
    }

    #[DataProvider('notAnArray')]
    public function test_it_defaults_sorts_and_filters_to_an_empty_array_when_not_an_array(mixed $value): void
    {
        $state = DataTableState::fromArray([
            'sorts' => $value,
            'filters' => $value,
        ]);

        $this->assertSame([], $state->sorts);
        $this->assertSame([], $state->filters);
    }

    public static function notAnArray(): array
    {
        return [
            'a string' => ['not-an-array'],
            'an integer' => [123],
            'null' => [null],
        ];
    }

    public function test_it_keeps_sorts_and_filters_when_they_are_arrays(): void
    {
        $state = DataTableState::fromArray([
            'sorts' => ['title' => 'desc'],
            'filters' => ['title' => 'foo'],
        ]);

        $this->assertSame(['title' => 'desc'], $state->sorts);
        $this->assertSame(['title' => 'foo'], $state->filters);
    }

    #[DataProvider('belowOne')]
    public function test_it_clamps_per_page_to_a_minimum_of_one(int $perPage): void
    {
        $this->assertSame(1, DataTableState::fromArray(['perPage' => $perPage])->perPage);
    }

    #[DataProvider('belowOne')]
    public function test_it_clamps_page_to_a_minimum_of_one(int $page): void
    {
        $this->assertSame(1, DataTableState::fromArray(['page' => $page])->page);
    }

    public static function belowOne(): array
    {
        return [
            'zero' => [0],
            'a negative number' => [-5],
        ];
    }

    public function test_it_keeps_a_per_page_and_a_page_of_at_least_one(): void
    {
        $state = DataTableState::fromArray(['perPage' => 20, 'page' => 3]);

        $this->assertSame(20, $state->perPage);
        $this->assertSame(3, $state->page);
    }

    public function test_a_null_per_page_falls_back_to_the_configured_one(): void
    {
        config(['datatable.per_page' => 30]);

        $this->assertSame(30, DataTableState::fromArray(['perPage' => null])->perPage);
    }

    public function test_a_configured_per_page_below_one_is_clamped_to_one(): void
    {
        config(['datatable.per_page' => 0]);

        $this->assertSame(1, (new DataTableState)->perPage);
    }

    public function test_it_trims_whitespace_from_search(): void
    {
        $state = DataTableState::fromArray(['search' => '  hello  ']);

        $this->assertSame('hello', $state->search);
    }

    public function test_it_keeps_a_custom_page_name(): void
    {
        $state = DataTableState::fromArray(['pageName' => 'customPage']);

        $this->assertSame('customPage', $state->pageName);
    }

    public function test_to_array_round_trips_with_from_array(): void
    {
        $input = [
            'search' => 'hello',
            'sorts' => ['title' => 'asc'],
            'perPage' => 25,
            'page' => 2,
            'pageName' => 'p',
            'filters' => ['title' => 'foo'],
        ];

        $state = DataTableState::fromArray($input);

        $this->assertSame($input, $state->toArray());
        $this->assertEquals(DataTableState::fromArray($input), DataTableState::fromArray($state->toArray()));
    }

    public function test_the_search_is_cut_to_the_configured_maximum_length(): void
    {
        config(['datatable.max_search_length' => 5]);

        $this->assertSame('héllo', DataTableState::fromArray(['search' => '  héllo world  '])->search);
    }

    public function test_a_search_length_limit_below_one_still_keeps_one_character(): void
    {
        config(['datatable.max_search_length' => 0]);

        $this->assertSame('h', DataTableState::fromArray(['search' => 'hello'])->search);
    }

    public function test_the_search_length_limit_can_be_turned_off(): void
    {
        config(['datatable.max_search_length' => null]);

        $search = str_repeat('a', 1000);

        $this->assertSame($search, DataTableState::fromArray(['search' => $search])->search);
    }

    public function test_with_page_returns_a_copy_with_only_the_page_changed(): void
    {
        $state = DataTableState::fromArray(['search' => 'foo', 'sorts' => ['title' => 'asc'], 'perPage' => 25, 'page' => 9, 'pageName' => 'postsPage', 'filters' => ['status' => 'draft']]);

        $copy = $state->withPage(3);

        $this->assertNotSame($state, $copy);
        $this->assertSame(9, $state->page);
        $this->assertSame(array_replace($state->toArray(), ['page' => 3]), $copy->toArray());
    }

    public function test_with_page_keeps_the_page_at_least_one(): void
    {
        $this->assertSame(1, DataTableState::fromArray([])->withPage(0)->page);
    }
}
