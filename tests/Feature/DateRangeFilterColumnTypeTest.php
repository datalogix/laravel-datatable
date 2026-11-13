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

class DateRangeFilterColumnTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_a_date_column_without_a_cast_is_matched_as_a_date_whatever_the_timezone(): void
    {
        DateRangeEvent::create(['title' => 'first', 'happens_on' => '2026-01-02']);
        DateRangeEvent::create(['title' => 'second', 'happens_on' => '2026-01-03']);

        $titles = fn (array $range) => DataTableBuilder::make(key: 'date-range-events')
            ->for(DateRangeEvent::class)
            ->column(TextColumn::make('title'))
            ->filter(DateRangeFilter::make('happens_on'))
            ->apply(DataTableState::fromArray(['filters' => ['happens_on' => $range]]))
            ->pluck('title')->all();

        $this->assertSame(['first'], $titles(['from' => '2026-01-02', 'to' => '2026-01-02']));
        $this->assertSame(['first', 'second'], $titles(['from' => '2026-01-02']));
    }

    public function test_a_relation_column_follows_the_cast_of_the_related_model(): void
    {
        $this->createPostOfAuthorBornOn('2026-01-02');

        $titles = $this->postTitles(DateRangeFilter::make('birthday')->column('author.birthday'), ['from' => '2026-01-02', 'to' => '2026-01-02']);

        $this->assertSame(['Hello'], $titles);

        $filter = new class('birthday', 'Birthday') extends DateRangeFilter
        {
            public function dateOnlyOn(Builder $query, string $column): bool
            {
                return $this->isDateOnly($query, $column);
            }
        };

        $this->assertTrue($filter->dateOnlyOn(DateRangePost::query(), 'author.birthday'));
    }

    public function test_a_joined_tables_column_follows_its_own_type_not_the_casts_of_the_tables_model(): void
    {
        $this->createPostOfAuthorBornOn('2026-01-02');

        $titles = $this->postTitles(
            DateRangeFilter::make('hired_on')->column('date_range_authors.hired_on'),
            ['from' => '2026-01-02', 'to' => '2026-01-02'],
            fn (Builder $query) => $query->join('date_range_authors', 'date_range_authors.id', '=', 'posts.author_id')->select('posts.*'),
        );

        $this->assertSame(['Hello'], $titles);
    }

    protected function createPostOfAuthorBornOn(string $day): void
    {
        $author = DateRangeAuthor::create(['birthday' => $day, 'hired_on' => $day]);

        DateRangePost::create(['title' => 'Hello', 'author_id' => $author->id]);
    }

    /**
     * @return array<int, string>
     */
    protected function postTitles(DateRangeFilter $filter, array $range, ?\Closure $query = null): array
    {
        $builder = DataTableBuilder::make(key: 'date-range-posts')
            ->for(DateRangePost::class)
            ->column(TextColumn::make('title'))
            ->filter($filter);

        if ($query) {
            $builder->modifyQueryUsing($query);
        }

        return $builder->apply(DataTableState::fromArray(['filters' => [$filter->name() => $range]]))->pluck('title')->all();
    }

    public function test_an_explicit_date_only_matches_the_stored_day_whatever_the_timezone(): void
    {
        $this->insertPostsCreatedAt();

        $filter = DateRangeFilter::make('created_at')->dateOnly()->timezone('America/Sao_Paulo');

        $this->assertSame(['late'], $this->postTitles($filter, ['from' => '2026-01-02', 'to' => '2026-01-02']));
    }

    public function test_a_column_qualified_by_the_tables_own_name_reads_the_models_cast(): void
    {
        $this->insertPostsCreatedAt();

        $filter = DateRangeFilter::make('created_at')->column('posts.created_at')->timezone('America/Sao_Paulo');

        $titles = DataTableBuilder::make(key: 'date-range-dated-posts')
            ->for(DateRangeDatedPost::class)
            ->column(TextColumn::make('title'))
            ->filter($filter)
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]))
            ->pluck('title')->all();

        $this->assertSame(['late'], $titles);
    }

    /**
     * Two posts created at 01:00 UTC: on the 1st and 2nd in America/Sao_Paulo, on the 2nd and 3rd as stored.
     */
    protected function insertPostsCreatedAt(): void
    {
        DB::table('posts')->insert([
            ['title' => 'late', 'created_at' => '2026-01-02 01:00:00'],
            ['title' => 'next', 'created_at' => '2026-01-03 01:00:00'],
        ]);
    }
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
