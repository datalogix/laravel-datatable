<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

uses(TestCase::class, RendersTallKitStubs::class);

test('get url returns null for a blank value', function () {
    $column = FileColumn::make('attachment');

    expect($column->getUrl(null))->toBeNull();
    expect($column->getUrl(''))->toBeNull();
});

dataset('absoluteUrls', fn () => [
    'http' => ['http://example.com/a.pdf'],
    'https' => ['https://example.com/a.pdf'],
    'protocol relative' => ['//cdn.example.com/a.pdf'],
    'upper case scheme' => ['HTTPS://example.com/a.pdf'],
]);

test('get url passes through absolute urls untouched', function (string $url) {
    expect(FileColumn::make('attachment')->getUrl($url))->toBe($url);
})->with('absoluteUrls');

test('get url drops a data url instead of linking to it', function () {
    $column = FileColumn::make('attachment');

    expect($column->getUrl('data:text/html,<script>alert(1)</script>'))->toBeNull();
    expect($column->getUrl('Data:application/pdf;base64,JVBERi0='))->toBeNull();
});

test('get url resolves a relative path through the configured disk', function () {
    Storage::fake('public');

    $column = FileColumn::make('attachment');

    expect($column->getUrl('files/report.pdf'))->toBe(Storage::disk('public')->url('files/report.pdf'));
});

test('disk changes which disk is used to resolve the url', function () {
    Storage::fake('other');

    $column = FileColumn::make('attachment')->disk('other');

    expect($column->getUrl('files/report.pdf'))->toBe(Storage::disk('other')->url('files/report.pdf'));
});

dataset('filenames', fn () => [
    'disk path' => ['files/reports/report.pdf', 'report.pdf'],
    'url with a query' => ['http://example.com/files/report.pdf?x=1', 'report.pdf'],
    'upper case url, decoded' => ['HTTPS://example.com/a%20b.pdf', 'a b.pdf'],
    'protocol relative url, decoded' => ['//cdn.example.com/a%20b.pdf?x=1', 'a b.pdf'],
    'url without a path' => ['https://example.com', 'example.com'],
]);

test('filename extracts the basename', function (string $value, string $expected) {
    expect(FileColumn::make('attachment')->getFilename($value))->toBe($expected);
})->with('filenames');

dataset('blankFilenames', fn () => [
    'null' => [null],
    'an empty string' => [''],
    'only spaces' => ['   '],
]);

test('filename is null for a blank value', function (mixed $value) {
    expect(FileColumn::make('attachment')->getFilename($value))->toBeNull();
})->with('blankFilenames');

test('file size returns null for a blank or remote value', function () {
    $column = FileColumn::make('attachment');

    expect($column->getFileSize(null))->toBeNull();
    expect($column->getFileSize('http://example.com/a.pdf'))->toBeNull();
});

test('file size returns null when the file does not exist on disk', function () {
    Storage::fake('public');

    $column = FileColumn::make('attachment');

    expect($column->getFileSize('files/missing.pdf'))->toBeNull();
});

test('file size formats the stored files size', function () {
    Storage::fake('public');
    Storage::disk('public')->put('files/report.pdf', str_repeat('a', 2048));

    $column = FileColumn::make('attachment');

    expect($column->getFileSize('files/report.pdf'))->toBe('2 KB');
});

dataset('iconsByExtension', fn () => [
    'image' => ['photo.PNG', 'ph:file-image'],
    'video' => ['clip.mp4', 'ph:file-video'],
    'audio' => ['song.mp3', 'ph:file-audio'],
    'pdf' => ['report.pdf', 'ph:file-pdf'],
    'doc' => ['letter.docx', 'ph:file-doc'],
    'xls' => ['sheet.xlsx', 'ph:file-xls'],
    'ppt' => ['slides.pptx', 'ph:file-ppt'],
    'archive' => ['bundle.zip', 'ph:file-archive'],
    'csv' => ['rows.csv', 'ph:file-csv'],
    'text' => ['notes.txt', 'ph:file-text'],
]);

test('get icon maps known extensions to a file type icon', function (string $file, string $icon) {
    expect(FileColumn::make('attachment')->getIcon($file))->toBe($icon);
})->with('iconsByExtension');

test('get icon falls back to a generic file icon for unknown extensions', function () {
    $column = FileColumn::make('attachment');

    expect($column->getIcon('data.xyz'))->toBe('ph:file');
});

test('build renders a download link with filename and icon', function () {
    Storage::fake('public');
    Storage::disk('public')->put('files/report.pdf', 'contents');

    $column = FileColumn::make('attachment');

    $html = $column->build(['attachment' => 'files/report.pdf']);

    $this->assertStringContainsString('report.pdf', $html);
    $this->assertStringContainsString('ph:file-pdf', $html);
    $this->assertStringContainsString(Storage::disk('public')->url('files/report.pdf'), $html);
    $this->assertStringContainsString('target="_blank"', $html);
});

test('build renders no link for a data url', function () {
    $this->assertStringNotContainsString('tk:link', FileColumn::make('attachment')->build(['attachment' => 'data:text/html,x']));
});

test('build renders nothing for a blank value', function () {
    $column = FileColumn::make('attachment');

    expect(trim($column->build(['attachment' => null])))->toBe('');
});

test('the size is not shown by default', function () {
    Storage::fake('public');
    Storage::disk('public')->put('files/report.pdf', str_repeat('x', 2048));

    $column = FileColumn::make('file');

    expect($column->hasSize())->toBeFalse();
    $this->assertStringNotContainsString('2 KB', $column->build(['file' => 'files/report.pdf']));
});

test('the size is shown when asked for', function () {
    Storage::fake('public');
    Storage::disk('public')->put('files/report.pdf', str_repeat('x', 2048));

    $this->assertStringContainsString('(2 KB)', FileColumn::make('file')->withSize()->build(['file' => 'files/report.pdf']));
});

test('filename of a url is decoded and a disk path is left as it is', function () {
    $column = FileColumn::make('attachment');

    expect($column->getFilename('https://cdn.example.com/files/Relat%C3%B3rio%20final.pdf?sig=abc'))->toBe('Relatório final.pdf');
    expect($column->getFilename('files/100%20.pdf'))->toBe('100%20.pdf');
});

test('filename of a disk path keeps a hash or a question mark', function () {
    $column = FileColumn::make('file');

    expect($column->getFilename('uploads/report#1.pdf'))->toBe('report#1.pdf');
    expect($column->getFilename('uploads/what?.pdf'))->toBe('what?.pdf');
});

test('icon comes from the file name not from a url query', function () {
    $column = FileColumn::make('file');

    expect($column->getIcon('https://s3.example.com/files/report.pdf?X-Amz-Signature=abc'))->toBe('ph:file-pdf');
    expect($column->getIcon('uploads/report#1.pdf'))->toBe('ph:file-pdf');
    expect($column->getIcon(null))->toBe('ph:file');
});
