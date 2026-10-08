<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function test_a_date_column_without_a_cast_is_matched_as_a_date_whatever_the_timezone(): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);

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
}

class DateRangeEvent extends Model
{
    protected $table = 'date_range_events';

    protected $guarded = [];

    public $timestamps = false;
}
