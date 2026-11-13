<?php

namespace Datalogix\DataTable\Tests\Unit;

use BadMethodCallException;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

class ColumnTest extends TestCase
{
    use RendersTallKitStubs;

    protected function invokeResolveSearchMode(TextColumn $column, mixed $mode, mixed $default): mixed
    {
        $method = new ReflectionMethod($column, 'resolveSearchMode');

        return $method->invoke($column, $mode, $default);
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed, 2: mixed}>
     */
    public static function searchModes(): array
    {
        return [
            'null takes the default' => [null, LikeMode::Any, LikeMode::Any],
            'true takes the default' => [true, LikeMode::Any, LikeMode::Any],
            'true takes a full-text default' => [true, FullTextMode::Natural, FullTextMode::Natural],
            'null takes a null default' => [null, null, null],
            'false is no mode' => [false, LikeMode::Any, null],
            'a like mode string' => ['startsWith', LikeMode::Any, LikeMode::StartsWith],
            'another like mode string' => ['endsWith', LikeMode::Any, LikeMode::EndsWith],
            'a full-text mode string' => ['natural', LikeMode::Any, FullTextMode::Natural],
            'another full-text mode string' => ['boolean', LikeMode::Any, FullTextMode::Boolean],
            'a like mode case' => [LikeMode::EndsWith, null, LikeMode::EndsWith],
            'a full-text mode case' => [FullTextMode::Boolean, null, FullTextMode::Boolean],
        ];
    }

    #[DataProvider('searchModes')]
    public function test_resolve_search_mode_resolves_each_kind_of_mode(mixed $mode, mixed $default, mixed $expected): void
    {
        $this->assertSame($expected, $this->invokeResolveSearchMode(TextColumn::make('name'), $mode, $default));
    }

    public function test_resolve_search_mode_throws_for_a_string_that_matches_no_known_mode(): void
    {
        $column = TextColumn::make('name');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The search mode [totally-bogus-mode] is not a valid LikeMode or FullTextMode value.');

        $this->invokeResolveSearchMode($column, 'totally-bogus-mode', LikeMode::Any);
    }

    public function test_an_unrecognised_search_mode_string_throws_through_the_public_searchable_api(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The search mode [totally-bogus-mode] is not a valid LikeMode or FullTextMode value.');

        TextColumn::make('name')->searchable(true, 'totally-bogus-mode');
    }

    public function test_sortable_defaults_to_using_the_columns_own_name(): void
    {
        $column = TextColumn::make('slug')->sortable();

        $this->assertTrue($column->isSortable());
        $this->assertSame('slug', $column->sortColumn());
    }

    public function test_sortable_accepts_an_explicit_column_name(): void
    {
        $column = TextColumn::make('slug')->sortable('custom_sort_column');

        $this->assertTrue($column->isSortable());
        $this->assertSame('custom_sort_column', $column->sortColumn());
    }

    public function test_sortable_false_clears_the_sort_column(): void
    {
        $column = TextColumn::make('slug')->sortable()->sortable(false);

        $this->assertFalse($column->isSortable());
        $this->assertNull($column->sortColumn());
    }

    public function test_sort_action_is_null_when_the_column_is_not_sortable(): void
    {
        $column = TextColumn::make('slug');

        $this->assertNull($column->sortAction(DataTableBuilder::make(name: 'posts', key: 'posts')));
    }

    public function test_sort_action_returns_the_expected_js_snippet_when_sortable(): void
    {
        $column = TextColumn::make('slug')->sortable();
        $builder = DataTableBuilder::make(name: 'posts', key: 'posts');

        $expected = 'sortDataTableBy('.Js::from('posts').', '.Js::from('slug').', $event.shiftKey)';

        $this->assertSame($expected, $column->sortAction($builder));
    }

    public function test_searchable_defaults_to_using_the_columns_own_name_and_any_like_mode(): void
    {
        $column = TextColumn::make('title')->searchable();

        $this->assertTrue($column->isSearchable());
        $this->assertSame('title', $column->searchColumn());
        $this->assertSame(LikeMode::Any, $column->searchMode());
    }

    public function test_searchable_accepts_an_explicit_column_name(): void
    {
        $column = TextColumn::make('title')->searchable('custom_search_column');

        $this->assertTrue($column->isSearchable());
        $this->assertSame('custom_search_column', $column->searchColumn());
    }

    public function test_searchable_false_clears_both_the_search_column_and_the_search_mode(): void
    {
        $column = TextColumn::make('title')->searchable(false);

        $this->assertFalse($column->isSearchable());
        $this->assertNull($column->searchColumn());
        $this->assertNull($column->searchMode());
    }

    public function test_searchable_accepts_an_explicit_mode(): void
    {
        $column = TextColumn::make('title')->searchable(true, LikeMode::StartsWith);

        $this->assertSame(LikeMode::StartsWith, $column->searchMode());
    }

    public function test_searchable_mode_false_disables_the_search_mode_while_keeping_the_column_searchable(): void
    {
        $column = TextColumn::make('title')->searchable(true, false);

        $this->assertTrue($column->isSearchable());
        $this->assertNull($column->searchMode());
    }

    public function test_filterable_defaults_to_an_input_filter_with_the_columns_own_name(): void
    {
        $column = TextColumn::make('title')->filterable();

        $this->assertTrue($column->isFilterable());
        $this->assertInstanceOf(InputFilter::class, $column->filter());
        $this->assertSame('title', $column->filter()->name());
    }

    public function test_filterable_accepts_an_explicit_filter_name(): void
    {
        $column = TextColumn::make('title')->filterable('custom_filter_name');

        $this->assertInstanceOf(InputFilter::class, $column->filter());
        $this->assertSame('custom_filter_name', $column->filter()->name());
    }

    public function test_filterable_with_an_array_builds_a_select_filter_with_those_options(): void
    {
        $options = ['a' => 'A', 'b' => 'B'];
        $column = TextColumn::make('title')->filterable($options);

        $filter = $column->filter();

        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame('title', $filter->name());
        $this->assertSame($options, $filter->getOptions());
    }

    public function test_filterable_with_an_explicit_mode_and_options_together(): void
    {
        $options = ['a' => 'A', 'b' => 'B'];
        $column = TextColumn::make('title')->filterable(true, LikeMode::StartsWith, $options);

        $filter = $column->filter();

        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame($options, $filter->getOptions());

        // With the like mode resolved, the filter should apply a `startsWith` LIKE pattern.
        $query = Post::query();
        $state = DataTableState::fromArray(['filters' => ['title' => 'a']]);
        $filter->apply($query, $state);

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertSame(['a%', '\\'], $query->getBindings());
    }

    public function test_filterable_with_a_collection_builds_a_select_filter_with_those_options(): void
    {
        $filter = TextColumn::make('status')->filterable(collect(['a' => 'A']))->filter();

        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame(['a' => 'A'], $filter->getOptions());
    }

    public function test_filterable_false_clears_the_filter(): void
    {
        $column = TextColumn::make('title')->filterable()->filterable(false);

        $this->assertFalse($column->isFilterable());
        $this->assertNull($column->filter());
    }

    public function test_format_using_changes_the_rendered_value(): void
    {
        $column = TextColumn::make('title')->formatUsing(fn (mixed $value) => Str::upper((string) $value));

        $this->assertSame('HELLO', $column->build(['title' => 'hello']));
    }

    public function test_format_using_receives_the_value_row_and_column(): void
    {
        $seen = [];
        $column = TextColumn::make('title')->formatUsing(function (mixed $value, mixed $row, $col) use (&$seen) {
            $seen = [$value, $row, $col];

            return $value;
        });

        $row = ['title' => 'hello'];
        $column->build($row);

        $this->assertSame('hello', $seen[0]);
        $this->assertSame($row, $seen[1]);
        $this->assertSame($column, $seen[2]);
    }

    public function test_build_renders_the_configured_view_instead_of_the_default_render(): void
    {
        $column = TextColumn::make('title')->view('fixtures::column-preview');

        $html = $column->build(['title' => 'hello']);

        $this->assertSame("Value: hello | Column: title | Extra: \n", $html);
    }

    public function test_build_merges_extra_view_data_from_an_array(): void
    {
        $column = TextColumn::make('title')->view('fixtures::column-preview', ['extra' => 'from-array']);

        $html = $column->build(['title' => 'hello']);

        $this->assertSame("Value: hello | Column: title | Extra: from-array\n", $html);
    }

    public function test_build_merges_extra_view_data_from_a_closure(): void
    {
        $column = TextColumn::make('title')->view(
            'fixtures::column-preview',
            fn (mixed $value, mixed $row, mixed $column) => ['extra' => 'closure-'.$value],
        );

        $html = $column->build(['title' => 'hello']);

        $this->assertSame("Value: hello | Column: title | Extra: closure-hello\n", $html);
    }

    public function test_build_calls_to_html_directly_when_the_value_implements_htmlable(): void
    {
        $htmlable = new class implements Htmlable
        {
            public function toHtml(): string
            {
                return '<strong>rich</strong>';
            }
        };

        $column = TextColumn::make('title')->formatUsing(fn () => $htmlable);

        $this->assertSame('<strong>rich</strong>', $column->build(['title' => 'ignored']));
    }

    public function test_render_implodes_arrays_with_a_comma_and_space_and_escapes_the_result(): void
    {
        $column = TextColumn::make('tags');

        $html = $column->build(['tags' => ['<b>x</b>', 'y']]);

        $this->assertSame('&lt;b&gt;x&lt;/b&gt;, y', $html);
    }

    public function test_render_html_escapes_plain_scalar_values(): void
    {
        $column = TextColumn::make('title');

        $this->assertSame('&lt;script&gt;', $column->build(['title' => '<script>']));
    }

    public function test_hide_and_show_toggle_is_hidden(): void
    {
        $column = TextColumn::make('title');

        $this->assertFalse($column->isHidden());

        $column->hide();
        $this->assertTrue($column->isHidden());

        $column->show();
        $this->assertFalse($column->isHidden());
    }

    public function test_name_and_label_expose_the_configured_values(): void
    {
        $column = TextColumn::make('title', 'Custom Label');

        $this->assertSame('title', $column->name());
        $this->assertSame('Custom Label', $column->getLabel());
    }

    public function test_make_derives_a_default_label_from_the_name_when_none_is_given(): void
    {
        $column = TextColumn::make('user.full_name');

        $this->assertSame('User Full Name', $column->getLabel());
    }

    public function test_a_column_follows_the_table_for_dragging_and_resizing_until_it_says_otherwise(): void
    {
        $column = TextColumn::make('title');

        $this->assertTrue($column->isDraggable(true));
        $this->assertFalse($column->isDraggable(false));
        $this->assertTrue($column->isResizable(true));
        $this->assertFalse($column->isResizable(false));
    }

    public function test_a_column_can_opt_out_of_dragging_and_resizing_or_opt_in_to_them(): void
    {
        $column = TextColumn::make('title')->draggable(false)->resizable(false);

        $this->assertFalse($column->isDraggable(true));
        $this->assertFalse($column->isResizable(true));

        $column->draggable()->resizable();

        $this->assertTrue($column->isDraggable(false));
        $this->assertTrue($column->isResizable(false));
    }

    public function test_the_default_of_a_column_that_can_be_dragged_and_resized_is_yes(): void
    {
        $column = TextColumn::make('title');

        $this->assertTrue($column->isDraggable());
        $this->assertTrue($column->isResizable());
    }

    public function test_a_column_is_not_sticky_until_it_is_made_so(): void
    {
        $column = TextColumn::make('title');

        $this->assertFalse($column->isSticky());
        $this->assertTrue($column->sticky()->isSticky());
        $this->assertFalse($column->sticky(false)->isSticky());
    }

    public function test_a_sticky_column_can_not_be_dragged_whatever_the_table_or_the_column_says(): void
    {
        $column = TextColumn::make('title')->sticky();

        $this->assertFalse($column->isDraggable(true));
        $this->assertFalse($column->draggable()->isDraggable(true));
        $this->assertTrue($column->isResizable(true));

        $this->assertTrue($column->sticky(false)->isDraggable(true));
    }

    public function test_the_layout_options_are_not_turned_into_html_attributes_of_the_cells(): void
    {
        $column = TextColumn::make('title')->draggable(false)->resizable(false)->pinnable(false)->sticky();

        $this->assertSame([], $column->attributes());
    }

    public function test_a_column_follows_the_table_for_pinning_until_it_says_otherwise(): void
    {
        $column = TextColumn::make('title');

        $this->assertTrue($column->isPinnable(true));
        $this->assertFalse($column->isPinnable(false));
        $this->assertFalse($column->pinnable(false)->isPinnable(true));
        $this->assertTrue($column->pinnable()->isPinnable(false));
    }

    public function test_a_sticky_column_can_be_dragged_when_the_user_can_unpin_it(): void
    {
        $column = TextColumn::make('title')->sticky();

        $this->assertFalse($column->isDraggable(true));
        $this->assertFalse($column->isDraggable(true, pinnable: false));
        $this->assertTrue($column->isDraggable(true, pinnable: true));
        $this->assertFalse($column->draggable(false)->isDraggable(true, pinnable: true));
    }

    public function test_a_column_is_not_copyable_until_it_is_made_so(): void
    {
        $column = TextColumn::make('title');

        $this->assertFalse($column->isCopyable());
        $this->assertTrue($column->copyable()->isCopyable());
        $this->assertFalse($column->copyable(false)->isCopyable());
    }

    public function test_copyable_wraps_the_rendered_value_with_a_copy_button(): void
    {
        $column = TextColumn::make('title')->copyable();

        $this->assertMatchesRegularExpression(
            '#^<span class="inline-flex items-center gap-1">\s*hello\s*<tk:copyable content="hello" size="xs" variant="none" /></span>\s*$#',
            $column->build(['title' => 'hello']),
        );
    }

    public function test_copyable_copies_the_export_value_rather_than_the_rendered_markup(): void
    {
        $htmlable = new class implements Htmlable
        {
            public function toHtml(): string
            {
                return '<strong>rich</strong>';
            }
        };

        $column = TextColumn::make('title')->copyable()->formatUsing(fn () => $htmlable);

        $html = $column->build(['title' => 'ignored']);

        $this->assertStringContainsString('<strong>rich</strong>', $html);
        $this->assertStringContainsString('content="ignored"', $html);
    }

    public function test_copyable_does_nothing_for_a_blank_value(): void
    {
        $column = TextColumn::make('title')->copyable();

        $html = $column->build(['title' => null]);

        $this->assertStringNotContainsString('tk:copyable', $html);
    }

    public function test_copyable_does_nothing_for_a_whitespace_value(): void
    {
        $this->assertSame(' ', TextColumn::make('title')->copyable()->build(['title' => ' ']));
    }

    public function test_a_non_copyable_column_renders_unwrapped(): void
    {
        $column = TextColumn::make('title');

        $html = $column->build(['title' => 'hello']);

        $this->assertStringNotContainsString('tk:copyable', $html);
    }

    public function test_hidden_and_visible_set_the_visibility_instead_of_an_attribute(): void
    {
        $column = TextColumn::make('title')->hidden();

        $this->assertTrue($column->isHidden());
        $this->assertArrayNotHasKey('hidden', $column->attributes());
        $this->assertFalse($column->visible()->isHidden());
        $this->assertTrue($column->visible(false)->isHidden());
        $this->assertFalse($column->hidden(false)->isHidden());
    }

    public function test_a_camel_case_call_is_a_misspelt_method_not_an_attribute(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('TextColumn::hideColumn()');

        TextColumn::make('title')->hideColumn();
    }

    public function test_a_lowercase_call_still_sets_an_attribute(): void
    {
        $this->assertSame(['class' => 'w-10'], TextColumn::make('title')->class('w-10')->attributes());
    }

    public function test_label_sets_and_get_label_reads(): void
    {
        $this->assertSame('Heading', TextColumn::make('title')->label('Heading')->getLabel());
    }

    public function test_with_attribute_sets_any_html_attribute(): void
    {
        $this->assertSame(['aria-label' => 'Total'], TextColumn::make('title')->withAttribute('aria-label', 'Total')->attributes());
    }

    public function test_a_camel_case_attribute_call_points_to_with_attribute(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage("set one like that through ->withAttribute('aria-label', ...)");

        TextColumn::make('title')->ariaLabel('Total');
    }

    public function test_a_min_or_max_summary_keeps_an_htmlable_value_as_html(): void
    {
        $this->assertSame('<b>x</b>', TextColumn::make('title')->formatSummary('min', new HtmlString('<b>x</b>')));
        $this->assertSame('<b>x</b>', TextColumn::make('title')->formatSummary('max', new HtmlString('<b>x</b>')));
    }

    public function test_a_summary_lists_each_function_once(): void
    {
        $this->assertSame(['sum'], TextColumn::make('qty')->summarize('sum', 'sum')->getSummaries());
    }

    public function test_a_sum_that_is_not_a_number_is_shown_as_it_is(): void
    {
        $this->assertSame('n/a', TextColumn::make('qty')->formatSummary('sum', 'n/a'));
    }

    public function test_text_as_long_as_the_truncation_is_kept_whole(): void
    {
        $this->assertSame('abcde', TextColumn::make('title')->truncate(5)->build(['title' => 'abcde']));
    }

    public function test_truncation_counts_characters_not_bytes(): void
    {
        $this->assertSame('ação', TextColumn::make('title')->truncate(4)->build(['title' => 'ação']));
    }

    public function test_truncation_counts_an_escaped_character_as_one(): void
    {
        $this->assertSame('a &amp; b', TextColumn::make('title')->truncate(5)->build(['title' => 'a & b']));
    }

    public function test_a_truncation_below_one_keeps_one_character(): void
    {
        $this->assertSame('<span title="abc">a...</span>', TextColumn::make('title')->truncate(0)->build(['title' => 'abc']));
    }

    public function test_clipped_markup_has_its_text_trimmed_in_the_title(): void
    {
        $html = TextColumn::make('title')->truncate(3)->view('fixtures::column-preview')->build(['title' => 'x']);

        $this->assertStringContainsString('title="Value: x | Column: title | Extra:"', $html);
    }
}
