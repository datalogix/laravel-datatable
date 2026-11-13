<?php

namespace Datalogix\DataTable\Actions;

use ArrayAccess;
use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\SafeUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Js;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;

class Action extends BaseAction
{
    protected string|Closure|null $route = null;

    protected array|Closure $routeParameters = [];

    protected string|Closure|null $url = null;

    protected bool|Closure $visible = true;

    protected ?Closure $labelUsing = null;

    protected ?Closure $iconUsing = null;

    public static function show(): static
    {
        return static::make(name: 'show', icon: 'eye')->variant('filled');
    }

    public static function edit(): static
    {
        return static::make(name: 'edit', icon: 'pencil')->variant('info');
    }

    /**
     * Asks before running, like BulkAction::delete(): confirm(null) for no question.
     */
    public static function delete(): static
    {
        return static::make(name: 'delete', icon: 'trash')
            ->variant('danger')
            ->confirm("This action can't be undone.");
    }

    /**
     * A named route, or a closure returning the URL. The route gets the row as its parameter, unless
     * $parameters says otherwise: an array (['post' => 'id'] takes each value from the row's attribute of
     * that name, a value that isn't one goes as it is) or a closure receiving the row and the action.
     *
     * @param  array<int|string, mixed>|Closure(mixed, static): mixed  $parameters
     */
    public function route(string|Closure|null $route, array|Closure $parameters = []): static
    {
        $this->forgetBehavior();
        $this->route = $route;
        $this->routeParameters = $parameters;

        return $this;
    }

    /**
     * Any URL, not a named route: a string, or a closure receiving the row and the action.
     */
    public function url(string|Closure|null $url): static
    {
        $this->forgetBehavior();
        $this->url = $url;

        return $this;
    }

    protected function forgetBehavior(): void
    {
        parent::forgetBehavior();

        $this->route = null;
        $this->routeParameters = [];
        $this->url = null;
    }

    public function hasBehavior(): bool
    {
        return parent::hasBehavior() || $this->hasUrl();
    }

    /**
     * Whether the action links somewhere (url() or route()) rather than running on the server.
     */
    public function hasUrl(): bool
    {
        return $this->url !== null || $this->route !== null;
    }

    /**
     * The action's URL for $row: null when it has none, or when $row can't make one (a route parameter whose
     * attribute is empty, a URL with a scheme like javascript:, see SafeUrl, a route name that isn't registered).
     * Such an action isn't shown.
     */
    public function resolveUrl(mixed $row): ?string
    {
        if ($this->url !== null) {
            return SafeUrl::sanitize($this->url instanceof Closure ? ($this->url)($row, $this) : $this->url);
        }

        if ($this->route === null) {
            return null;
        }

        if ($this->route instanceof Closure) {
            return SafeUrl::sanitize(($this->route)($row, $this));
        }

        // A route name that isn't registered is a mistake in the table, not something a row can cause: loud while
        // debugging, the action left out otherwise.
        if (! app('router')->has($this->route)) {
            throw_if(config('app.debug'), LogicException::class, "Route [{$this->route}] of data table action [{$this->name}] is not defined.");

            return null;
        }

        if (($parameters = $this->routeParametersFor($row)) === null) {
            return null;
        }

        return route($this->route, $parameters);
    }

    /**
     * The route's parameters for $row, or null when an attribute they name is empty in it.
     */
    protected function routeParametersFor(mixed $row): mixed
    {
        if ($this->routeParameters instanceof Closure) {
            return ($this->routeParameters)($row, $this);
        }

        if ($this->routeParameters === []) {
            return $row;
        }

        $parameters = [];

        foreach ($this->routeParameters as $name => $value) {
            if (! is_string($value) || ! static::rowHas($row, $value)) {
                $parameters[$name] = $value;

                continue;
            }

            if (blank($parameters[$name] = data_get($row, $value))) {
                return null;
            }
        }

        return $parameters;
    }

    /**
     * Whether $row has an attribute named $name (set or null), through relations for a dotted name ("author.id"):
     * a value that isn't one goes to the route as it is.
     */
    protected static function rowHas(mixed $row, string $name): bool
    {
        [$first, $rest] = array_pad(explode('.', $name, 2), 2, null);

        $has = match (true) {
            // A relation not loaded yet is still row data: data_get() loads it (eager load it to save a query a row).
            $row instanceof Model => array_key_exists($first, $row->getAttributes()) || $row->relationLoaded($first)
                || $row->hasGetMutator($first) || $row->hasAttributeMutator($first) || static::isRelationMethod($row, $first),
            is_array($row) => array_key_exists($first, $row),
            $row instanceof ArrayAccess => $row->offsetExists($first),
            is_object($row) => property_exists($row, $first) || isset($row->{$first}),
            default => false,
        };

        // An empty step on the way ("author" is null) still names row data: the action then has no link.
        return $has && ($rest === null || ($next = data_get($row, $first)) === null || static::rowHas($next, $rest));
    }

    /**
     * Whether $name is a relation of $row, told without calling it: any other method ("restore", "approve") is not
     * row data, and a literal route parameter of that name must not run it. A relation method needs its return
     * type declared (BelongsTo, HasMany...), or to come from resolveRelationUsing().
     */
    protected static function isRelationMethod(Model $row, string $name): bool
    {
        if ($row->relationResolver($row::class, $name)) {
            return true;
        }

        if (! method_exists($row, $name)) {
            return false;
        }

        $type = (new ReflectionMethod($row, $name))->getReturnType();

        return $type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_a($type->getName(), Relation::class, true);
    }

    /**
     * A fixed label, or a closure receiving the row and the action ("Publish" or "Unpublish", say).
     */
    public function label(string|Closure $label): static
    {
        $this->labelUsing = $label instanceof Closure ? $label : null;

        return $label instanceof Closure ? $this : parent::label($label);
    }

    /**
     * A fixed icon, or a closure receiving the row and the action.
     */
    public function icon(string|Closure|null $icon): static
    {
        $this->iconUsing = $icon instanceof Closure ? $icon : null;

        return $icon instanceof Closure ? $this : parent::icon($icon);
    }

    /**
     * The label for $row; without a row, or when the closure gives none, the one the action was made with.
     */
    public function getLabel(mixed $row = null): string
    {
        if ($this->labelUsing === null || $row === null) {
            return parent::getLabel();
        }

        $label = ($this->labelUsing)($row, $this);

        return blank($label) ? parent::getLabel() : (string) $label;
    }

    public function getIcon(mixed $row = null): ?string
    {
        if ($this->iconUsing === null || $row === null) {
            return parent::getIcon();
        }

        $icon = ($this->iconUsing)($row, $this);

        return blank($icon) ? null : (string) $icon;
    }

    public function visible(bool|Closure $visible = true): static
    {
        $this->visible = $visible;

        return $this;
    }

    public function hidden(bool|Closure $hidden = true): static
    {
        $this->visible = is_bool($hidden)
            ? ! $hidden
            : fn (mixed $row) => ! $hidden($row, $this);

        return $this;
    }

    public function getConfirmMessage(mixed $row): ?string
    {
        return $this->resolveConfirmMessage($row);
    }

    public function isVisible(mixed $row): bool
    {
        return $this->visible instanceof Closure
            ? (bool) ($this->visible)($row, $this)
            : $this->visible;
    }

    /**
     * The attributes that make the action's button (or menu item) on $row do what it does: run on the component, ask
     * first, or follow $href, the URL resolveUrl() gave for the row. A plain link needs none.
     *
     * @return array<string, mixed>
     */
    public function clickAttributes(DataTableBuilder $builder, mixed $row, ?string $href): array
    {
        $confirmMessage = $this->getConfirmMessage($row);
        $runCall = 'runDataTableAction('.Js::from($builder->key).', '.Js::from($this->name()).', '.Js::from($builder->recordKey($row)).')';

        // The click reaches $wire.runDataTableAction() through Alpine (directly, or from inside askConfirm's callback),
        // never through a wire:click attribute tk:button's `loading` could infer a wire:target from on its own.
        // Without one, wire:loading fires for ANY request the component makes, lighting up every row's button.
        $wireTarget = ['wire:target' => $runCall];

        if (! $href && ! $confirmMessage) {
            return $wireTarget + ['x-on:click' => "\$wire.{$runCall}"];
        }

        if ($href && ! $confirmMessage) {
            return [];
        }

        // Once confirmed, the link goes where tk:element would have sent it: a new tab for target="_blank", a page load
        // for a file or another site, Livewire.navigate otherwise. It gets no wire:navigate of its own (navigate: false),
        // which Livewire runs on mousedown, before this click could ask anything.
        $navigable = ($this->attributes()['target'] ?? null) !== '_blank'
            && ! preg_match('/\.(?!html?$|php$)[a-z0-9]{2,5}$/i', (string) parse_url((string) $href, PHP_URL_PATH));
        $follow = "((el) => el.target === '_blank' ? window.open(el.href, '_blank', 'noopener') : (".Js::from($navigable).' && el.origin === window.location.origin ? Livewire.navigate(el.href) : window.location.assign(el.href)))($el)';

        $onClick = $href
            ? 'askConfirm('.Js::from($confirmMessage).", () => {$follow}, ".Js::from($this->isDanger()).')'
            : 'askConfirm('.Js::from($confirmMessage).", () => \$wire.{$runCall}, ".Js::from($this->isDanger()).')';

        // A confirmed href navigates instead of calling the wire method, so it has no request to scope to.
        return ($href ? ['navigate' => false] : $wireTarget) + [$href ? 'x-on:click.prevent' : 'x-on:click' => $onClick];
    }

    public function invoke(object $component, mixed $row): mixed
    {
        return $this->invokeWith($component, $row);
    }
}
