<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\LinkColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\View\ViewException;
use ReflectionProperty;

enum LinkStatus: string
{
    case Open = 'open';
}

enum LinkKind
{
    case Draft;
}

class LinkAuthor extends Model
{
    protected $guarded = [];
}

class LinkColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_configure_sets_the_link_view(): void
    {
        $column = LinkColumn::make('website');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.link', $property->getValue($column));
    }

    public function test_resolve_url_defaults_to_the_value_itself_when_it_is_a_string(): void
    {
        $column = LinkColumn::make('website');

        $this->assertSame('https://example.com', $column->resolveUrl('https://example.com', []));
    }

    public function test_resolve_url_returns_null_when_the_value_is_not_a_string_and_no_url_is_configured(): void
    {
        $column = LinkColumn::make('website');

        $this->assertNull($column->resolveUrl(null, []));
        $this->assertNull($column->resolveUrl(42, []));
        $this->assertNull($column->resolveUrl('', []));
    }

    public function test_url_accepts_a_static_string_overriding_the_value(): void
    {
        $column = LinkColumn::make('name')->url('/users/1');

        $this->assertSame('/users/1', $column->resolveUrl('Bob', []));
    }

    public function test_url_accepts_a_closure_receiving_the_value_and_row(): void
    {
        $column = LinkColumn::make('name')->url(fn ($value, $row) => '/users/'.$row['id']);

        $this->assertSame('/users/7', $column->resolveUrl('Bob', ['id' => 7]));
    }

    public function test_resolve_url_drops_a_javascript_url_coming_from_the_value(): void
    {
        $column = LinkColumn::make('website');

        $this->assertNull($column->resolveUrl('javascript:alert(document.cookie)', []));
    }

    public function test_resolve_url_drops_an_unsafe_url_built_by_a_closure(): void
    {
        $column = LinkColumn::make('name')->url(fn ($value, $row) => $row['website']);

        $this->assertNull($column->resolveUrl('Bob', ['website' => 'javascript:alert(1)']));
    }

    public function test_build_renders_an_unsafe_value_as_plain_text_instead_of_a_link(): void
    {
        $column = LinkColumn::make('website');

        $html = $column->build(['website' => 'javascript:alert(1)']);

        $this->assertStringNotContainsString('href', $html);
        $this->assertStringContainsString('javascript:alert(1)', $html);
    }

    public function test_target_defaults_to_null(): void
    {
        $column = LinkColumn::make('website');

        $this->assertNull($column->getTarget());
    }

    public function test_target_defaults_to_blank_when_called_without_arguments(): void
    {
        $column = LinkColumn::make('website')->target();

        $this->assertSame('_blank', $column->getTarget());
    }

    public function test_target_accepts_an_explicit_value_or_null(): void
    {
        $column = LinkColumn::make('website')->target('_self');

        $this->assertSame('_self', $column->getTarget());

        $column->target(null);

        $this->assertNull($column->getTarget());
    }

    public function test_build_renders_a_link_with_the_resolved_url_and_target(): void
    {
        $column = LinkColumn::make('website')->target();

        $html = $column->build(['website' => 'https://example.com']);

        $this->assertStringContainsString('tk:link', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('>https://example.com<', $html);
    }

    public function test_build_renders_no_target_when_the_column_has_none(): void
    {
        $html = LinkColumn::make('website')->build(['website' => 'https://example.com']);

        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringNotContainsString('target=', $html);
    }

    public function test_build_falls_back_to_the_plain_value_when_no_url_resolves(): void
    {
        $column = LinkColumn::make('rank');

        $html = $column->build(['rank' => 3]);

        $this->assertStringNotContainsString('tk:link', $html);
        $this->assertSame('3', trim($html));
    }

    public function test_build_shows_an_enum_or_a_list_as_the_text_it_exports(): void
    {
        $column = LinkColumn::make('status');

        $this->assertSame('open', trim($column->build(['status' => LinkStatus::Open])));
        $this->assertSame('Draft', trim($column->build(['status' => LinkKind::Draft])));
        $this->assertSame('a, b', trim($column->build(['status' => ['a', 'b']])));
    }

    public function test_build_keeps_the_markup_format_using_gives_as_the_link_text(): void
    {
        $column = LinkColumn::make('website')->formatUsing(fn () => new HtmlString('<b>Site</b>'));

        $html = $column->build(['website' => 'https://example.com']);

        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('><b>Site</b><', $html);
    }

    public function test_build_refuses_a_model_as_the_export_does(): void
    {
        $column = LinkColumn::make('author');

        // Thrown inside the view, so wrapped in a ViewException.
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('The data table column [author] reads a ['.LinkAuthor::class.'] model');

        $column->build(['author' => new LinkAuthor(['name' => 'Ada'])]);
    }

    public function test_build_renders_no_link_for_a_blank_value(): void
    {
        $column = LinkColumn::make('website')->url('https://example.com');

        $this->assertSame('', trim($column->build(['website' => null])));
        $this->assertStringContainsString('href="https://example.com"', $column->build(['website' => 'Example']));
    }
}
