<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\SaveErrors;
use Datalogix\DataTable\Import\Writers\RowByRowWriter;
use Datalogix\DataTable\Import\Writers\UpsertKeys;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

uses(TestCase::class);

/**
 * Stores its slug as bytes, the way a binary UUID key is kept.
 */
class BinarySlugPost extends Model
{
    protected $table = 'posts';

    protected $guarded = [];

    public function setSlugAttribute(string $value): void
    {
        $this->attributes['slug'] = hex2bin($value);
    }
}

test('binary key values make tuples of their own', function () {
    $keys = new UpsertKeys(new BinarySlugPost, ['slug']);

    expect($keys->tuple(['slug' => hex2bin('ff01')]))->not->toBe($keys->tuple(['slug' => hex2bin('fe02')]))
        ->and(UpsertKeys::looseTuple(['slug' => hex2bin('ff01')], ['slug']))->not->toBe(UpsertKeys::looseTuple(['slug' => hex2bin('fe02')], ['slug']))
        ->and(UpsertKeys::looseTuple(['slug' => ' Post-1 '], ['slug']))->toBe(UpsertKeys::looseTuple(['slug' => 'post-1'], ['slug']));
});

test('an upsert by a binary key creates the row with a new key instead of overwriting another record', function () {
    BinarySlugPost::create(['title' => 'Existing', 'slug' => 'aa01']);

    $writer = new RowByRowWriter(BinarySlugPost::query(), (new ImportConfiguration)->upsert(['slug']), new SaveErrors);
    $counts = ['created' => 0, 'updated' => 0];
    $errors = [];

    DB::transaction(function () use ($writer, &$counts, &$errors) {
        $writer->write([
            ['line' => 2, 'raw' => [], 'row' => ['slug' => 'ff99', 'title' => 'New one'], 'forced' => []],
            ['line' => 3, 'raw' => [], 'row' => ['slug' => 'aa01', 'title' => 'Existing edited'], 'forced' => []],
        ], $counts, $errors);
    });

    expect($counts)->toBe(['created' => 1, 'updated' => 1])
        ->and($errors)->toBe([])
        ->and(DB::table('posts')->orderBy('id')->pluck('title')->all())->toBe(['Existing edited', 'New one']);
});
