<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

beforeEach(function () {
    Schema::create('date_range_events', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->date('happens_on');
    });

    Schema::create('date_range_authors', function (Blueprint $table) {
        $table->id();
        $table->dateTime('birthday');
        $table->date('hired_on');
    });

    Schema::table('posts', fn (Blueprint $table) => $table->foreignId('author_id')->nullable());

    config(['datatable.date.timezone' => 'America/Sao_Paulo']);
});

test('a date column without a cast is matched as a date whatever the timezone', function () {
    DateRangeEvent::create(['title' => 'first', 'happens_on' => '2026-01-02']);
    DateRangeEvent::create(['title' => 'second', 'happens_on' => '2026-01-03']);

    $titles = fn (array $range) => DataTableBuilder::make(key: 'date-range-events')
        ->for(DateRangeEvent::class)
        ->column(TextColumn::make('title'))
        ->filter(DateRangeFilter::make('happens_on'))
        ->apply(DataTableState::fromArray(['filters' => ['happens_on' => $range]]))
        ->pluck('title')->all();

    expect($titles(['from' => '2026-01-02', 'to' => '2026-01-02']))->toBe(['first']);
    expect($titles(['from' => '2026-01-02']))->toBe(['first', 'second']);
});

test('a relation column follows the cast of the related model', function () {
    createPostOfAuthorBornOn('2026-01-02');

    $titles = postTitles(DateRangeFilter::make('birthday')->column('author.birthday'), ['from' => '2026-01-02', 'to' => '2026-01-02']);

    expect($titles)->toBe(['Hello']);

    $filter = new class('birthday', 'Birthday') extends DateRangeFilter
    {
        public function dateOnlyOn(Builder $query, string $column): bool
        {
            return $this->isDateOnly($query, $column);
        }
    };

    expect($filter->dateOnlyOn(DateRangePost::query(), 'author.birthday'))->toBeTrue();
});

test('a joined tables column follows its own type not the casts of the tables model', function () {
    createPostOfAuthorBornOn('2026-01-02');

    $titles = postTitles(DateRangeFilter::make('hired_on')->column('date_range_authors.hired_on'), ['from' => '2026-01-02', 'to' => '2026-01-02'], fn (Builder $query) => $query->join('date_range_authors', 'date_range_authors.id', '=', 'posts.author_id')->select('posts.*'));

    expect($titles)->toBe(['Hello']);
});

test('an explicit date only matches the stored day whatever the timezone', function () {
    insertPostsCreatedAt();

    $filter = DateRangeFilter::make('created_at')->date()->timezone('America/Sao_Paulo');

    expect(postTitles($filter, ['from' => '2026-01-02', 'to' => '2026-01-02']))->toBe(['late']);
});

test('a column qualified by the tables own name reads the models cast', function () {
    insertPostsCreatedAt();

    $filter = DateRangeFilter::make('created_at')->column('posts.created_at')->timezone('America/Sao_Paulo');

    $titles = DataTableBuilder::make(key: 'date-range-dated-posts')
        ->for(DateRangeDatedPost::class)
        ->column(TextColumn::make('title'))
        ->filter($filter)
        ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]))
        ->pluck('title')->all();

    expect($titles)->toBe(['late']);
});

function createPostOfAuthorBornOn(string $day): void
{
    $author = DateRangeAuthor::create(['birthday' => $day, 'hired_on' => $day]);

    DateRangePost::create(['title' => 'Hello', 'author_id' => $author->id]);
}

/**
 * @return array<int, string>
 */
function postTitles(DateRangeFilter $filter, array $range, ?\Closure $query = null): array
{
    $builder = DataTableBuilder::make(key: 'date-range-posts')
        ->for(DateRangePost::class)
        ->column(TextColumn::make('title'))
        ->filter($filter);

    if ($query instanceof \Closure) {
        $builder->modifyQueryUsing($query);
    }

    return $builder->apply(DataTableState::fromArray(['filters' => [$filter->getName() => $range]]))->pluck('title')->all();
}

/**
 * Two posts created at 01:00 UTC: on the 1st and 2nd in America/Sao_Paulo, on the 2nd and 3rd as stored.
 */
function insertPostsCreatedAt(): void
{
    DB::table('posts')->insert([
        ['title' => 'late', 'created_at' => '2026-01-02 01:00:00'],
        ['title' => 'next', 'created_at' => '2026-01-03 01:00:00'],
    ]);
}

class DateRangeEvent extends Model
{
    protected $table = 'date_range_events';

    protected $guarded = [];

    public $timestamps = false;
}

class DateRangePost extends Model
{
    protected $table = 'posts';

    protected $guarded = [];

    /**
     * A cast of the posts' own, named like a column of the joined authors table.
     */
    protected $casts = ['hired_on' => 'datetime'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(DateRangeAuthor::class, 'author_id');
    }
}

class DateRangeAuthor extends Model
{
    protected $table = 'date_range_authors';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['birthday' => 'date'];
}

class DateRangeDatedPost extends Model
{
    protected $table = 'posts';

    protected $guarded = [];

    protected $casts = ['created_at' => 'date'];
}
