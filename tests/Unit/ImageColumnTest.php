<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\ImageColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;

class ImageColumnTest extends TestCase
{
    public function test_configure_sets_the_image_view(): void
    {
        $column = ImageColumn::make('avatar');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.image', $property->getValue($column));
    }

    public function test_resolve_url_returns_null_for_a_blank_value(): void
    {
        $column = ImageColumn::make('avatar');

        $this->assertNull($column->resolveUrl(null));
        $this->assertNull($column->resolveUrl(''));
    }

    public function test_resolve_url_passes_through_absolute_and_data_urls_untouched(): void
    {
        $column = ImageColumn::make('avatar');

        $this->assertSame('http://example.com/a.png', $column->resolveUrl('http://example.com/a.png'));
        $this->assertSame('https://example.com/a.png', $column->resolveUrl('https://example.com/a.png'));
        $this->assertSame('//example.com/a.png', $column->resolveUrl('//example.com/a.png'));
        $this->assertSame('data:image/png;base64,abc', $column->resolveUrl('data:image/png;base64,abc'));
    }

    public function test_resolve_url_drops_a_data_url_that_is_not_an_image(): void
    {
        $column = ImageColumn::make('avatar');

        $this->assertNull($column->resolveUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertNull($column->resolveUrl('DATA:text/html;base64,PHNjcmlwdD4='));
    }

    public function test_resolve_url_resolves_a_relative_path_through_the_configured_disk(): void
    {
        Storage::fake('public');

        $column = ImageColumn::make('avatar');

        $this->assertSame(Storage::disk('public')->url('avatars/1.png'), $column->resolveUrl('avatars/1.png'));
    }

    public function test_disk_changes_which_disk_is_used_to_resolve_the_url(): void
    {
        Storage::fake('other');

        $column = ImageColumn::make('avatar')->disk('other');

        $this->assertSame(Storage::disk('other')->url('avatars/1.png'), $column->resolveUrl('avatars/1.png'));
    }

    public function test_size_and_get_size_round_trip(): void
    {
        $column = ImageColumn::make('avatar');

        $this->assertSame('h-16 w-16', $column->getSize());

        $column->size('h-8 w-8');

        $this->assertSame('h-8 w-8', $column->getSize());
    }

    public function test_build_renders_the_image_tag_when_a_url_resolves(): void
    {
        $column = ImageColumn::make('avatar');

        $html = $column->build(['avatar' => 'http://example.com/a.png']);

        $this->assertStringContainsString('src="http://example.com/a.png"', $html);
        $this->assertStringContainsString('alt="Avatar"', $html);
        $this->assertStringContainsString('h-16 w-16', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
    }

    public function test_build_renders_nothing_when_the_value_is_blank(): void
    {
        $column = ImageColumn::make('avatar');

        $this->assertSame('', trim($column->build(['avatar' => null])));
    }

    public function test_a_list_of_images_shows_each_one(): void
    {
        $html = ImageColumn::make('photos')->build(['photos' => ['http://example.com/a.png', '', 'http://example.com/b.png']]);

        $this->assertStringContainsString('src="http://example.com/a.png"', $html);
        $this->assertStringContainsString('src="http://example.com/b.png"', $html);
        $this->assertSame(2, substr_count($html, '<img'));
    }

    public function test_a_subclass_can_build_the_url_from_the_row(): void
    {
        $column = TenantImageColumn::make('avatar');

        $this->assertStringContainsString('src="https://cdn.example.com/acme/a.png"', $column->build(['avatar' => 'a.png', 'tenant' => 'acme']));
    }
}

class TenantImageColumn extends ImageColumn
{
    public function resolveUrl(mixed $value, mixed $row = null): ?string
    {
        return "https://cdn.example.com/{$row['tenant']}/{$value}";
    }
}
