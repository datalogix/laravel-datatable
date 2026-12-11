<?php

namespace Datalogix\DataTable\Tests\Feature;

use Closure;
use Datalogix\DataTable\Columns\Column;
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
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\Fixtures\Tag;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

uses(TestCase::class);

beforeEach(function () {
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
});

function relationColumnsBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'relations')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('author.name')->sortable()->searchable())
        ->column(TextColumn::make('author.company.name')->sortable()->searchable())
        ->column(RelationColumn::make('tags')->attribute('name'));
}

function titles(array $state): array
{
    return relationColumnsBuilder()->apply(DataTableState::fromArray($state))->pluck('title')->all();
}

test('a relation path is split into its relations and the column read at the end', function () {
    $model = new PostWithRelations;

    $path = RelationPath::resolve($model, 'author.company.name');
    expect([$path->relation, $path->column, $path->isSingle()])->toBe(['author.company', 'name', true]);

    $path = RelationPath::resolve($model, 'tags.*.name');
    expect([$path->relation, $path->column, $path->isSingle()])->toBe(['tags', 'name', false]);

    expect(RelationPath::resolve($model, 'owner.name')->isSingle())->toBeFalse();
});

test('what is not a relation path is left alone', function () {
    $model = new PostWithRelations;

    foreach (['title', 'posts.title', 'meta.color', 'tags', 'save.name', 'titled.x', 'summary.x'] as $path) {
        expect(RelationPath::resolve($model, $path))->toBeNull($path);
    }

    expect(RelationPath::relationPrefix($model, 'tags'))->toBe('tags');
    expect(RelationPath::relationPrefix($model, 'author.company.name'))->toBe('author.company');
    expect(RelationPath::relationPrefix($model, 'title'))->toBeNull();
});

test('soft delete methods are never called to find a relation', function () {
    $model = new class extends Model
    {
        use Notifiable, SoftDeletes;

        protected $table = 'posts';
    };
    $restoring = 0;
    $model::restoring(function () use (&$restoring): void {
        $restoring++;
    });

    expect(RelationPath::relationPrefix($model, 'restore'))->toBeNull();
    expect(RelationPath::relationPrefix($model, 'restoreQuietly.name'))->toBeNull();
    expect($restoring)->toBe(0);
    expect(RelationPath::relationPrefix($model, 'notifications.data'))->toBe('notifications');
});

test('a relation registered with resolve relation using is followed too', function () {
    PostWithRelations::resolveRelationUsing('writer', fn (Model $post) => $post->belongsTo(Author::class, 'author_id'));

    try {
        $path = RelationPath::resolve(new PostWithRelations, 'writer.name');

        expect([$path->relation, $path->column])->toBe(['writer', 'name']);
    } finally {
        // resolveRelationUsing() keeps the resolver in a static of Model, which outlives the test's application.
        $resolvers = new \ReflectionProperty(Model::class, 'relationResolvers');
        $resolvers->setValue(null, Arr::except($resolvers->getValue(), PostWithRelations::class));
    }
});

test('methods that can not be relations are never followed', function () {
    AuthorWithPosts::$calls = 0;
    $author = new AuthorWithPosts;

    foreach (['withPrefix.x', 'recentTitles.x', 'eitherTotal.x', 'untypedTotal.x'] as $path) {
        expect(RelationPath::relationPrefix($author, $path))->toBeNull($path);
    }

    // untypedTotal() has no return type: calling it is the only way to know, and its result is no relation.
    expect(AuthorWithPosts::$calls)->toBe(1);
});

test('the same path is worked out for each model of its own', function () {
    expect(RelationPath::relationPrefix(new PostWithRelations, 'tags'))->toBe('tags');
    expect(RelationPath::relationPrefix(new Post, 'tags'))->toBeNull();
});

test('a has one a morph one and a has one through hold a single record', function () {
    $author = new AuthorWithPosts;

    foreach (['latestPost.title', 'pinnedPost.title', 'company.firstPost.title'] as $path) {
        expect(RelationPath::resolve($author, $path)->isSingle())->toBeTrue($path);
    }

    expect(RelationPath::resolve(new CompanyWithPosts, 'firstPost.title')->isSingle())->toBeTrue();
});

test('the relations the columns read are loaded with the rows', function () {
    DB::enableQueryLog();

    $rows = relationColumnsBuilder()->apply(DataTableState::fromArray([]))->get();
    $rows->each(fn ($row) => [data_get($row, 'author.company.name'), data_get($row, 'tags')]);

    // posts, authors, companies, tags: never one query per row.
    expect(DB::getQueryLog())->toHaveCount(4);
    expect($rows->first()->relationLoaded('author'))->toBeTrue();
    expect($rows->first()->author->relationLoaded('company'))->toBeTrue();
    expect($rows->first()->relationLoaded('tags'))->toBeTrue();
});

test('exporting selected rows loads the relations too', function () {
    $ids = PostWithRelations::pluck('id')->all();
    $rows = relationColumnsBuilder()->selectedRecordsQuery($ids, DataTableState::fromArray([]))->get();
    $loaded = $rows->map(fn ($row) => $row->relationLoaded('author') && $row->relationLoaded('tags'))->unique()->values()->all();

    expect($loaded)->toBe([true]);
});

test('the records an action runs on come with the relations the columns read', function () {
    $post = PostWithRelations::where('title', 'By Ada')->sole();

    expect(relationColumnsBuilder()->resolveRecord($post->id)->relationLoaded('author'))->toBeTrue();
    expect(relationColumnsBuilder()->resolveSelectedRecords([$post->id])->sole()->relationLoaded('author'))->toBeTrue();
});

test('a constrained eager load of the query is kept', function () {
    $builder = DataTableBuilder::make(key: 'relations')
        ->for(PostWithRelations::query()->with(['tags' => fn ($query) => $query->where('name', 'php')]))
        ->column(TextColumn::make('title'))
        ->column(RelationColumn::make('tags')->attribute('name'));

    $row = $builder->apply(DataTableState::fromArray([]))->where('title', 'By Ada')->first();

    expect($row->tags->pluck('name')->all())->toBe(['php']);
});

test('a constrained parent of a nested path is kept', function () {
    $builder = DataTableBuilder::make(key: 'relations')
        ->for(PostWithRelations::query()->with(['author' => fn ($query) => $query->where('name', 'Nobody')]))
        ->column(TextColumn::make('author.company.name'));

    $rows = $builder->apply(DataTableState::fromArray([]))->get();

    expect($rows->map(fn ($row) => $row->author)->unique()->values()->all())->toBe([null]);
});

test('a table with no relation columns loads nothing extra', function () {
    $builder = DataTableBuilder::make(key: 'plain')->for(PostWithRelations::class)->column(TextColumn::make('title'));

    expect($builder->apply(DataTableState::fromArray([]))->getEagerLoads())->toBe([]);
});

test('sorting by a relation column orders by the related value', function () {
    expect(titles(['sorts' => ['author.name' => 'asc']]))->toBe(['By Ada', 'By Bob', 'By Cid']);
    expect(titles(['sorts' => ['author.name' => 'desc']]))->toBe(['By Cid', 'By Bob', 'By Ada']);
});

test('sorting by a nested relation column goes through each relation', function () {
    // Acme (Bob, Cid) before Globex (Ada); the key keeps Bob and Cid in a stable order.
    expect(titles(['sorts' => ['author.company.name' => 'asc']]))->toBe(['By Bob', 'By Cid', 'By Ada']);
});

test('the primary key still breaks ties after a relation sort', function () {
    $sql = relationColumnsBuilder()->apply(DataTableState::fromArray(['sorts' => ['author.name' => 'asc']]))->toSql();

    expect($sql)->toEndWith('"posts"."id" asc');
});

test('a relation sort reads one related value per row', function () {
    $sql = relationColumnsBuilder()->apply(DataTableState::fromArray(['sorts' => ['author.name' => 'asc']]))->toSql();

    $this->assertStringContainsString('limit 1) asc', $sql);
});

test('sorting through a relation to the same table compares each level with its own parent', function () {
    Schema::table('authors', fn ($table) => $table->foreignId('mentor_id')->nullable());

    $alpha = AuthorWithPosts::create(['name' => 'Alpha']);
    $omega = AuthorWithPosts::create(['name' => 'Omega']);
    $ann = AuthorWithPosts::create(['name' => 'Ann', 'mentor_id' => $omega->id]);
    $ben = AuthorWithPosts::create(['name' => 'Ben', 'mentor_id' => $alpha->id]);
    PostWithMentor::create(['title' => 'By Ann', 'author_id' => $ann->id]);
    PostWithMentor::create(['title' => 'By Ben', 'author_id' => $ben->id]);

    // authors.mentor_id = authors.id: the mentor's level has to read the author's row, not its own.
    $builder = DataTableBuilder::make(key: 'mentors')
        ->for(PostWithMentor::query()->whereIn('title', ['By Ann', 'By Ben']))
        ->column(TextColumn::make('author.mentor.name')->sortable());

    expect($builder->apply(DataTableState::fromArray(['sorts' => ['author.mentor.name' => 'asc']]))->pluck('title')->all())->toBe(['By Ben', 'By Ann']);
});

test('sorting through a relation holding many records is refused', function (Closure $column, array $state, string $message) {
    $builder = DataTableBuilder::make(key: 'to-many')
        ->for(PostWithRelations::class)
        ->column($column());

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage($message);

    $builder->apply(DataTableState::fromArray($state));
})->with('columnsSortableThroughARelationHoldingManyRecords');

dataset('columnsSortableThroughARelationHoldingManyRecords', fn () => [
    'sorted by' => [
        fn () => TextColumn::make('tags.*.name')->sortable(),
        ['sorts' => ['tags.*.name' => 'asc']],
        "The data table can't sort by [tags.*.name]: [tags] doesn't hold a single record per row.",
    ],
    // Refused before any click: no sort is asked for.
    'only declared sortable' => [
        fn () => RelationColumn::make('tags')->attribute('name')->sortable(),
        [],
        "The data table can't sort by [tags.name]: [tags] doesn't hold a single record per row. Remove ->sortable() from the [tags] column.",
    ],
]);

test('a relation column can not be summarized', function () {
    $builder = DataTableBuilder::make(key: 'to-many-summary')
        ->for(PostWithRelations::class)
        ->column(RelationColumn::make('tags')->summarize('count'));

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The data table can't summarize [tags]");

    $builder->getSummaryValues(DataTableState::fromArray([]));
});

test('searching matches a relation column', function () {
    expect(titles(['search' => 'ada']))->toBe(['By Ada']);
    expect(titles(['search' => 'glob']))->toBe(['By Ada']);
});

test('searching matches a to many relation column', function () {
    $builder = DataTableBuilder::make(key: 'search-tags')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('tags.*.name')->searchable());

    expect($builder->apply(DataTableState::fromArray(['search' => 'js']))->pluck('title')->all())->toBe(['By Ada']);
});

test('a filter on a relation column keeps the rows whose relation matches', function () {
    $builder = DataTableBuilder::make(key: 'filter-relation')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('author.name')->filterable());

    // Livewire nests the dotted model path, so this is how the value arrives from the browser.
    $titles = $builder->apply(DataTableState::fromArray(['filters' => ['author' => ['name' => 'bo']]]))->pluck('title')->all();

    expect($titles)->toBe(['By Bob']);
});

test('a multi value filter on a relation column', function () {
    $builder = DataTableBuilder::make(key: 'filter-relation-many')
        ->for(PostWithRelations::class)
        ->filter(SelectFilter::make('author.company.name')->options(['Acme' => 'Acme', 'Globex' => 'Globex'])->multiple());

    $titles = $builder->apply(DataTableState::fromArray(['filters' => ['author.company.name' => ['Acme']]]))->pluck('title')->all();

    expect($titles)->toBe(['By Bob', 'By Cid']);
});

test('a relation column lists the chosen attribute of each record', function () {
    $post = PostWithRelations::where('title', 'By Ada')->first();
    $column = RelationColumn::make('tags')->attribute('name');

    expect($column->value($post))->toBe(['php', 'js']);
    expect($column->exportValue($post))->toBe('php, js');
    expect($column->value(PostWithRelations::where('title', 'By Cid')->first()))->toBe([]);
});

test('a relation column of a single record lists it alone', function () {
    $post = PostWithRelations::where('title', 'By Ada')->first();

    expect(RelationColumn::make('author')->attribute('name')->value($post))->toBe(['Ada']);
});

test('a relation column of models without an attribute says what to do', function () {
    $post = PostWithRelations::where('title', 'By Ada')->first();

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The [tags] RelationColumn lists models: pick what to show of each with ->attribute(), like ->attribute('name').");

    RelationColumn::make('tags')->value($post);
});

test('each resolve gets relations of its own so no request reuses another ones', function () {
    $first = RelationPath::resolve(new PostWithRelations, 'author.company.name');
    $second = RelationPath::resolve(new PostWithRelations, 'author.company.name');

    expect([$second->relation, $second->column])->toBe([$first->relation, $first->column]);
    $this->assertNotSame($first->relations[0], $second->relations[0]);
});

test('resolved relations carry no constraint of a parent record', function () {
    $relation = RelationPath::resolve(new PostWithRelations, 'author.name')->relations[0];

    expect($relation->getQuery()->getQuery()->wheres)->toBe([]);
});

test('sorting through a relation keeps the relations own constraints', function () {
    $builder = DataTableBuilder::make(key: 'relations')
        ->for(PostWithRelations::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('notBob.name')->sortable());

    // Bob is left out of notBob(), so his post has no name to sort by and comes first (nulls first).
    expect($builder->apply(DataTableState::fromArray(['sorts' => ['notBob.name' => 'asc']]))->pluck('title')->all())->toBe(['By Bob', 'By Ada', 'By Cid']);
});

test('columns read through a relation or any other dotted name are not offered for import', function () {
    $config = relationColumnsBuilder()
        ->column(TextColumn::make('meta.color'))
        ->importable()
        ->getImportConfiguration();

    // "meta" is no relation (a JSON column, say), but a row is saved by plain attribute names: "meta.color"
    // would fail the save, so it is left out like the relation columns are.
    expect(array_keys($config->getFields()))->toBe(['title']);
});

test('a dotted field declared with field is validated as one flat key', function () {
    $config = relationColumnsBuilder()
        ->importable(fn ($config) => $config->field('author.name', fn ($field) => $field->required()))
        ->getImportConfiguration();

    expect((new RowValidator)->validate($config, ['title' => 'By Dee', 'author.name' => 'Dee']))->toBe([]);
    expect((new RowValidator)->validate($config, ['title' => 'By Dee', 'author.name' => null]))->toHaveCount(1);
});

test('it holds when importable is declared before the columns', function () {
    $config = DataTableBuilder::make(key: 'import-first')
        ->for(PostWithRelations::class)
        ->importable()
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('author.name'))
        ->getImportConfiguration();

    expect(array_keys($config->getFields()))->toBe(['title']);
});

test('a relation column declared with field is offered and handled in fill using', function () {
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

    $config = $builder->getImportConfiguration();

    expect(array_keys($config->getFields()))->toBe(['title', 'author.name']);
    expect($config->findField('author.name')->getLabel())->toBe('Author');

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Author'], [['Title' => 'By Dee', 'Author' => 'Dee'], ['Title' => 'More by Ada', 'Author' => 'Ada']]),
        new ColumnMapping(['Title' => 'title', 'Author' => 'author.name'], array_keys($config->getFields())),
    );

    expect($result->created)->toBe(2);
    expect(PostWithRelations::where('title', 'By Dee')->first()->author->name)->toBe('Dee');
    expect(PostWithRelations::where('title', 'More by Ada')->first()->author->name)->toBe('Ada');
    expect(Author::where('name', 'Ada')->count())->toBe(1);
});

test('a method declaring another return type is never called to find out if it is a relation', function () {
    PostWithRelations::$summaryCalls = 0;

    expect(RelationPath::resolve(new PostWithRelations, 'summary.x'))->toBeNull();
    expect(PostWithRelations::$summaryCalls)->toBe(0);
});

test('a user column on a relation sorts searches and filters by the users name', function () {
    // Declared before for(), and after it: the column learns it names a relation either way.
    $before = DataTableBuilder::make(key: 'user-before')
        ->column(UserColumn::make('author')->sortable()->searchable()->filterable())
        ->for(PostWithRelations::class);
    $after = DataTableBuilder::make(key: 'user-after')
        ->for(PostWithRelations::class)
        ->column(UserColumn::make('author')->sortable()->searchable()->filterable());

    foreach ([$before, $after] as $builder) {
        $column = $builder->getColumns()[0];

        expect([$column->getSortColumn(), $column->getSearchColumn(), $column->getFilter()->getColumn()])->toBe(['author.name', 'author.name', 'author.name']);
        expect($builder->apply(DataTableState::fromArray(['sorts' => ['author.name' => 'desc']]))->pluck('title')->all())->toBe(['By Cid', 'By Bob', 'By Ada']);
        expect($builder->apply(DataTableState::fromArray(['search' => 'bo']))->pluck('title')->all())->toBe(['By Bob']);
        expect($builder->apply(DataTableState::fromArray(['filters' => ['author' => 'ad']]))->pluck('title')->all())->toBe(['By Ada']);
    }
});

test('a user column on an attribute of a table of users queries that attribute', function () {
    $builder = DataTableBuilder::make(key: 'users')
        ->for(Author::class)
        ->column(UserColumn::make('name')->sortable()->searchable());

    $column = $builder->getColumns()[0];
    $author = Author::where('name', 'Ada')->first();

    expect([$column->getSortColumn(), $column->getSearchColumn()])->toBe(['name', 'name']);
    expect($builder->apply(DataTableState::fromArray(['search' => 'ad']))->pluck('name')->all())->toBe(['Ada']);
    expect($column->getUser('Ada', $author))->toBe($author);
});

test('a user column on a relation without a user shows nobody', function () {
    $post = PostWithRelations::create(['title' => 'Anonymous']);
    $column = UserColumn::make('author');

    $ada = PostWithRelations::where('title', 'By Ada')->first();

    expect($column->getUser($ada->author, $ada)->name)->toBe('Ada');
    expect($column->getUser($post->author, $post))->toBeNull();
});

class AuthorWithPosts extends Author
{
    protected $table = 'authors';

    public static int $calls = 0;

    public function latestPost(): HasOne
    {
        return $this->hasOne(PostWithRelations::class, 'author_id')->latestOfMany();
    }

    public function pinnedPost(): MorphOne
    {
        return $this->morphOne(PostWithRelations::class, 'owner');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanyWithPosts::class, 'company_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(AuthorWithPosts::class, 'mentor_id');
    }

    public function withPrefix($prefix)
    {
        self::$calls++;

        return $prefix;
    }

    public function recentTitles(): Collection
    {
        self::$calls++;

        return collect();
    }

    public function eitherTotal(): int|string
    {
        self::$calls++;

        return 0;
    }

    public function untypedTotal()
    {
        self::$calls++;

        return 5;
    }
}

class CompanyWithPosts extends Model
{
    protected $table = 'companies';

    public function firstPost(): HasOneThrough
    {
        return $this->hasOneThrough(PostWithRelations::class, Author::class, 'company_id', 'author_id');
    }
}

class PostWithMentor extends PostWithRelations
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(AuthorWithPosts::class, 'author_id');
    }
}
