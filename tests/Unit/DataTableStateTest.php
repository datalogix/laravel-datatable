<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\TestCase;

class DataTableStateTest extends TestCase
{
    public function test_it_defaults_sorts_and_filters_to_an_empty_array_when_absent(): void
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

    public function test_it_defaults_sorts_and_filters_to_an_empty_array_when_not_an_array(): void
    {
        $state = DataTableState::fromArray([
            'sorts' => 'not-an-array',
            'filters' => 123,
        ]);

        $this->assertSame([], $state->sorts);
        $this->assertSame([], $state->filters);
    }

    public function test_it_defaults_sorts_and_filters_to_an_empty_array_when_null(): void
    {
        $state = DataTableState::fromArray([
            'sorts' => null,
            'filters' => null,
        ]);

        $this->assertSame([], $state->sorts);
        $this->assertSame([], $state->filters);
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

    public function test_it_clamps_per_page_to_a_minimum_of_one(): void
    {
        $this->assertSame(1, DataTableState::fromArray(['perPage' => 0])->perPage);
        $this->assertSame(1, DataTableState::fromArray(['perPage' => -5])->perPage);
        $this->assertSame(20, DataTableState::fromArray(['perPage' => 20])->perPage);
    }

    public function test_it_clamps_page_to_a_minimum_of_one(): void
    {
        $this->assertSame(1, DataTableState::fromArray(['page' => 0])->page);
        $this->assertSame(1, DataTableState::fromArray(['page' => -5])->page);
        $this->assertSame(3, DataTableState::fromArray(['page' => 3])->page);
    }

    public function test_it_trims_whitespace_from_search(): void
    {
        $state = DataTableState::fromArray(['search' => '  hello  ']);

        $this->assertSame('hello', $state->search);
    }

    public function test_it_defaults_page_name_when_absent(): void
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
