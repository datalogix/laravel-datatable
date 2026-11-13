<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How SelectFilter (and BooleanFilter, built on it) reads its options and lets only their values through.
 * Several values applied as a whereIn are covered end-to-end by tests/Feature/FilterMultiSelectTest.php.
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

    public function test_the_value_an_enum_case_sends_gets_through_the_allowlist(): void
    {
        $query = Post::query();

        SelectFilter::make('status')->options(SelectFilterStatus::cases())
            ->apply($query, DataTableState::fromArray(['filters' => ['status' => 'draft']]));

        $this->assertSame(['draft'], $query->getBindings());
    }

    public function test_the_id_a_record_sends_gets_through_the_allowlist(): void
    {
        $query = Post::query();

        SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
            ->apply($query, DataTableState::fromArray(['filters' => ['author_id' => '1']]));

        $this->assertSame(['1'], $query->getBindings());
    }

    public function test_a_records_field_name_is_no_value_of_the_allowlist(): void
    {
        $query = Post::query();

        SelectFilter::make('author_id')->options([['id' => 1, 'name' => 'Ada']])
            ->apply($query, DataTableState::fromArray(['filters' => ['author_id' => 'name']]));

        $this->assertSame([], $query->getBindings());
    }

    #[DataProvider('looselyEqualValues')]
    public function test_a_value_only_loosely_equal_to_an_option_is_refused(bool $multiple, mixed $value): void
    {
        $query = Post::query();

        SelectFilter::make('status')->options(['1' => 'Yes'])->multiple($multiple)
            ->apply($query, DataTableState::fromArray(['filters' => ['status' => $value]]));

        $this->assertSame([], $query->getBindings());
    }

    public static function looselyEqualValues(): array
    {
        return [
            'one value' => [false, '1.0'],
            'several values' => [true, ['1.0']],
        ];
    }

    public function test_options_take_an_enums_label_over_its_name(): void
    {
        $this->assertSame(['d' => 'Rascunho'], SelectFilter::make('status')->options(SelectFilterLabelledStatus::class)->getOptions());
    }

    public function test_options_take_a_pure_enum_by_its_case_names(): void
    {
        $this->assertSame(['Low' => 'Low', 'High' => 'High'], SelectFilter::make('priority')->options(SelectFilterPriority::class)->getOptions());
    }

    public function test_options_read_records_by_their_value_and_label_title_or_text_fields(): void
    {
        $records = [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'title' => 'B'], ['value' => 'c', 'text' => 'C']];

        $this->assertSame(['a' => 'A', 'b' => 'B', 'c' => 'C'], SelectFilter::make('slug')->options($records)->getOptions());
    }

    public function test_a_model_without_a_label_field_is_labelled_by_its_key(): void
    {
        $post = (new Post)->forceFill(['id' => 7]);

        $this->assertSame([7 => 7], SelectFilter::make('post_id')->options(collect([$post]))->getOptions());
    }

    public function test_a_list_of_option_groups_goes_to_the_select_as_it_is(): void
    {
        $filter = SelectFilter::make('slug')->options([['a' => 'A'], ['b' => 'B']]);

        $this->assertSame([['a' => 'A'], ['b' => 'B']], $filter->selectOptions());
    }

    public function test_a_select_filter_with_full_text_matches_its_option_as_text(): void
    {
        $query = Post::query();

        SelectFilter::make('slug')->options(['a' => 'A'])->fullText()
            ->apply($query, DataTableState::fromArray(['filters' => ['slug' => 'a']]));

        $this->assertSame('Fulltext', $query->getQuery()->wheres[0]['type']);
    }

    public function test_a_boolean_filter_translates_its_labels(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame(['1' => 'Sim', '0' => 'Não'], BooleanFilter::make('is_admin')->getOptions());
    }

    public function test_a_boolean_filter_takes_false_as_no(): void
    {
        $query = Post::query();

        BooleanFilter::make('is_admin')->apply($query, DataTableState::fromArray(['filters' => ['is_admin' => false]]));

        $this->assertSame([false], $query->getBindings());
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

enum SelectFilterLabelledStatus: string
{
    case Draft = 'd';

    public function label(): string
    {
        return 'Rascunho';
    }
}

enum SelectFilterPriority
{
    case Low;
    case High;
}
