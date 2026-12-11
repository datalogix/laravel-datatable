<?php

namespace Datalogix\DataTable\Tests\Unit\Actions;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Author;
use Datalogix\DataTable\Tests\Fixtures\Company;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;

uses(TestCase::class);

/**
 * Route name lookups are only refreshed when the router actually
 * dispatches a request (or on `route:cache`) - registering a route
 * with ->getName() in a test never triggers that on its own, so we
 * refresh it manually to make Route::has()/route() see it immediately.
 */
function registerNamedRoute(string $uri, string $name): void
{
    Route::get($uri, fn () => 'ok')->name($name);
    Route::getRoutes()->refreshNameLookups();
}

test('get url resolves a closure route', function () {
    $action = Action::make('show')->route(fn ($row, $action) => "/posts/{$row}/{$action->getName()}");

    expect($action->getUrl(42))->toBe('/posts/42/show');
});

test('get url returns null when the named route does not exist', function () {
    config(['app.debug' => false]);

    $action = Action::make('show')->route('posts.missing');

    expect($action->getUrl(42))->toBeNull();
});

test('get url throws for a missing named route while debugging', function () {
    config(['app.debug' => true]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Route [posts.missing] of data table action [show] is not defined.');

    Action::make('show')->route('posts.missing')->getUrl(42);
});

test('get url resolves a named route', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $action = Action::make('show')->route('posts.show');

    expect($action->getUrl(42))->toBe(route('posts.show', 42));
});

test('visible and hidden accept a plain boolean', function () {
    $visible = Action::make('show')->visible(false);
    $hidden = Action::make('show')->hidden(true);
    $shown = Action::make('show')->hidden(false);

    expect($visible->isVisible('row'))->toBeFalse();
    expect($hidden->isVisible('row'))->toBeFalse();
    expect($shown->isVisible('row'))->toBeTrue();
});

test('visible accepts a closure evaluated per row', function () {
    $action = Action::make('approve')->visible(fn ($row, $action) => $row === 'approvable' && $action->getName() === 'approve');

    expect($action->isVisible('approvable'))->toBeTrue();
    expect($action->isVisible('other'))->toBeFalse();
});

test('hidden accepts a closure that inverts the result', function () {
    $action = Action::make('approve')->hidden(fn ($row, $action) => $row === 'blocked');

    expect($action->isVisible('blocked'))->toBeFalse();
    expect($action->isVisible('anything-else'))->toBeTrue();
});

test('the confirm message does not depend on the link', function () {
    expect(Action::make('show')->route('posts.missing')->getConfirmMessage('row'))->toBeNull();
    expect(Action::make('show')->route('posts.missing')->confirm('Sure?')->getConfirmMessage('row'))->toBe('Sure?');
});

test('make runs the subclass configure', function () {
    $action = ConfiguredAction::make('archive');

    expect($action->getName())->toBe('archive');
    expect($action->getIcon())->toBe('box');
});

test('route parameters are taken from the row by attribute name', function () {
    registerNamedRoute('/teams/{team}/posts/{post}', 'teams.posts.show');

    $action = Action::make('show')->route('teams.posts.show', ['team' => 'team_id', 'post' => 'id']);

    expect($action->getUrl(['id' => 42, 'team_id' => 7]))->toBe(route('teams.posts.show', ['team' => 7, 'post' => 42]));
});

test('route parameters can be a closure', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $action = Action::make('show')->route('posts.show', fn (array $row) => ['post' => $row['slug']]);

    expect($action->getUrl(['slug' => 'hello']))->toBe(route('posts.show', 'hello'));
});

test('a route parameter that is no attribute goes as it is', function () {
    registerNamedRoute('/posts/{post}/{tab}', 'posts.tab');

    $action = Action::make('show')->route('posts.tab', ['post' => 'id', 'tab' => 'comments']);

    expect($action->getUrl(['id' => 1]))->toBe(route('posts.tab', ['post' => 1, 'tab' => 'comments']));
});

test('url takes any url or a closure and replaces a route', function () {
    $action = Action::make('open')->route('missing.route')->url('https://example.com/docs');

    expect($action->hasUrl())->toBeTrue();
    expect($action->getUrl(['id' => 1]))->toBe('https://example.com/docs');
    expect($action->getConfirmMessage(['id' => 1]))->toBeNull();

    $action->url(fn (array $row) => "/posts/{$row['id']}/preview");

    expect($action->getUrl(['id' => 1]))->toBe('/posts/1/preview');

    $action->route(fn () => '/from-route');

    expect($action->getUrl(['id' => 1]))->toBe('/from-route');
});

test('an empty route parameter makes no link', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $action = Action::make('parent')->route('posts.show', ['post' => 'parent_id']);

    expect($action->getUrl(['id' => 1, 'parent_id' => null]))->toBeNull();
    expect($action->getUrl(['id' => 1, 'parent_id' => '']))->toBeNull();
    expect($action->getUrl(['id' => 1, 'parent_id' => 3]))->toBe(route('posts.show', 3));
});

test('an unsafe url makes no link', function () {
    expect(Action::make('site')->url(fn (array $row) => $row['website'])->getUrl(['website' => 'javascript:alert(1)']))->toBeNull();
    expect(Action::make('site')->route(fn () => 'javascript:alert(1)')->getUrl([]))->toBeNull();
    expect(Action::make('site')->url(fn (array $row) => $row['website'])->getUrl(['website' => 'https://example.com']))->toBe('https://example.com');
});

test('route parameters are read from a model', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $model = new Post(['title' => 'x']);
    $model->id = 9;

    expect(Action::make('show')->route('posts.show', ['post' => 'id'])->getUrl($model))->toBe(route('posts.show', 9));
});

test('route parameters are read from an object', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $object = new \stdClass;
    $object->id = 4;

    expect(Action::make('show')->route('posts.show', ['post' => 'id'])->getUrl($object))->toBe(route('posts.show', 4));
});

test('a route parameter goes as it is when the row is no record', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    expect(Action::make('show')->route('posts.show', ['post' => 'id'])->getUrl('not a row'))->toBe(route('posts.show', 'id'));
});

test('route parameters are read from a models accessor', function () {
    registerNamedRoute('/posts/{post}', 'posts.show');

    $post = new AccessorPost(['title' => 'Hello World']);

    expect(Action::make('show')->route('posts.show', ['post' => 'permalink'])->getUrl($post))->toBe(route('posts.show', 'hello-world'));
    expect(Action::make('show')->route('posts.show', ['post' => 'shout'])->getUrl($post))->toBe(route('posts.show', 'HELLO WORLD'));
});

test('a dotted route parameter is read through a models relation', function () {
    registerNamedRoute('/authors/{author}', 'authors.show');

    $author = new Author;
    $author->id = 5;
    $post = new Post;
    $post->setRelation('author', $author);

    expect(Action::make('author')->route('authors.show', ['author' => 'author.id'])->getUrl($post))->toBe(route('authors.show', 5));
});

test('a dotted route parameter through an empty relation makes no link', function () {
    registerNamedRoute('/authors/{author}', 'authors.show');

    expect(Action::make('author')->route('authors.show', ['author' => 'author.id'])->getUrl((new Post)->setRelation('author', null)))->toBeNull();
});

test('a dotted route parameter is read through array access', function () {
    registerNamedRoute('/authors/{author}', 'authors.show');

    expect(Action::make('author')->route('authors.show', ['author' => 'author.id'])->getUrl(new \ArrayObject(['author' => ['id' => 3]])))->toBe(route('authors.show', 3));
});

test('a dotted route parameter loads a relation that isnt loaded yet', function () {
    registerNamedRoute('/companies/{company}', 'companies.show');

    Schema::create('companies', fn ($table) => $table->id());
    Schema::create('authors', function ($table) {
        $table->id();
        $table->foreignId('company_id')->nullable();
    });

    $company = Company::create();
    $author = Author::create(['company_id' => $company->id]);

    $action = Action::make('company')->route('companies.show', ['company' => 'company.id']);

    expect($action->getUrl($author->fresh()))->toBe(route('companies.show', $company->id));
    expect($action->getUrl(Author::create()->fresh()))->toBeNull();
});

test('a route parameter named like a model method goes as it is without calling it', function () {
    registerNamedRoute('/posts/{post}/{op}', 'posts.op');

    $post = new ApprovablePost;
    $post->id = 7;
    ApprovablePost::$calls = 0;

    expect(Action::make('approve')->route('posts.op', ['post' => 'id', 'op' => 'approve'])->getUrl($post))->toBe(route('posts.op', [7, 'approve']));
    expect(Action::make('restore')->route('posts.op', ['post' => 'id', 'op' => 'restore'])->getUrl($post))->toBe(route('posts.op', [7, 'restore']));
    expect(ApprovablePost::$calls)->toBe(0);
});

test('a dotted route parameter loads a typed or resolved relation that isnt loaded yet', function () {
    registerNamedRoute('/authors/{author}', 'authors.show');

    Schema::create('authors', fn ($table) => $table->id());
    Schema::table('posts', fn ($table) => $table->foreignId('author_id')->nullable());
    ApprovablePost::resolveRelationUsing('writer', fn (ApprovablePost $post) => $post->belongsTo(Author::class, 'author_id'));

    try {
        $author = Author::create();
        $post = ApprovablePost::create(['title' => 'x', 'author_id' => $author->id])->fresh();

        expect($post->relationLoaded('author'))->toBeFalse();
        expect(Action::make('author')->route('authors.show', ['author' => 'author.id'])->getUrl($post))->toBe(route('authors.show', $author->id));
        expect(Action::make('writer')->route('authors.show', ['author' => 'writer.id'])->getUrl($post->fresh()))->toBe(route('authors.show', $author->id));
    } finally {
        // resolveRelationUsing() keeps the resolver in a static of Model, which outlives the test's application.
        $resolvers = new \ReflectionProperty(Model::class, 'relationResolvers');
        $resolvers->setValue(null, Arr::except($resolvers->getValue(), ApprovablePost::class));
    }
});

test('an icon can be taken off', function () {
    expect(Action::make('x', icon: 'eye')->icon(null)->getIcon())->toBeNull();
});

test('click attributes run the action on the component scoped to its own request', function () {
    $builder = DataTableBuilder::make(key: 'posts');
    $call = "runDataTableAction('posts', 'approve', 7)";

    expect(Action::make('approve')->call('approve')->clickAttributes($builder, ['id' => 7], null))->toBe(['wire:target' => $call, 'x-on:click' => '$wire.'.$call]);
});

test('click attributes ask first through tallkit when the action confirms', function () {
    $builder = DataTableBuilder::make(key: 'posts');
    $call = "runDataTableAction('posts', 'delete', 7)";

    expect(Action::make('delete')->call('delete')->variant('danger')->confirm('Sure?')->clickAttributes($builder, ['id' => 7], null))
        ->toBe(['wire:target' => $call, 'x-on:click' => '$wire.'.$call, 'confirm' => ['message' => 'Sure?', 'danger' => true]]);
});

test('click attributes leave a plain link alone', function () {
    expect(Action::make('open')->url('/posts/7')->clickAttributes(DataTableBuilder::make(key: 'posts'), ['id' => 7], '/posts/7'))->toBe([]);
});

test('click attributes leave a confirmed link to tallkit with the actions danger look', function () {
    $builder = DataTableBuilder::make(key: 'posts');

    expect(Action::make('open')->url('/posts/7')->confirm('Leave?')->clickAttributes($builder, ['id' => 7], '/posts/7'))
        ->toBe(['confirm' => ['message' => 'Leave?', 'danger' => false]]);
    expect(Action::delete()->url('/posts/7')->clickAttributes($builder, ['id' => 7], '/posts/7')['confirm']['danger'])->toBeTrue();
});

test('a literal route parameter that is no model method goes as it is', function () {
    registerNamedRoute('/posts/{post}/{tab}', 'posts.tab');

    $post = new Post;
    $post->id = 1;

    expect(Action::make('show')->route('posts.tab', ['post' => 'id', 'tab' => 'comments'])->getUrl($post))->toBe(route('posts.tab', ['post' => 1, 'tab' => 'comments']));
});

class ConfiguredAction extends Action
{
    protected function configure(): static
    {
        return $this->icon('box');
    }
}

class ApprovablePost extends Post
{
    protected $table = 'posts';

    protected $fillable = ['title', 'author_id'];

    public static int $calls = 0;

    public function approve(): bool
    {
        self::$calls++;

        return true;
    }

    /**
     * Like SoftDeletes::restore(), without its deleted_at column.
     */
    public function restore(): bool
    {
        self::$calls++;

        return true;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }
}

class AccessorPost extends Post
{
    protected $table = 'posts';

    /**
     * An Attribute accessor, with no column of that name.
     */
    protected function permalink(): Attribute
    {
        return Attribute::get(fn () => str($this->title)->slug()->value());
    }

    /**
     * A get...Attribute() accessor, with no column of that name.
     */
    public function getShoutAttribute(): string
    {
        return strtoupper($this->title);
    }
}
