<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

/**
 * SelectFilter's apply()/render() behavior for array values is already covered
 * end-to-end by tests/Feature/FilterMultiSelectTest.php. This file only covers
 * the options()/getOptions() accessor pair that SelectFilter adds on top of the
 * abstract Filter, which isn't exercised anywhere else.
 */
class SelectFilterTest extends TestCase
{
    public function test_options_defaults_to_an_empty_array(): void
    {
        $filter = SelectFilter::make('status');

        $this->assertSame([], $filter->getOptions());
    }

    public function test_options_sets_and_getoptions_returns_the_configured_options(): void
    {
        $filter = SelectFilter::make('status')->options(['open' => 'Open', 'closed' => 'Closed']);

        $this->assertSame(['open' => 'Open', 'closed' => 'Closed'], $filter->getOptions());
    }

    public function test_options_can_be_reassigned(): void
    {
        $filter = SelectFilter::make('status')->options(['a' => 'A']);
        $filter->options(['b' => 'B']);

        $this->assertSame(['b' => 'B'], $filter->getOptions());
    }

    public function test_options_take_enum_cases_or_the_enum_class_by_their_values(): void
    {
        $expected = ['draft' => 'Draft', 'published' => 'Published'];

        $this->assertSame($expected, SelectFilter::make('status')->options(SelectFilterStatus::cases())->getOptions());
        $this->assertSame($expected, SelectFilter::make('status')->options(SelectFilterStatus::class)->getOptions());
    }

    public function test_options_take_records_and_collections_like_the_select_does(): void
    {
        $records = [['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Linus']];

        $this->assertSame([1 => 'Ada', 2 => 'Linus'], SelectFilter::make('author_id')->options($records)->getOptions());
        $this->assertSame([1 => 'Ada', 2 => 'Linus'], SelectFilter::make('author_id')->options(collect([1 => 'Ada', 2 => 'Linus']))->getOptions());
    }

    public function test_options_take_a_model_class_or_a_query_like_the_select_does(): void
    {
        $ada = Post::create(['title' => 'Ada']);
        $linus = Post::create(['title' => 'Linus']);

        $this->assertSame([$ada->id => 'Ada', $linus->id => 'Linus'], SelectFilter::make('post_id')->options(Post::class)->getOptions());
        $this->assertSame([$linus->id => 'Linus'], SelectFilter::make('post_id')->options(Post::query()->where('title', 'Linus'))->getOptions());
    }

    public function test_a_columns_filterable_takes_an_enum_class_first(): void
    {
        $filter = TextColumn::make('status')->filterable(SelectFilterStatus::class)->filter();

        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame('status', $filter->name());
        $this->assertSame(['draft' => 'Draft', 'published' => 'Published'], $filter->getOptions());
    }

    public function test_a_plain_list_still_sends_its_keys(): void
    {
        $filter = SelectFilter::make('active')->options(['No', 'Yes']);

        $this->assertSame(['No', 'Yes'], $filter->getOptions());
        $this->assertSame([['value' => 0, 'label' => 'No'], ['value' => 1, 'label' => 'Yes']], $filter->selectOptions());
    }

    public function test_the_values_an_enum_or_records_send_get_through_the_allowlist(): void
    {
        $enum = Post::query();
        SelectFilter::make('status')->options(SelectFilterStatus::cases())
            ->apply($enum, DataTableState::fromArray(['filters' => ['status' => 'draft']]));

        $this->assertSame(['draft'], $enum->getBindings());

        $records = Post::query();
        SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
            ->apply($records, DataTableState::fromArray(['filters' => ['author_id' => '1']]));

        $this->assertSame(['1'], $records->getBindings());

        $unknown = Post::query();
        SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
            ->apply($unknown, DataTableState::fromArray(['filters' => ['author_id' => 'name']]));

        $this->assertSame([], $unknown->getBindings());
    }

    public function test_a_string_that_is_no_enum_or_model_is_a_single_option(): void
    {
        $filter = SelectFilter::make('status')->options('Pending');

        $this->assertSame(['Pending'], $filter->getOptions());
        $this->assertSame([['value' => 0, 'label' => 'Pending']], $filter->selectOptions());
    }
}

enum SelectFilterStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
