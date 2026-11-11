<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use ReflectionProperty;

class FileColumnTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_configure_sets_the_file_view(): void
    {
        $column = FileColumn::make('attachment');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.file', $property->getValue($column));
    }

    public function test_resolve_url_returns_null_for_a_blank_value(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertNull($column->resolveUrl(null));
        $this->assertNull($column->resolveUrl(''));
    }

    public function test_resolve_url_passes_through_absolute_urls_untouched(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('http://example.com/a.pdf', $column->resolveUrl('http://example.com/a.pdf'));
    }

    public function test_resolve_url_drops_a_data_url_instead_of_linking_to_it(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertNull($column->resolveUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertNull($column->resolveUrl('Data:application/pdf;base64,JVBERi0='));
    }

    public function test_resolve_url_resolves_a_relative_path_through_the_configured_disk(): void
    {
        Storage::fake('public');

        $column = FileColumn::make('attachment');

        $this->assertSame(Storage::disk('public')->url('files/report.pdf'), $column->resolveUrl('files/report.pdf'));
    }

    public function test_disk_changes_which_disk_is_used_to_resolve_the_url(): void
    {
        Storage::fake('other');

        $column = FileColumn::make('attachment')->disk('other');

        $this->assertSame(Storage::disk('other')->url('files/report.pdf'), $column->resolveUrl('files/report.pdf'));
    }

    public function test_filename_extracts_the_basename(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('report.pdf', $column->filename('files/reports/report.pdf'));
        $this->assertSame('report.pdf', $column->filename('http://example.com/files/report.pdf?x=1'));
        $this->assertNull($column->filename(null));
    }

    public function test_file_size_returns_null_for_a_blank_or_remote_value(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertNull($column->fileSize(null));
        $this->assertNull($column->fileSize('http://example.com/a.pdf'));
    }

    public function test_file_size_returns_null_when_the_file_does_not_exist_on_disk(): void
    {
        Storage::fake('public');

        $column = FileColumn::make('attachment');

        $this->assertNull($column->fileSize('files/missing.pdf'));
    }

    public function test_file_size_formats_the_stored_files_size(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('files/report.pdf', str_repeat('a', 2048));

        $column = FileColumn::make('attachment');

        $this->assertSame(Number::fileSize(2048), $column->fileSize('files/report.pdf'));
    }

    public function test_resolve_icon_maps_known_extensions_to_a_file_type_icon(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('ph:file-pdf', $column->resolveIcon('report.pdf'));
        $this->assertSame('ph:file-image', $column->resolveIcon('photo.PNG'));
        $this->assertSame('ph:file-archive', $column->resolveIcon('bundle.zip'));
    }

    public function test_resolve_icon_falls_back_to_a_generic_file_icon_for_unknown_extensions(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('ph:file', $column->resolveIcon('data.xyz'));
    }

    public function test_build_renders_a_download_link_with_filename_and_icon(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('files/report.pdf', 'contents');

        $column = FileColumn::make('attachment');

        $html = $column->build(['attachment' => 'files/report.pdf']);

        $this->assertStringContainsString('report.pdf', $html);
        $this->assertStringContainsString('ph:file-pdf', $html);
        $this->assertStringContainsString(Storage::disk('public')->url('files/report.pdf'), $html);
    }

    public function test_build_renders_nothing_for_a_blank_value(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('', trim($column->build(['attachment' => null])));
    }

    public function test_the_size_is_shown_only_when_asked_for(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('files/report.pdf', str_repeat('x', 2048));

        $this->assertStringNotContainsString(Number::fileSize(2048), FileColumn::make('file')->build(['file' => 'files/report.pdf']));
        $this->assertStringContainsString(Number::fileSize(2048), FileColumn::make('file')->showSize()->build(['file' => 'files/report.pdf']));
        $this->assertFalse(FileColumn::make('file')->isSizeShown());
    }

    public function test_filename_of_a_url_is_decoded_and_a_disk_path_is_left_as_it_is(): void
    {
        $column = FileColumn::make('attachment');

        $this->assertSame('Relatório final.pdf', $column->filename('https://cdn.example.com/files/Relat%C3%B3rio%20final.pdf?sig=abc'));
        $this->assertSame('100%20.pdf', $column->filename('files/100%20.pdf'));
    }

    public function test_filename_of_a_disk_path_keeps_a_hash_or_a_question_mark(): void
    {
        $column = FileColumn::make('file');

        $this->assertSame('report#1.pdf', $column->filename('uploads/report#1.pdf'));
        $this->assertSame('what?.pdf', $column->filename('uploads/what?.pdf'));
    }

    public function test_icon_comes_from_the_file_name_not_from_a_url_query(): void
    {
        $column = FileColumn::make('file');

        $this->assertSame('ph:file-pdf', $column->resolveIcon('https://s3.example.com/files/report.pdf?X-Amz-Signature=abc'));
        $this->assertSame('ph:file-pdf', $column->resolveIcon('uploads/report#1.pdf'));
        $this->assertSame('ph:file', $column->resolveIcon(null));
    }
}
