<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class DateColumnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The default format follows the locale; these pin the Brazilian one.
        app()->setLocale('pt_BR');
    }

    public function test_null_renders_as_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => null]));
    }

    public function test_empty_string_renders_as_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => '']));
    }

    public function test_a_date_only_string_renders_using_the_date_only_format(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('02/01/2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_a_datetime_string_with_a_time_component_renders_using_the_datetime_format(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('02/01/2024 03:04:05', $column->build(['created_at' => '2024-01-02 03:04:05']));
    }

    public function test_a_carbon_instance_at_midnight_is_still_a_date_time(): void
    {
        $column = DateColumn::make('created_at');
        $value = Carbon::create(2024, 1, 2, 0, 0, 0);

        $this->assertSame('02/01/2024 00:00:00', $column->build(['created_at' => $value]));
        $this->assertSame('02/01/2024', DateColumn::make('created_at')->date()->build(['created_at' => $value]));
    }

    public function test_a_date_time_at_midnight_utc_is_moved_to_the_display_timezone(): void
    {
        $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

        $this->assertSame('31/12/2025 21:00:00', $column->build(['created_at' => Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC')]));
    }

    public function test_a_plain_date_string_is_a_date(): void
    {
        $this->assertSame('02/01/2024', DateColumn::make('day')->timezone('America/Sao_Paulo')->build(['day' => '2024-01-02']));
    }

    public function test_a_plain_date_string_padded_with_spaces_is_still_a_date(): void
    {
        $this->assertSame('02/01/2024', DateColumn::make('day')->timezone('America/Sao_Paulo')->build(['day' => ' 2024-01-02 ']));
    }

    public function test_date_time_forces_the_time_on_a_plain_date_string(): void
    {
        $this->assertSame('02/01/2024 00:00:00', DateColumn::make('day')->dateTime()->build(['day' => '2024-01-02']));
    }

    public function test_the_models_cast_says_whether_the_value_is_a_date_or_a_date_time(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['born_on' => 'date', 'seen_at' => 'datetime:Y-m-d'];
        };

        $model->setRawAttributes(['born_on' => '2024-01-02 00:00:00', 'seen_at' => '2024-01-02 00:00:00']);

        $this->assertSame('02/01/2024', DateColumn::make('born_on')->timezone('America/Sao_Paulo')->build($model));
        $this->assertSame('01/01/2024 21:00:00', DateColumn::make('seen_at')->timezone('America/Sao_Paulo')->build($model));
        $this->assertSame('2024-01-02', DateColumn::make('born_on')->exportValue($model));
    }

    public function test_a_carbon_instance_not_at_start_of_day_uses_the_datetime_format(): void
    {
        $column = DateColumn::make('created_at');
        $value = Carbon::create(2024, 1, 2, 3, 4, 5);

        $this->assertSame('02/01/2024 03:04:05', $column->build(['created_at' => $value]));
    }

    public function test_mysqls_zero_date_shows_as_nothing(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => '0000-00-00 00:00:00']));
        $this->assertSame('', $column->build(['created_at' => '0000-00-00']));
    }

    public function test_a_zero_date_padded_with_spaces_shows_as_nothing(): void
    {
        $this->assertSame('', DateColumn::make('created_at')->build(['created_at' => ' 0000-00-00']));
    }

    public function test_mysqls_zero_date_is_not_exported(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertNull($column->exportValue(['created_at' => '0000-00-00 00:00:00']));
        $this->assertNull($column->exportValue(['created_at' => '0000-00-00']));
    }

    public function test_mysqls_zero_date_is_not_copied(): void
    {
        $this->assertSame('', DateColumn::make('created_at')->copyable()->build(['created_at' => '0000-00-00 00:00:00']));
    }

    public function test_an_exporter_still_gets_mysqls_zero_date(): void
    {
        $this->assertSame('zero', DateColumn::make('created_at')->exportUsing(fn () => 'zero')->exportValue(['created_at' => '0000-00-00']));
    }

    public function test_a_unix_timestamp_is_a_date_time_as_a_number_or_as_digits(): void
    {
        $column = DateColumn::make('created_at')->format('Y-m-d H:i');

        $this->assertSame('2023-11-14 22:13', $column->build(['created_at' => 1700000000]));
        $this->assertSame('2023-11-14 22:13', $column->build(['created_at' => '1700000000']));
    }

    public function test_a_unix_timestamp_is_read_in_the_app_timezone(): void
    {
        config(['app.timezone' => 'America/Sao_Paulo']);

        $this->assertSame('2023-11-14 19:13', DateColumn::make('created_at')->format('Y-m-d H:i')->build(['created_at' => 1700000000]));
    }

    public function test_an_unparseable_scalar_value_falls_back_to_the_escaped_raw_value(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('not-a-date', $column->build(['created_at' => 'not-a-date']));
    }

    public function test_an_unparseable_scalar_value_is_html_escaped_when_falling_back(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('&lt;script&gt;', $column->build(['created_at' => '<script>']));
    }

    public function test_an_unparseable_non_scalar_value_falls_back_to_an_empty_string(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertSame('', $column->build(['created_at' => ['not', 'a', 'date']]));
    }

    public function test_format_overrides_the_default_format_for_the_date_only_branch(): void
    {
        $column = DateColumn::make('created_at')->format('Y');

        $this->assertSame('2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_format_overrides_the_default_format_for_the_datetime_branch(): void
    {
        $column = DateColumn::make('created_at')->format('Y-m-d');

        $this->assertSame('2024-01-02', $column->build(['created_at' => '2024-01-02 03:04:05']));
    }

    public function test_format_names_months_and_days_in_the_app_language(): void
    {
        $column = DateColumn::make('created_at')->format('d M Y');

        app()->setLocale('pt_BR');
        $this->assertSame('02 fev 2024', $column->build(['created_at' => '2024-02-02']));

        app()->setLocale('en');
        $this->assertSame('02 Feb 2024', $column->build(['created_at' => '2024-02-02']));
    }

    public function test_the_default_format_follows_the_app_locale(): void
    {
        $column = DateColumn::make('created_at');

        app()->setLocale('en');
        $this->assertSame('01/02/2024', $column->build(['created_at' => '2024-01-02']));
        $this->assertSame('01/02/2024 3:04:05 AM', $column->build(['created_at' => '2024-01-02 03:04:05']));

        app()->setLocale('de');
        $this->assertSame('02.01.2024', $column->build(['created_at' => '2024-01-02']));
    }

    public function test_the_default_formats_can_be_set_in_the_config(): void
    {
        config(['datatable.date' => ['format' => 'd M Y', 'datetime_format' => 'd M Y, H:i', 'timezone' => null]]);

        $column = DateColumn::make('created_at');

        $this->assertSame('02 jan 2024', $column->build(['created_at' => '2024-01-02']));
        $this->assertSame('02 jan 2024, 03:04', $column->build(['created_at' => '2024-01-02 03:04:05']));
        $this->assertSame('2024', DateColumn::make('created_at')->format('Y')->build(['created_at' => '2024-01-02']));
    }

    public function test_a_date_time_is_shown_in_the_column_timezone(): void
    {
        $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

        $this->assertSame('01/01/2024 22:30:00', $column->build(['created_at' => Carbon::parse('2024-01-02 01:30:00', 'UTC')]));
        $this->assertSame('America/Sao_Paulo', $column->getTimezone());
    }

    public function test_the_timezone_can_be_set_for_every_date_column_in_the_config(): void
    {
        config(['datatable.date.timezone' => 'America/Sao_Paulo']);

        $this->assertSame('01/01/2024 22:30:00', DateColumn::make('created_at')->build(['created_at' => '2024-01-02 01:30:00']));
        $this->assertSame('UTC', DateColumn::make('created_at')->timezone('UTC')->getTimezone());
    }

    public function test_a_date_without_a_time_is_never_moved_to_another_day(): void
    {
        $column = DateColumn::make('birthday')->timezone('America/Sao_Paulo');

        $this->assertSame('02/01/2024', $column->build(['birthday' => '2024-01-02']));
        $this->assertSame('2024-01-02', $column->exportValue(['birthday' => '2024-01-02']));
    }

    public function test_a_date_time_exports_in_the_column_timezone(): void
    {
        $column = DateColumn::make('created_at')->timezone('America/Sao_Paulo');

        $this->assertSame('2024-01-01 22:30:00', $column->exportValue(['created_at' => '2024-01-02 01:30:00']));
    }

    public function test_a_date_object_of_a_date_column_exports_as_its_day(): void
    {
        $this->assertSame('2024-01-02', DateColumn::make('created_at')->date()->exportValue(['created_at' => new \DateTimeImmutable('2024-01-02')]));
    }

    public function test_a_plain_date_string_exports_as_its_day(): void
    {
        $this->assertSame('2024-01-02', DateColumn::make('created_at')->exportValue(['created_at' => '2024-01-02']));
    }

    public function test_the_export_value_leaves_what_is_not_a_date_to_the_column_defaults(): void
    {
        $column = DateColumn::make('created_at');

        $this->assertNull($column->exportValue(['created_at' => null]));
        $this->assertSame('not-a-date', $column->exportValue(['created_at' => 'not-a-date']));
        $this->assertSame('custom', DateColumn::make('created_at')->exportUsing(fn () => 'custom')->exportValue(['created_at' => '2024-01-02']));
    }

    public function test_a_dotted_name_reads_the_cast_of_the_related_model(): void
    {
        $author = new class extends Model
        {
            protected $casts = ['born_on' => 'date'];
        };
        $author->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

        $post = new class extends Model {};
        $post->setRelation('author', $author);

        $this->assertSame('02/01/2024', DateColumn::make('author.born_on')->timezone('America/Sao_Paulo')->build($post));
    }

    public function test_a_name_through_two_relations_reads_the_cast_of_the_last_model(): void
    {
        $author = new class extends Model
        {
            protected $casts = ['born_on' => 'date'];
        };
        $author->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

        $post = new class extends Model {};
        $post->setRelation('author', $author);

        $comment = new class extends Model {};
        $comment->setRelation('post', $post);

        $this->assertSame('02/01/2024', DateColumn::make('post.author.born_on')->timezone('America/Sao_Paulo')->build($comment));
    }

    public function test_an_immutable_date_cast_is_a_date(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['born_on' => 'immutable_date'];
        };
        $model->setRawAttributes(['born_on' => '2024-01-02 00:00:00']);

        $this->assertSame('02/01/2024', DateColumn::make('born_on')->timezone('America/Sao_Paulo')->build($model));
    }

    public function test_a_summary_given_as_a_plain_date_of_a_date_time_cast_is_a_date_time(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['seen_at' => 'datetime'];
        };

        $this->assertSame('31/12/2025 21:00:00', DateColumn::make('seen_at')->timezone('America/Sao_Paulo')->formatSummary('max', '2026-01-01', $model));
    }

    public function test_text_given_by_format_using_is_shown_as_it_is(): void
    {
        $value = Carbon::create(2026, 1, 2, 10, 0, 0);

        $column = DateColumn::make('created_at')->formatUsing(fn (Carbon $date) => $date->format('d/m/Y'));
        $this->assertSame('02/01/2026', $column->build(['created_at' => $value]));

        $column = DateColumn::make('created_at')->formatUsing(fn () => '2 days ago');
        $this->assertSame('2 days ago', $column->build(['created_at' => $value]));
    }

    public function test_text_given_by_format_using_is_escaped(): void
    {
        $column = DateColumn::make('created_at')->formatUsing(fn () => '<b>soon</b>');

        $this->assertSame('&lt;b&gt;soon&lt;/b&gt;', $column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]));
    }

    public function test_a_stringable_given_by_format_using_is_shown_as_its_text(): void
    {
        $column = DateColumn::make('created_at')->formatUsing(fn () => str('in 2 days'));

        $this->assertSame('in 2 days', $column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]));
    }

    public function test_a_list_given_by_format_using_shows_as_nothing(): void
    {
        $column = DateColumn::make('created_at')->formatUsing(fn () => ['x']);

        $this->assertSame('', $column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]));
    }

    public function test_a_date_given_by_format_using_is_still_formatted_by_the_column(): void
    {
        $column = DateColumn::make('created_at')->format('d/m/Y')->formatUsing(fn (Carbon $date) => $date->addDay());

        $this->assertSame('03/01/2026', $column->build(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]));
    }

    public function test_format_using_leaves_the_export_and_summaries_alone(): void
    {
        $column = DateColumn::make('created_at')->formatUsing(fn () => '2 days ago');

        $this->assertSame('2026-01-02 10:00:00', $column->exportValue(['created_at' => Carbon::create(2026, 1, 2, 10, 0, 0)]));
        $this->assertSame('02/01/2026', $column->formatSummary('max', '2026-01-02'));
    }

    public function test_date_and_timezone_set_after_filterable_reach_its_filter(): void
    {
        $filtered = fn (DateColumn $column) => DataTableBuilder::make(key: 'dates')
            ->for(Post::class)
            ->column($column)
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]));

        // A date is matched as it is stored, whatever the timezone.
        $date = $filtered(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->filterable()->date());

        $this->assertStringContainsString('strftime(\'%Y-%m-%d\', "created_at") >= cast(? as text)', $date->toSql());
        $this->assertSame(['2026-01-02', '2026-01-02'], $date->getBindings());

        // A date-time by the day it falls on in the column's timezone.
        $dateTime = $filtered(DateColumn::make('created_at')->date()->filterable()->dateTime()->timezone('America/Sao_Paulo'));

        $this->assertStringContainsString('"created_at" >= ? and "created_at" < ?', $dateTime->toSql());
        $this->assertSame(['2026-01-02 03:00:00', '2026-01-03 03:00:00'], $dateTime->getBindings());
    }

    public function test_a_timezone_set_before_filterable_reaches_its_filter(): void
    {
        $query = DataTableBuilder::make(key: 'dates')
            ->for(Post::class)
            ->column(DateColumn::make('created_at')->timezone('America/Sao_Paulo')->filterable())
            ->apply(DataTableState::fromArray(['filters' => ['created_at' => ['from' => '2026-01-02', 'to' => '2026-01-02']]]));

        $this->assertSame(['2026-01-02 03:00:00', '2026-01-03 03:00:00'], $query->getBindings());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function importedDateTimes(): array
    {
        return [
            'with a space and seconds' => ['2026-01-01 09:00:00'],
            'with a T' => ['2026-01-01T09:00:00'],
            'without seconds' => ['2026-01-01 09:00'],
            'padded with spaces' => [' 2026-01-01 09:00:00 '],
        ];
    }

    #[DataProvider('importedDateTimes')]
    public function test_an_imported_date_time_goes_from_the_display_timezone_back_to_the_apps(string $value): void
    {
        config(['app.timezone' => 'UTC']);

        $this->assertSame('2026-01-01 12:00:00', DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue($value));
    }

    public function test_an_imported_date_time_goes_back_to_an_app_timezone_other_than_utc(): void
    {
        config(['app.timezone' => 'Europe/Lisbon']);

        $this->assertSame('2026-07-01 13:00:00', DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue('2026-07-01 09:00:00'));
    }

    public function test_an_imported_value_that_is_not_text_is_left_as_it_is(): void
    {
        $value = Carbon::create(2026, 1, 1, 9);

        $this->assertSame($value, DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue($value));
    }

    public function test_an_impossible_date_time_is_imported_as_it_is(): void
    {
        $this->assertSame('2026-13-01 10:00', DateColumn::make('created_at')->timezone('America/Sao_Paulo')->importValue('2026-13-01 10:00'));
    }

    public function test_local_date_of_a_zero_date_is_null(): void
    {
        // Both callers check for a zero date first: this is the guard of localDate() itself.
        $this->assertNull(ZeroDateProbeColumn::make('created_at')->probeLocalDate('0000-00-00 00:00:00'));
    }
}

class ZeroDateProbeColumn extends DateColumn
{
    public function probeLocalDate(mixed $value): ?array
    {
        return $this->localDate($value);
    }
}
