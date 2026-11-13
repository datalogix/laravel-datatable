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

class ActionTest extends TestCase
{
    /**
     * Route name lookups are only refreshed when the router actually
     * dispatches a request (or on `route:cache`) - registering a route
     * with ->name() in a test never triggers that on its own, so we
     * refresh it manually to make Route::has()/route() see it immediately.
     */
    protected function registerNamedRoute(string $uri, string $name): void
    {
        Route::get($uri, fn () => 'ok')->name($name);
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_resolve_url_returns_null_when_no_route_is_configured(): void
    {
        $action = Action::make('show');

        $this->assertNull($action->resolveUrl('row'));
    }

    public function test_resolve_url_resolves_a_closure_route(): void
    {
        $action = Action::make('show')->route(fn ($row, $action) => "/posts/{$row}/{$action->name()}");

        $this->assertSame('/posts/42/show', $action->resolveUrl(42));
    }

    public function test_resolve_url_returns_null_when_the_named_route_does_not_exist(): void
    {
        config(['app.debug' => false]);

        $action = Action::make('show')->route('posts.missing');

        $this->assertNull($action->resolveUrl(42));
    }

    public function test_resolve_url_throws_for_a_missing_named_route_while_debugging(): void
    {
        config(['app.debug' => true]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Route [posts.missing] of data table action [show] is not defined.');

        Action::make('show')->route('posts.missing')->resolveUrl(42);
    }

    public function test_resolve_url_resolves_a_named_route(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $action = Action::make('show')->route('posts.show');

        $this->assertSame(route('posts.show', 42), $action->resolveUrl(42));
    }

    public function test_visible_and_hidden_accept_a_plain_boolean(): void
    {
        $visible = Action::make('show')->visible(false);
        $hidden = Action::make('show')->hidden(true);
        $shown = Action::make('show')->hidden(false);

        $this->assertFalse($visible->isVisible('row'));
        $this->assertFalse($hidden->isVisible('row'));
        $this->assertTrue($shown->isVisible('row'));
    }

    public function test_visible_accepts_a_closure_evaluated_per_row(): void
    {
        $action = Action::make('approve')->visible(fn ($row, $action) => $row === 'approvable' && $action->name() === 'approve');

        $this->assertTrue($action->isVisible('approvable'));
        $this->assertFalse($action->isVisible('other'));
    }

    public function test_hidden_accepts_a_closure_that_inverts_the_result(): void
    {
        $action = Action::make('approve')->hidden(fn ($row, $action) => $row === 'blocked');

        $this->assertFalse($action->isVisible('blocked'));
        $this->assertTrue($action->isVisible('anything-else'));
    }

    public function test_the_confirm_message_does_not_depend_on_the_link(): void
    {
        $this->assertNull(Action::make('show')->route('posts.missing')->getConfirmMessage('row'));
        $this->assertSame('Sure?', Action::make('show')->route('posts.missing')->confirm('Sure?')->getConfirmMessage('row'));
    }

    public function test_make_runs_the_subclass_configure(): void
    {
        $action = ConfiguredAction::make('archive');

        $this->assertSame('archive', $action->name());
        $this->assertSame('box', $action->getIcon());
    }

    public function test_route_parameters_are_taken_from_the_row_by_attribute_name(): void
    {
        $this->registerNamedRoute('/teams/{team}/posts/{post}', 'teams.posts.show');

        $action = Action::make('show')->route('teams.posts.show', ['team' => 'team_id', 'post' => 'id']);

        $this->assertSame(route('teams.posts.show', ['team' => 7, 'post' => 42]), $action->resolveUrl(['id' => 42, 'team_id' => 7]));
    }

    public function test_route_parameters_can_be_a_closure(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $action = Action::make('show')->route('posts.show', fn (array $row) => ['post' => $row['slug']]);

        $this->assertSame(route('posts.show', 'hello'), $action->resolveUrl(['slug' => 'hello']));
    }

    public function test_a_route_parameter_that_is_no_attribute_goes_as_it_is(): void
    {
        $this->registerNamedRoute('/posts/{post}/{tab}', 'posts.tab');

        $action = Action::make('show')->route('posts.tab', ['post' => 'id', 'tab' => 'comments']);

        $this->assertSame(route('posts.tab', ['post' => 1, 'tab' => 'comments']), $action->resolveUrl(['id' => 1]));
    }

    public function test_url_takes_any_url_or_a_closure_and_replaces_a_route(): void
    {
        $action = Action::make('open')->route('missing.route')->url('https://example.com/docs');

        $this->assertTrue($action->hasUrl());
        $this->assertSame('https://example.com/docs', $action->resolveUrl(['id' => 1]));
        $this->assertNull($action->getConfirmMessage(['id' => 1]));

        $action->url(fn (array $row) => "/posts/{$row['id']}/preview");

        $this->assertSame('/posts/1/preview', $action->resolveUrl(['id' => 1]));

        $action->route(fn () => '/from-route');

        $this->assertSame('/from-route', $action->resolveUrl(['id' => 1]));
    }

    public function test_label_sets_and_get_label_reads(): void
    {
        $action = Action::make('show')->label('Open');

        $this->assertSame('Open', $action->getLabel());
    }

    public function test_an_empty_route_parameter_makes_no_link(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $action = Action::make('parent')->route('posts.show', ['post' => 'parent_id']);

        $this->assertNull($action->resolveUrl(['id' => 1, 'parent_id' => null]));
        $this->assertNull($action->resolveUrl(['id' => 1, 'parent_id' => '']));
        $this->assertSame(route('posts.show', 3), $action->resolveUrl(['id' => 1, 'parent_id' => 3]));
    }

    public function test_a_route_makes_a_link_and_no_route_none(): void
    {
        $this->assertTrue(Action::make('parent')->route('posts.show', ['post' => 'parent_id'])->hasUrl());
        $this->assertFalse(Action::make('run')->hasUrl());
    }

    public function test_an_unsafe_url_makes_no_link(): void
    {
        $this->assertNull(Action::make('site')->url(fn (array $row) => $row['website'])->resolveUrl(['website' => 'javascript:alert(1)']));
        $this->assertNull(Action::make('site')->route(fn () => 'javascript:alert(1)')->resolveUrl([]));
        $this->assertSame('https://example.com', Action::make('site')->url(fn (array $row) => $row['website'])->resolveUrl(['website' => 'https://example.com']));
    }

    public function test_route_parameters_are_read_from_a_model(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $model = new Post(['title' => 'x']);
        $model->id = 9;

        $this->assertSame(route('posts.show', 9), Action::make('show')->route('posts.show', ['post' => 'id'])->resolveUrl($model));
    }

    public function test_route_parameters_are_read_from_an_object(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $object = new \stdClass;
        $object->id = 4;

        $this->assertSame(route('posts.show', 4), Action::make('show')->route('posts.show', ['post' => 'id'])->resolveUrl($object));
    }

    public function test_a_route_parameter_goes_as_it_is_when_the_row_is_no_record(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $this->assertSame(route('posts.show', 'id'), Action::make('show')->route('posts.show', ['post' => 'id'])->resolveUrl('not a row'));
    }

    public function test_route_parameters_are_read_from_a_models_accessor(): void
    {
        $this->registerNamedRoute('/posts/{post}', 'posts.show');

        $post = new AccessorPost(['title' => 'Hello World']);

        $this->assertSame(route('posts.show', 'hello-world'), Action::make('show')->route('posts.show', ['post' => 'permalink'])->resolveUrl($post));
        $this->assertSame(route('posts.show', 'HELLO WORLD'), Action::make('show')->route('posts.show', ['post' => 'shout'])->resolveUrl($post));
    }

    public function test_a_dotted_route_parameter_is_read_through_a_models_relation(): void
    {
        $this->registerNamedRoute('/authors/{author}', 'authors.show');

        $author = new Author;
        $author->id = 5;
        $post = new Post;
        $post->setRelation('author', $author);

        $this->assertSame(route('authors.show', 5), Action::make('author')->route('authors.show', ['author' => 'author.id'])->resolveUrl($post));
    }

    public function test_a_dotted_route_parameter_through_an_empty_relation_makes_no_link(): void
    {
        $this->registerNamedRoute('/authors/{author}', 'authors.show');

        $this->assertNull(Action::make('author')->route('authors.show', ['author' => 'author.id'])->resolveUrl((new Post)->setRelation('author', null)));
    }

    public function test_a_dotted_route_parameter_is_read_through_array_access(): void
    {
        $this->registerNamedRoute('/authors/{author}', 'authors.show');

        $this->assertSame(
            route('authors.show', 3),
            Action::make('author')->route('authors.show', ['author' => 'author.id'])->resolveUrl(new \ArrayObject(['author' => ['id' => 3]])),
        );
    }

    public function test_a_dotted_route_parameter_loads_a_relation_that_isnt_loaded_yet(): void
    {
        $this->registerNamedRoute('/companies/{company}', 'companies.show');

        Schema::create('companies', fn ($table) => $table->id());
        Schema::create('authors', function ($table) {
            $table->id();
            $table->foreignId('company_id')->nullable();
        });

        $company = Company::create();
        $author = Author::create(['company_id' => $company->id]);

        $action = Action::make('company')->route('companies.show', ['company' => 'company.id']);

        $this->assertSame(route('companies.show', $company->id), $action->resolveUrl($author->fresh()));
        $this->assertNull($action->resolveUrl(Author::create()->fresh()));
    }

    public function test_a_route_parameter_named_like_a_model_method_goes_as_it_is_without_calling_it(): void
    {
        $this->registerNamedRoute('/posts/{post}/{op}', 'posts.op');

        $post = new ApprovablePost;
        $post->id = 7;
        ApprovablePost::$calls = 0;

        $this->assertSame(
            route('posts.op', [7, 'approve']),
            Action::make('approve')->route('posts.op', ['post' => 'id', 'op' => 'approve'])->resolveUrl($post),
        );
        $this->assertSame(
            route('posts.op', [7, 'restore']),
            Action::make('restore')->route('posts.op', ['post' => 'id', 'op' => 'restore'])->resolveUrl($post),
        );
        $this->assertSame(0, ApprovablePost::$calls);
    }

    public function test_a_dotted_route_parameter_loads_a_typed_or_resolved_relation_that_isnt_loaded_yet(): void
    {
        $this->registerNamedRoute('/authors/{author}', 'authors.show');

        Schema::create('authors', fn ($table) => $table->id());
        Schema::table('posts', fn ($table) => $table->foreignId('author_id')->nullable());
        ApprovablePost::resolveRelationUsing('writer', fn (ApprovablePost $post) => $post->belongsTo(Author::class, 'author_id'));

        try {
            $author = Author::create();
            $post = ApprovablePost::create(['title' => 'x', 'author_id' => $author->id])->fresh();

            $this->assertFalse($post->relationLoaded('author'));
            $this->assertSame(route('authors.show', $author->id), Action::make('author')->route('authors.show', ['author' => 'author.id'])->resolveUrl($post));
            $this->assertSame(route('authors.show', $author->id), Action::make('writer')->route('authors.show', ['author' => 'writer.id'])->resolveUrl($post->fresh()));
        } finally {
            // resolveRelationUsing() keeps the resolver in a static of Model, which outlives the test's application.
            $resolvers = new \ReflectionProperty(Model::class, 'relationResolvers');
            $resolvers->setValue(null, Arr::except($resolvers->getValue(), ApprovablePost::class));
        }
    }

    public function test_an_icon_can_be_taken_off(): void
    {
        $this->assertNull(Action::make('x', icon: 'eye')->icon(null)->getIcon());
    }

    public function test_click_attributes_run_the_action_on_the_component_scoped_to_its_own_request(): void
    {
        $builder = DataTableBuilder::make(key: 'posts');
        $call = "runDataTableAction('posts', 'approve', 7)";

        $this->assertSame(
            ['wire:target' => $call, 'x-on:click' => '$wire.'.$call],
            Action::make('approve')->call('approve')->clickAttributes($builder, ['id' => 7], null),
        );
    }

    public function test_click_attributes_ask_first_when_the_action_confirms(): void
    {
        $builder = DataTableBuilder::make(key: 'posts');
        $call = "runDataTableAction('posts', 'delete', 7)";

        $this->assertSame(
            ['wire:target' => $call, 'x-on:click' => "askConfirm('Sure?', () => \$wire.{$call}, true)"],
            Action::make('delete')->call('delete')->variant('danger')->confirm('Sure?')->clickAttributes($builder, ['id' => 7], null),
        );
    }

    public function test_click_attributes_leave_a_plain_link_alone(): void
    {
        $this->assertSame([], Action::make('open')->url('/posts/7')->clickAttributes(DataTableBuilder::make(key: 'posts'), ['id' => 7], '/posts/7'));
    }

    public function test_click_attributes_follow_a_confirmed_link_without_wire_navigate(): void
    {
        $builder = DataTableBuilder::make(key: 'posts');

        $page = Action::make('open')->url('/posts/7')->confirm('Leave?')->clickAttributes($builder, ['id' => 7], '/posts/7');

        $this->assertFalse($page['navigate']);
        $this->assertArrayNotHasKey('wire:target', $page);
        $this->assertStringStartsWith("askConfirm('Leave?', () => ((el) =>", $page['x-on:click.prevent']);
        $this->assertStringContainsString('(true && el.origin === window.location.origin ? Livewire.navigate(el.href)', $page['x-on:click.prevent']);

        // A file, or a new tab, is a page load rather than Livewire.navigate.
        $file = Action::make('download')->url('/files/7.pdf')->confirm('Download?')->clickAttributes($builder, ['id' => 7], '/files/7.pdf');
        $tab = Action::make('open')->url('/posts/7')->confirm('Leave?')->withAttribute('target', '_blank')->clickAttributes($builder, ['id' => 7], '/posts/7');

        $this->assertStringContainsString('(false && el.origin', $file['x-on:click.prevent']);
        $this->assertStringContainsString('(false && el.origin', $tab['x-on:click.prevent']);
    }

    public function test_click_attributes_navigate_to_a_confirmed_page_link_ending_in_html_or_php(): void
    {
        $builder = DataTableBuilder::make(key: 'posts');

        foreach (['/docs/intro.html', '/docs/intro.htm', '/index.php'] as $href) {
            $page = Action::make('open')->url($href)->confirm('Leave?')->clickAttributes($builder, ['id' => 7], $href);

            $this->assertStringContainsString('(true && el.origin', $page['x-on:click.prevent'], $href);
        }
    }

    public function test_click_attributes_ask_a_confirmed_link_with_the_actions_danger_look(): void
    {
        $builder = DataTableBuilder::make(key: 'posts');

        $this->assertStringEndsWith(', true)', Action::delete()->url('/posts/7')->clickAttributes($builder, ['id' => 7], '/posts/7')['x-on:click.prevent']);
        $this->assertStringEndsWith(', false)', Action::make('open')->url('/posts/7')->confirm('Leave?')->clickAttributes($builder, ['id' => 7], '/posts/7')['x-on:click.prevent']);
    }

    public function test_a_literal_route_parameter_that_is_no_model_method_goes_as_it_is(): void
    {
        $this->registerNamedRoute('/posts/{post}/{tab}', 'posts.tab');

        $post = new Post;
        $post->id = 1;

        $this->assertSame(
            route('posts.tab', ['post' => 1, 'tab' => 'comments']),
            Action::make('show')->route('posts.tab', ['post' => 'id', 'tab' => 'comments'])->resolveUrl($post),
        );
    }
}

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
