<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

uses(TestCase::class, RendersTallKitStubs::class);

beforeEach(function () {
    // The default format follows the locale; these pin the Brazilian one.
    app()->setLocale('pt_BR');
});

test('null renders as an empty string', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => null]))->toBe('');
});

test('empty string renders as an empty string', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '']))->toBe('');
});

test('a date only string renders using the date only format', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '2024-01-02']))->toBe('02/01/2024');
});

test('a datetime string with a time component renders using the datetime format', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '2024-01-02 03:04:05']))->toBe('02/01/2024 03:04:05');
});

test('a carbon instance at midnight is still a date time', function () {
    $column = DateColumn::make('created_at');
    $value = Carbon::create(2024, 1, 2, 0, 0, 0);

    expect($column->build(['created_at' => $value]))->toBe('02/01/2024 00:00:00');
    expect(DateColumn::make('created_at')->date()->build(['created_at' => $value]))->toBe('02/01/2024');
});

test('a date time at midnight utc is moved to the display timezone', function () {
    $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

    expect($column->build(['created_at' => Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC')]))->toBe('31/12/2025 21:00:00');
});

test('a plain date string padded with spaces is still a date', function () {
    expect(DateColumn::make('day')->timezone('America/Sao_Paulo')->build(['day' => ' 2024-01-02 ']))->toBe('02/01/2024');
});

test('date time forces the time on a plain date string', function () {
    expect(DateColumn::make('day')->dateTime()->build(['day' => '2024-01-02']))->toBe('02/01/2024 00:00:00');
});

test('the models cast says whether the value is a date or a date time', function () {
    $model = new class extends Model
    {
        protected $casts = ['born_on' => 'date', 'seen_at' => 'datetime:Y-m-d'];
    };

    $model->setRawAttributes(['born_on' => '2024-01-02 00:00:00', 'seen_at' => '2024-01-02 00:00:00']);

    expect(DateColumn::make('born_on')->timezone('America/Sao_Paulo')->build($model))->toBe('02/01/2024');
    expect(DateColumn::make('seen_at')->timezone('America/Sao_Paulo')->build($model))->toBe('01/01/2024 21:00:00');
    expect(DateColumn::make('born_on')->exportValue($model))->toBe('2024-01-02');
});

test('a carbon instance not at start of day uses the datetime format', function () {
    $column = DateColumn::make('created_at');
    $value = Carbon::create(2024, 1, 2, 3, 4, 5);

    expect($column->build(['created_at' => $value]))->toBe('02/01/2024 03:04:05');
});

test('mysqls zero date shows as nothing', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '0000-00-00 00:00:00']))->toBe('');
    expect($column->build(['created_at' => '0000-00-00']))->toBe('');
});

test('a zero date padded with spaces shows as nothing', function () {
    expect(DateColumn::make('created_at')->build(['created_at' => ' 0000-00-00']))->toBe('');
});

test('mysqls zero date is not exported', function () {
    $column = DateColumn::make('created_at');

    expect($column->exportValue(['created_at' => '0000-00-00 00:00:00']))->toBeNull();
    expect($column->exportValue(['created_at' => '0000-00-00']))->toBeNull();
});

test('mysqls zero date is not copied', function () {
    expect(DateColumn::make('created_at')->copyable()->build(['created_at' => '0000-00-00 00:00:00']))->toBe('');
});

test('an exporter still gets mysqls zero date', function () {
    expect(DateColumn::make('created_at')->exportUsing(fn () => 'zero')->exportValue(['created_at' => '0000-00-00']))->toBe('zero');
});

test('a unix timestamp is a date time as a number or as digits', function () {
    $column = DateColumn::make('created_at')->format('Y-m-d H:i');

    expect($column->build(['created_at' => 1700000000]))->toBe('2023-11-14 22:13');
    expect($column->build(['created_at' => '1700000000']))->toBe('2023-11-14 22:13');
});

test('a unix timestamp is read in the app timezone', function () {
    config(['app.timezone' => 'America/Sao_Paulo']);

    expect(DateColumn::make('created_at')->format('Y-m-d H:i')->build(['created_at' => 1700000000]))->toBe('2023-11-14 19:13');
});

test('an unparseable scalar value is html escaped when falling back', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '<script>']))->toBe('&lt;script&gt;');
});

test('an unparseable non scalar value falls back to an empty string', function () {
    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => ['not', 'a', 'date']]))->toBe('');
});

test('format overrides the default format for the date only branch', function () {
    $column = DateColumn::make('created_at')->format('Y');

    expect($column->build(['created_at' => '2024-01-02']))->toBe('2024');
});

test('format overrides the default format for the datetime branch', function () {
    $column = DateColumn::make('created_at')->format('Y-m-d');

    expect($column->build(['created_at' => '2024-01-02 03:04:05']))->toBe('2024-01-02');
});

test('format names months and days in the app language', function () {
    $column = DateColumn::make('created_at')->format('d M Y');

    app()->setLocale('pt_BR');
    expect($column->build(['created_at' => '2024-02-02']))->toBe('02 fev 2024');

    app()->setLocale('en');
    expect($column->build(['created_at' => '2024-02-02']))->toBe('02 Feb 2024');
});

test('the default format follows the app locale', function () {
    $column = DateColumn::make('created_at');

    app()->setLocale('en');
    expect($column->build(['created_at' => '2024-01-02']))->toBe('01/02/2024');
    expect($column->build(['created_at' => '2024-01-02 03:04:05']))->toBe('01/02/2024 3:04:05 AM');

    app()->setLocale('de');
    expect($column->build(['created_at' => '2024-01-02']))->toBe('02.01.2024');
});

test('the default formats can be set in the config', function () {
    config(['datatable.date' => ['format' => 'd M Y', 'datetime_format' => 'd M Y, H:i', 'timezone' => null]]);

    $column = DateColumn::make('created_at');

    expect($column->build(['created_at' => '2024-01-02']))->toBe('02 jan 2024');
    expect($column->build(['created_at' => '2024-01-02 03:04:05']))->toBe('02 jan 2024, 03:04');
    expect(DateColumn::make('created_at')->format('Y')->build(['created_at' => '2024-01-02']))->toBe('2024');
});

test('a date time is shown in the column timezone', function () {
    $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

    expect($column->build(['created_at' => Carbon::parse('2024-01-02 01:30:00', 'UTC')]))->toBe('01/01/2024 22:30:00');
    expect($column->getTimezone())->toBe('America/Sao_Paulo');
});

test('the timezone can be set for every date column in the config', function () {
    config(['datatable.date.timezone' => 'America/Sao_Paulo']);

    expect(DateColumn::make('created_at')->build(['created_at' => '2024-01-02 01:30:00']))->toBe('01/01/2024 22:30:00');
    expect(DateColumn::make('created_at')->timezone('UTC')->getTimezone())->toBe('UTC');
});

test('a date without a time is never moved to another day', function () {
    $column = DateColumn::make('birthday')->timezone('America/Sao_Paulo');

    expect($column->build(['birthday' => '2024-01-02']))->toBe('02/01/2024');
    expect($column->exportValue(['birthday' => '2024-01-02']))->toBe('2024-01-02');
});

test('a date time exports in the column timezone', function () {
    $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

    expect($column->exportValue(['created_at' => '2024-01-02 01:30:00']))->toBe('2024-01-01 22:30:00');
});

test('a date object of a date column exports as its day', function () {
    expect(DateColumn::make('created_at')->date()->exportValue(['created_at' => new \DateTimeImmutable('2024-01-02')]))->toBe('2024-01-02');
});

test('a plain date string exports as its day', function () {
    expect(DateColumn::make('created_at')->exportValue(['created_at' => '2024-01-02']))->toBe('2024-01-02');
});

test('the export value leaves what is not a date to the column defaults', function () {
    $column = DateColumn::make('created_at');

    expect($column->exportValue(['created_at' => null]))->toBeNull();
    expect($column->exportValue(['created_at' => 'not-a-date']))->toBe('not-a-date');
    expect(DateColumn::make('created_at')->exportUsing(fn () => 'custom')->exportValue(['created_at' => '2024-01-02']))->toBe('custom');
});

test('a dotted name reads the cast of the related model', function () {
    $author = new class extends Model
    {
        protected $casts = ['born_on' => 'date'];
    };
    $author->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

    $post = new class extends Model {};
    $post->setRelation('author', $author);

    expect(DateColumn::make('author.born_on')->timezone('America/Sao_Paulo')->build($post))->toBe('02/01/2024');
});

test('a name through two relations reads the cast of the last model', function () {
    $author = new class extends Model
    {
        protected $casts = ['born_on' => 'date'];
    };
    $author->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

    $post = new class extends Model {};
    $post->setRelation('author', $author);

    $comment = new class extends Model {};
    $comment->setRelation('post', $post);

    expect(DateColumn::make('post.author.born_on')->timezone('America/Sao_Paulo')->build($comment))->toBe('02/01/2024');
});

test('an immutable date cast is a date', function () {
    $model = new class extends Model
    {
        protected $casts = ['born_on' => 'immutable_date'];
    };
    $model->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

    expect(DateColumn::make('born_on')->timezone('America/Sao_Paulo')->build($model))->toBe('02/01/2024');
});

test('a summary given as a plain date of a date time cast is a date time', function () {
    $model = new class extends Model
    {
        protected $casts = ['seen_at' => 'datetime'];
    };

    expect(DateColumn::make('seen_at')->timezone('America/Sao_Paulo')->formatSummary('max', '2026-01-01', $model))->toBe('31/12/2025 21:00:00');
});

test('text given by format using is shown as it is', function () {
    $value = Carbon::create(2026, 1, 2, 10, 0, 0);

    $column = DateColumn::make('created_at')->formatUsing(fn (Carbon $date) => $date->format('d/m/Y'));
    expect($column->build(['created_at' => $value]))->toBe('02/01/2026');

    $column = DateColumn::make('created_at')->formatUsing(fn () => '2 days ago');
    expect($column->build(['created_at' => $value]))->toBe('2 days ago');
});

test('text given by format using is escaped', function () {
    $column = DateColumn::make('created_at')->formatUsing(fn () => '<b>soon</b>');

    expect($column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]))->toBe('&lt;b&gt;soon&lt;/b&gt;');
});

test('a stringable given by format using is shown as its text', function () {
    $column = DateColumn::make('created_at')->formatUsing(fn () => str('in 2 days'));

    expect($column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]))->toBe('in 2 days');
});

test('a list given by format using shows as nothing', function () {
    $column = DateColumn::make('created_at')->formatUsing(fn () => ['x']);

    expect($column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]))->toBe('');
});

test('a date given by format using is still formatted by the column', function () {
    $column = DateColumn::make('created_at')->format('d/m/Y')->formatUsing(fn (Carbon $date) => $date->addDay());

    expect($column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]))->toBe('03/01/2026');
});

test('format using leaves the export and summaries alone', function () {
    $column = DateColumn::make('created_at')->formatUsing(fn () => '2 days ago');

    expect($column->exportValue(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]))->toBe('2026-01-02 10:00:00');
    expect($column->formatSummary('max', '2026-01-02'))->toBe('02/01/2026');
});

test('date and timezone set after filterable reach its filter', function () {
    $filtered = fn (DateColumn $column) => DataTableBuilder::make(key: 'dates')
        ->for(Post::class)
        ->column($column)
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]));

    // A date is matched as it is stored, whatever the timezone.
    $date = $filtered(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->filterable()->date());

    $this->assertStringContainsString('strftime(\'%Y-%m-%d\', "created_at") >= cast(? as text)', $date->toSql());
    expect($date->getBindings())->toBe(['2026-01-02', '2026-01-02']);

    // A date-time by the day it falls on in the column's timezone.
    $dateTime = $filtered(DateColumn::make('created_at')->date()->filterable()->dateTime()->timezone('America/Sao_Paulo'));

    $this->assertStringContainsString('"created_at" >= ? and "created_at" < ?', $dateTime->toSql());
    expect($dateTime->getBindings())->toBe(['2026-01-02 03:00:00', '2026-01-03 03:00:00']);
});

test('a timezone set before filterable reaches its filter', function () {
    $query = DataTableBuilder::make(key: 'dates')
        ->for(Post::class)
        ->column(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->filterable())
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]));

    expect($query->getBindings())->toBe(['2026-01-02 03:00:00', '2026-01-03 03:00:00']);
});

/**
 * @return array<string, array{0: string}>
 */
dataset('importedDateTimes', fn () => [
    'with a space and seconds' => ['2026-01-01 09:00:00'],
    'with a T' => ['2026-01-01T09:00:00'],
    'without seconds' => ['2026-01-01 09:00'],
    'padded with spaces' => [' 2026-01-01 09:00:00 '],
]);

test('an imported date time goes from the display timezone back to the apps', function (string $value) {
    config(['app.timezone' => 'UTC']);

    expect(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue($value))->toBe('2026-01-01 12:00:00');
})->with('importedDateTimes');

test('an imported date time goes back to an app timezone other than utc', function () {
    config(['app.timezone' => 'Europe/Lisbon']);

    expect(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue('2026-07-01 09:00:00'))->toBe('2026-07-01 13:00:00');
});

test('an imported value that is not text is left as it is', function () {
    $value = Carbon::create(2026, 1, 1, 9);

    expect(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue($value))->toBe($value);
});

test('an impossible date time is imported as it is', function () {
    expect(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue('2026-13-01 10:00'))->toBe('2026-13-01 10:00');
});

test('local date of a zero date is null', function () {
    // Both callers check for a zero date first: this is the guard of localDate() itself.
    expect(ZeroDateProbeColumn::make('created_at')->probeLocalDate('0000-00-00 00:00:00'))->toBeNull();
});

class ZeroDateProbeColumn extends DateColumn
{
    public function probeLocalDate(mixed $value): ?array
    {
        return $this->localDate($value);
    }
}

test('since shows relative time through tallkit, in the display timezone', function () {
    $column = DateColumn::make('created_at')->since()->timezone('America/Sao_Paulo');

    expect($column->isSince())->toBeTrue()
        ->and(DateColumn::make('created_at')->isSince())->toBeFalse();

    $html = $column->build(['created_at' => '2026-01-02 15:00:00']);

    $this->assertStringContainsString('<tk:time', $html);
    $this->assertStringContainsString('value="2026-01-02 12:00:00"', $html);
    $this->assertStringContainsString('format="LLL"', $html);
    expect($column->exportValue(['created_at' => '2026-01-02 15:00:00']))->toBe('2026-01-02 12:00:00');
});

test('since on a date only column shows the date alone in the tooltip', function () {
    $html = DateColumn::make('born_on')->date()->since()->build(['born_on' => '2026-01-02']);

    $this->assertStringContainsString('format="LL"', $html);
    expect(trim(DateColumn::make('born_on')->since()->build(['born_on' => null])))->toBe('');
});
