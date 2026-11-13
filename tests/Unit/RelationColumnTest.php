<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\RelationColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Stringable;

enum RelationTagStatus: string
{
    case Open = 'open';
}

enum RelationTagKind
{
    case Pinned;
}

class RelationColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_cells_render_with_the_relation_view(): void
    {
        $rendered = false;
        View::composer('datatable::columns.relation', function () use (&$rendered) {
            $rendered = true;
        });

        RelationColumn::make('tags')->build(['tags' => ['a']]);

        $this->assertTrue($rendered);
    }

    public function test_items_wraps_a_plain_array_and_stringifies_each_entry(): void
    {
        $column = RelationColumn::make('tags');

        $this->assertSame(['a', 'b'], $column->items(['a', 'b'])->all());
    }

    public function test_items_accepts_a_collection(): void
    {
        $column = RelationColumn::make('tags');

        $this->assertSame(['a', 'b'], $column->items(new Collection(['a', 'b']))->all());
    }

    public function test_items_stringifies_stringable_objects(): void
    {
        $column = RelationColumn::make('tags');

        $tag = new class implements Stringable
        {
            public function __toString(): string
            {
                return 'php';
            }
        };

        $this->assertSame(['php'], $column->items([$tag])->all());
    }

    public function test_items_wraps_a_single_scalar(): void
    {
        $column = RelationColumn::make('tags');

        $this->assertSame(['solo'], $column->items('solo')->all());
    }

    public function test_visible_items_shows_everything_by_default(): void
    {
        $column = RelationColumn::make('tags');

        $this->assertSame(['a', 'b', 'c'], $column->visibleItems(['a', 'b', 'c'])->all());
        $this->assertSame(0, $column->remainingCount(['a', 'b', 'c']));
    }

    public function test_max_truncates_the_visible_items_and_counts_the_remainder(): void
    {
        $column = RelationColumn::make('tags')->max(2);

        $this->assertSame(['a', 'b'], $column->visibleItems(['a', 'b', 'c', 'd'])->all());
        $this->assertSame(2, $column->remainingCount(['a', 'b', 'c', 'd']));
    }

    public function test_a_max_below_one_shows_one(): void
    {
        $column = RelationColumn::make('tags')->max(-1);

        $this->assertSame(['a'], $column->visibleItems(['a', 'b', 'c'])->all());
        $this->assertSame(2, $column->remainingCount(['a', 'b', 'c']));
    }

    public function test_a_null_max_shows_every_item_again(): void
    {
        $column = RelationColumn::make('tags')->max(1)->max(null);

        $this->assertSame(['a', 'b'], $column->visibleItems(['a', 'b'])->all());
    }

    public function test_filterable_matches_the_attribute_of_the_related_records(): void
    {
        $this->assertSame('tags.name', RelationColumn::make('tags')->attribute('name')->filterable()->filter()->getColumn());
    }

    public function test_remaining_count_is_zero_when_max_is_not_exceeded(): void
    {
        $column = RelationColumn::make('tags')->max(5);

        $this->assertSame(0, $column->remainingCount(['a', 'b']));
    }

    public function test_build_renders_a_badge_per_item(): void
    {
        $column = RelationColumn::make('tags');

        $html = $column->build(['tags' => ['a', 'b']]);

        $this->assertSame(2, substr_count($html, '<tk:badge'));
        $this->assertStringContainsString('<tk:badge>a</tk:badge>', $html);
        $this->assertStringContainsString('<tk:badge>b</tk:badge>', $html);
    }

    public function test_markup_from_format_using_is_kept_in_the_badges(): void
    {
        $column = RelationColumn::make('tags')->formatUsing(fn (array $tags) => [new HtmlString('<b>'.implode(',', $tags).'</b>')]);

        $this->assertStringContainsString('<tk:badge><b>a,b</b></tk:badge>', $column->build(['tags' => ['a', 'b']]));
        $this->assertInstanceOf(HtmlString::class, $column->items(new HtmlString('<i>x</i>'))->first());
    }

    public function test_build_adds_a_remainder_badge_when_max_is_exceeded(): void
    {
        $column = RelationColumn::make('tags')->max(1);

        $html = $column->build(['tags' => ['a', 'b', 'c']]);

        $this->assertSame(2, substr_count($html, '<tk:badge'));
        $this->assertStringContainsString('<tk:badge>a</tk:badge>', $html);
        $this->assertStringContainsString('<span aria-hidden="true">+2</span>', $html);
        $this->assertStringContainsString('<span class="sr-only">2 more</span>', $html);

        app()->setLocale('pt_BR');

        $this->assertStringContainsString('<span class="sr-only">2 a mais</span>', $column->build(['tags' => ['a', 'b', 'c']]));
    }

    public function test_build_renders_nothing_for_an_empty_list(): void
    {
        $column = RelationColumn::make('tags');

        $this->assertSame('', trim($column->build(['tags' => []])));
    }

    public function test_an_enum_attribute_is_listed_by_its_value_and_blank_items_are_dropped(): void
    {
        $column = RelationColumn::make('tags')->attribute('status');

        $row = ['tags' => [['status' => RelationTagStatus::Open], ['status' => null], ['status' => ''], ['status' => RelationTagKind::Pinned]]];

        $this->assertSame(['open', 'Pinned'], $column->value($row));
        $this->assertSame(2, substr_count($column->build($row), '<tk:badge'));
    }

    public function test_a_list_of_only_blank_items_renders_nothing(): void
    {
        $column = RelationColumn::make('tags')->attribute('name');

        $this->assertSame('', trim($column->build(['tags' => [['name' => null], ['name' => ' ']]])));
    }
}
