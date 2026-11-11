<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\RelationColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\RowValidator;
use Datalogix\DataTable\Support\RelationPath;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Author;
use Datalogix\DataTable\Tests\Fixtures\Company;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\Fixtures\Tag;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;

class DataTableRelationColumnsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PostWithRelations::createSchema();

        $acme = Company::create(['name' => 'Acme']);
        $globex = Company::create(['name' => 'Globex']);

        $ada = Author::create(['name' => 'Ada', 'company_id' => $globex->id]);
        $bob = Author::create(['name' => 'Bob', 'company_id' => $acme->id]);
        $cid = Author::create(['name' => 'Cid', 'company_id' => $acme->id]);

        $php = Tag::create(['name' => 'php']);
        $js = Tag::create(['name' => 'js']);

        PostWithRelations::create(['title' => 'By Bob', 'author_id' => $bob->id])->tags()->attach([$php->id]);
        PostWithRelations::create(['title' => 'By Ada', 'author_id' => $ada->id])->tags()->attach([$php->id, $js->id]);
        PostWithRelations::create(['title' => 'By Cid', 'author_id' => $cid->id]);
    }

    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'relations')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('author.name')->sortable()->searchable())
            ->column(TextColumn::make('author.company.name')->sortable()->searchable())
            ->column(RelationColumn::make('tags')->attribute('name'));
    }

    protected function titles(array $state): array
    {
        return $this->builder()->apply(DataTableState::fromArray($state))->pluck('title')->all();
    }

    public function test_a_relation_path_is_split_into_its_relations_and_the_column_read_at_the_end(): void
    {
        $model = new PostWithRelations;

        $path = RelationPath::resolve($model, 'author.company.name');
        $this->assertSame(['author.company', 'name', true], [$path->relation, $path->column, $path->isSingle()]);

        $path = RelationPath::resolve($model, 'tags.*.name');
        $this->assertSame(['tags', 'name', false], [$path->relation, $path->column, $path->isSingle()]);

        $this->assertFalse(RelationPath::resolve($model, 'owner.name')->isSingle());
    }

    public function test_what_is_not_a_relation_path_is_left_alone(): void
    {
        $model = new PostWithRelations;

        foreach (['title', 'posts.title', 'meta.color', 'tags', 'save.name', 'titled.x', 'summary.x'] as $path) {
            $this->assertNull(RelationPath::resolve($model, $path), $path);
        }

        $this->assertSame('tags', RelationPath::relationPrefix($model, 'tags'));
        $this->assertSame('author.company', RelationPath::relationPrefix($model, 'author.company.name'));
        $this->assertNull(RelationPath::relationPrefix($model, 'title'));
    }

    public function test_soft_delete_methods_are_never_called_to_find_a_relation(): void
    {
        $model = new class extends Model
        {
            use Notifiable, SoftDeletes;

            protected $table = 'posts';
        };
        $restoring = 0;
        $model::restoring(function () use (&$restoring): void {
            $restoring++;
        });

        $this->assertNull(RelationPath::relationPrefix($model, 'restore'));
        $this->assertNull(RelationPath::relationPrefix($model, 'restoreQuietly.name'));
        $this->assertSame(0, $restoring);
        $this->assertSame('notifications', RelationPath::relationPrefix($model, 'notifications.data'));
    }

    public function test_a_relation_registered_with_resolve_relation_using_is_followed_too(): void
    {
        PostWithRelations::resolveRelationUsing('writer', fn (Model $post) => $post->belongsTo(Author::class, 'author_id'));

        $path = RelationPath::resolve(new PostWithRelations, 'writer.name');

        $this->assertSame(['writer', 'name'], [$path->relation, $path->column]);
    }

    public function test_the_relations_the_columns_read_are_loaded_with_the_rows(): void
    {
        DB::enableQueryLog();

        $rows = $this->builder()->apply(DataTableState::fromArray([]))->get();
        $rows->each(fn ($row) => [data_get($row, 'author.company.name'), data_get($row, 'tags')]);

        // posts, authors, companies, tags: never one query per row.
        $this->assertCount(4, DB::getQueryLog());
        $this->assertTrue($rows->first()->relationLoaded('author'));
        $this->assertTrue($rows->first()->author->relationLoaded('company'));
        $this->assertTrue($rows->first()->relationLoaded('tags'));
    }

    public function test_exporting_selected_rows_loads_the_relations_too(): void
    {
        $ids = PostWithRelations::pluck('id')->all();
        $rows = $this->builder()->selectedRecordsQuery($ids, DataTableState::fromArray([]))->get();
        $loaded = $rows->map(fn ($row) => $row->relationLoaded('author') && $row->relationLoaded('tags'))->unique()->values()->all();

        $this->assertSame([true], $loaded);
    }

    public function test_a_constrained_eager_load_of_the_query_is_kept(): void
    {
        $builder = DataTableBuilder::make(key: 'relations')
            ->for(PostWithRelations::query()->with(['tags' => fn ($query) => $query->where('name', 'php')]))
            ->column(TextColumn::make('title'))
            ->column(RelationColumn::make('tags')->attribute('name'));

        $row = $builder->apply(DataTableState::fromArray([]))->where('title', 'By Ada')->first();

        $this->assertSame(['php'], $row->tags->pluck('name')->all());
    }

    public function test_a_constrained_parent_of_a_nested_path_is_kept(): void
    {
        $builder = DataTableBuilder::make(key: 'relations')
            ->for(PostWithRelations::query()->with(['author' => fn ($query) => $query->where('name', 'Nobody')]))
            ->column(TextColumn::make('author.company.name'));

        $rows = $builder->apply(DataTableState::fromArray([]))->get();

        $this->assertSame([null], $rows->map(fn ($row) => $row->author)->unique()->values()->all());
    }

    public function test_a_table_with_no_relation_columns_loads_nothing_extra(): void
    {
        $builder = DataTableBuilder::make(key: 'plain')->for(PostWithRelations::class)->column(TextColumn::make('title'));

        $this->assertSame([], $builder->apply(DataTableState::fromArray([]))->getEagerLoads());
    }

    public function test_sorting_by_a_relation_column_orders_by_the_related_value(): void
    {
        $this->assertSame(['By Ada', 'By Bob', 'By Cid'], $this->titles(['sorts' => ['author.name' => 'asc']]));
        $this->assertSame(['By Cid', 'By Bob', 'By Ada'], $this->titles(['sorts' => ['author.name' => 'desc']]));
    }

    public function test_sorting_by_a_nested_relation_column_goes_through_each_relation(): void
    {
        // Acme (Bob, Cid) before Globex (Ada); the key keeps Bob and Cid in a stable order.
        $this->assertSame(['By Bob', 'By Cid', 'By Ada'], $this->titles(['sorts' => ['author.company.name' => 'asc']]));
    }

    public function test_the_primary_key_still_breaks_ties_after_a_relation_sort(): void
    {
        $sql = $this->builder()->apply(DataTableState::fromArray(['sorts' => ['author.name' => 'asc']]))->toSql();

        $this->assertStringEndsWith('"posts"."id" asc', $sql);
    }

    public function test_sorting_by_a_relation_holding_many_records_is_refused(): void
    {
        $builder = DataTableBuilder::make(key: 'to-many')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('tags.*.name')->sortable());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't sort by [tags.*.name]: [tags] doesn't hold a single record per row.");

        $builder->apply(DataTableState::fromArray(['sorts' => ['tags.*.name' => 'asc']]));
    }

    public function test_a_column_sortable_through_a_relation_holding_many_records_is_refused_before_any_click(): void
    {
        $builder = DataTableBuilder::make(key: 'to-many-unsorted')
            ->for(PostWithRelations::class)
            ->column(RelationColumn::make('tags')->attribute('name')->sortable());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't sort by [tags.name]: [tags] doesn't hold a single record per row. Remove ->sortable() from the [tags] column.");

        $builder->apply(DataTableState::fromArray([]));
    }

    public function test_a_relation_column_can_not_be_summarized(): void
    {
        $builder = DataTableBuilder::make(key: 'to-many-summary')
            ->for(PostWithRelations::class)
            ->column(RelationColumn::make('tags')->summarize('count'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't summarize [tags]");

        $builder->summaries(DataTableState::fromArray([]));
    }

    public function test_searching_matches_a_relation_column(): void
    {
        $this->assertSame(['By Ada'], $this->titles(['search' => 'ada']));
        $this->assertSame(['By Ada'], $this->titles(['search' => 'glob']));
    }

    public function test_searching_matches_a_to_many_relation_column(): void
    {
        $builder = DataTableBuilder::make(key: 'search-tags')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('tags.*.name')->searchable());

        $this->assertSame(['By Ada'], $builder->apply(DataTableState::fromArray(['search' => 'js']))->pluck('title')->all());
    }

    public function test_a_filter_on_a_relation_column_keeps_the_rows_whose_relation_matches(): void
    {
        $builder = DataTableBuilder::make(key: 'filter-relation')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('author.name')->filterable());

        // Livewire nests the dotted model path, so this is how the value arrives from the browser.
        $titles = $builder->apply(DataTableState::fromArray(['filters' => ['author' => ['name' => 'bo']]]))->pluck('title')->all();

        $this->assertSame(['By Bob'], $titles);
    }

    public function test_a_multi_value_filter_on_a_relation_column(): void
    {
        $builder = DataTableBuilder::make(key: 'filter-relation-many')
            ->for(PostWithRelations::class)
            ->filter(SelectFilter::make('author.company.name')->options(['Acme' => 'Acme', 'Globex' => 'Globex'])->multiple());

        $titles = $builder->apply(DataTableState::fromArray(['filters' => ['author.company.name' => ['Acme']]]))->pluck('title')->all();

        $this->assertSame(['By Bob', 'By Cid'], $titles);
    }

    public function test_a_relation_column_lists_the_chosen_attribute_of_each_record(): void
    {
        $post = PostWithRelations::where('title', 'By Ada')->first();
        $column = RelationColumn::make('tags')->attribute('name');

        $this->assertSame(['php', 'js'], $column->value($post));
        $this->assertSame('php, js', $column->exportValue($post));
        $this->assertSame([], $column->value(PostWithRelations::where('title', 'By Cid')->first()));
    }

    public function test_a_relation_column_of_a_single_record_lists_it_alone(): void
    {
        $post = PostWithRelations::where('title', 'By Ada')->first();

        $this->assertSame(['Ada'], RelationColumn::make('author')->attribute('name')->value($post));
    }

    public function test_a_relation_column_of_models_without_an_attribute_says_what_to_do(): void
    {
        $post = PostWithRelations::where('title', 'By Ada')->first();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The [tags] RelationColumn lists models: pick what to show of each with ->attribute(), like ->attribute('name').");

        RelationColumn::make('tags')->value($post);
    }

    public function test_each_resolve_gets_relations_of_its_own_so_no_request_reuses_another_ones(): void
    {
        $first = RelationPath::resolve(new PostWithRelations, 'author.company.name');
        $second = RelationPath::resolve(new PostWithRelations, 'author.company.name');

        $this->assertSame([$first->relation, $first->column], [$second->relation, $second->column]);
        $this->assertNotSame($first->relations[0], $second->relations[0]);
    }

    public function test_resolved_relations_carry_no_constraint_of_a_parent_record(): void
    {
        $relation = RelationPath::resolve(new PostWithRelations, 'author.name')->relations[0];

        $this->assertSame([], $relation->getQuery()->getQuery()->wheres);
    }

    public function test_sorting_through_a_relation_keeps_the_relations_own_constraints(): void
    {
        $builder = DataTableBuilder::make(key: 'relations')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('notBob.name')->sortable());

        // Bob is left out of notBob(), so his post has no name to sort by and comes first (nulls first).
        $this->assertSame(
            ['By Bob', 'By Ada', 'By Cid'],
            $builder->apply(DataTableState::fromArray(['sorts' => ['notBob.name' => 'asc']]))->pluck('title')->all(),
        );
    }

    public function test_columns_read_through_a_relation_or_any_other_dotted_name_are_not_offered_for_import(): void
    {
        $config = $this->builder()
            ->column(TextColumn::make('meta.color'))
            ->importable()
            ->importConfiguration();

        // "meta" is no relation (a JSON column, say), but a row is saved by plain attribute names: "meta.color"
        // would fail the save, so it is left out like the relation columns are.
        $this->assertSame(['title'], array_keys($config->fields()));
    }

    public function test_a_dotted_field_declared_with_field_is_validated_as_one_flat_key(): void
    {
        $config = $this->builder()
            ->importable(fn ($config) => $config->field('author.name', fn ($field) => $field->required()))
            ->importConfiguration();

        $this->assertSame([], (new RowValidator)->validate($config, ['title' => 'By Dee', 'author.name' => 'Dee']));
        $this->assertCount(1, (new RowValidator)->validate($config, ['title' => 'By Dee', 'author.name' => null]));
    }

    public function test_it_holds_when_importable_is_declared_before_the_columns(): void
    {
        $config = DataTableBuilder::make(key: 'import-first')
            ->for(PostWithRelations::class)
            ->importable()
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('author.name'))
            ->importConfiguration();

        $this->assertSame(['title'], array_keys($config->fields()));
    }

    public function test_a_relation_column_declared_with_field_is_offered_and_handled_in_fill_using(): void
    {
        $builder = DataTableBuilder::make(key: 'import-author')
            ->for(PostWithRelations::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('author.name', 'Author'))
            ->importable(fn ($config) => $config
                ->field('author.name')
                ->fillUsing(fn (array $row) => [
                    ...Arr::except($row, 'author.name'),
                    'author_id' => Author::firstOrCreate(['name' => $row['author.name']])->id,
                ]));

        $config = $builder->importConfiguration();

        $this->assertSame(['title', 'author.name'], array_keys($config->fields()));
        $this->assertSame('Author', $config->findField('author.name')->getLabel());

        $result = (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title', 'Author'], [['Title' => 'By Dee', 'Author' => 'Dee'], ['Title' => 'More by Ada', 'Author' => 'Ada']]),
            new ColumnMapping(['Title' => 'title', 'Author' => 'author.name'], array_keys($config->fields())),
        );

        $this->assertSame(2, $result->created);
        $this->assertSame('Dee', PostWithRelations::where('title', 'By Dee')->first()->author->name);
        $this->assertSame('Ada', PostWithRelations::where('title', 'More by Ada')->first()->author->name);
        $this->assertSame(1, Author::where('name', 'Ada')->count());
    }

    public function test_a_method_declaring_another_return_type_is_never_called_to_find_out_if_it_is_a_relation(): void
    {
        PostWithRelations::$summaryCalls = 0;

        $this->assertNull(RelationPath::resolve(new PostWithRelations, 'summary.x'));
        $this->assertSame(0, PostWithRelations::$summaryCalls);
    }

    public function test_a_user_column_on_a_relation_sorts_searches_and_filters_by_the_users_name(): void
    {
        // Declared before for(), and after it: the column learns it names a relation either way.
        $before = DataTableBuilder::make(key: 'user-before')
            ->column(UserColumn::make('author')->sortable()->searchable()->filterable())
            ->for(PostWithRelations::class);
        $after = DataTableBuilder::make(key: 'user-after')
            ->for(PostWithRelations::class)
            ->column(UserColumn::make('author')->sortable()->searchable()->filterable());

        foreach ([$before, $after] as $builder) {
            $column = $builder->columns()[0];

            $this->assertSame(['author.name', 'author.name', 'author.name'], [$column->sortColumn(), $column->searchColumn(), $column->filter()->getColumn()]);
            $this->assertSame(['By Cid', 'By Bob', 'By Ada'], $builder->apply(DataTableState::fromArray(['sorts' => ['author.name' => 'desc']]))->pluck('title')->all());
            $this->assertSame(['By Bob'], $builder->apply(DataTableState::fromArray(['search' => 'bo']))->pluck('title')->all());
            $this->assertSame(['By Ada'], $builder->apply(DataTableState::fromArray(['filters' => ['author' => 'ad']]))->pluck('title')->all());
        }
    }

    public function test_a_user_column_on_an_attribute_of_a_table_of_users_queries_that_attribute(): void
    {
        $builder = DataTableBuilder::make(key: 'users')
            ->for(Author::class)
            ->column(UserColumn::make('name')->sortable()->searchable());

        $column = $builder->columns()[0];
        $author = Author::where('name', 'Ada')->first();

        $this->assertSame(['name', 'name'], [$column->sortColumn(), $column->searchColumn()]);
        $this->assertSame(['Ada'], $builder->apply(DataTableState::fromArray(['search' => 'ad']))->pluck('name')->all());
        $this->assertSame($author, $column->user('Ada', $author));
    }

    public function test_a_user_column_on_a_relation_without_a_user_shows_nobody(): void
    {
        $post = PostWithRelations::create(['title' => 'Anonymous']);
        $column = UserColumn::make('author');

        $ada = PostWithRelations::where('title', 'By Ada')->first();

        $this->assertSame('Ada', $column->user($ada->author, $ada)->name);
        $this->assertNull($column->user($post->author, $post));
    }
}
