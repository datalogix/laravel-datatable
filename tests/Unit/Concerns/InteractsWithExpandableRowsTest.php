<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;

class InteractsWithExpandableRowsTest extends TestCase
{
    public function test_has_row_expansion_is_false_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'expandable-none')->for(Post::class);

        $this->assertFalse($builder->hasRowExpansion());
    }

    public function test_has_row_expansion_is_true_once_configured(): void
    {
        $builder = DataTableBuilder::make(key: 'expandable-configured')
            ->for(Post::class)
            ->expandable(fn ($row) => 'details');

        $this->assertTrue($builder->hasRowExpansion());
    }

    public function test_build_row_expansion_renders_a_plain_string_return_value(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $builder = DataTableBuilder::make(key: 'expandable-string')
            ->for(Post::class)
            ->expandable(fn ($row) => "Details for {$row->title}");

        $this->assertSame('Details for Hello', $builder->buildRowExpansion($post));
    }

    public function test_build_row_expansion_escapes_a_plain_string_return_value(): void
    {
        $builder = DataTableBuilder::make(key: 'expandable-escaped')
            ->for(Post::class)
            ->expandable(fn ($row) => '<b>bold</b>');

        $this->assertSame('&lt;b&gt;bold&lt;/b&gt;', $builder->buildRowExpansion(null));
    }

    public function test_build_row_expansion_renders_an_htmlable_return_value_as_is(): void
    {
        $html = new class implements Htmlable
        {
            public function toHtml(): string
            {
                return '<strong>raw</strong>';
            }
        };

        $builder = DataTableBuilder::make(key: 'expandable-htmlable')
            ->for(Post::class)
            ->expandable(fn ($row) => $html);

        $this->assertSame('<strong>raw</strong>', $builder->buildRowExpansion(null));
    }

    public function test_build_row_expansion_renders_a_view_return_value(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $builder = DataTableBuilder::make(key: 'expandable-view')
            ->for(Post::class)
            ->expandable(fn ($row) => view('fixtures::simple-view', ['row' => $row]));

        $this->assertSame('<p>Expanded Hello</p>', trim($builder->buildRowExpansion($post)));
    }
}
