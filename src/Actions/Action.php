<?php

namespace Datalogix\DataTable\Actions;

use ArrayAccess;
use Closure;
use Datalogix\DataTable\Support\SafeUrl;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class Action extends BaseAction
{
    public function __construct(
        string $name,
        string $label,
        ?string $icon = null,
        protected string|Closure|null $route = null,
        ?string $componentMethod = null,
        ?Closure $handler = null,
        array|Closure $arguments = [],
        protected bool|Closure $visible = true,
        string|Closure|null $confirm = null,
        protected array|Closure $routeParameters = [],
        protected string|Closure|null $url = null,
    ) {
        parent::__construct($name, $label, $icon, $componentMethod, $handler, $arguments, $confirm);
    }

    public static function show(): static
    {
        return static::make(name: 'show', icon: 'eye')->variant('filled');
    }

    public static function edit(): static
    {
        return static::make(name: 'edit', icon: 'pencil')->variant('info');
    }

    public static function delete(): static
    {
        return static::make(name: 'delete', icon: 'trash')->variant('danger');
    }

    public function isRoute(): bool
    {
        if ($this->url !== null || $this->route instanceof Closure) {
            return true;
        }

        if ($this->route === null) {
            return false;
        }

        return app('router')->has($this->route);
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
        $this->route = $route;
        $this->routeParameters = $parameters;
        $this->url = null;

        return $this;
    }

    /**
     * Any URL, not a named route: a string, or a closure receiving the row and the action.
     */
    public function url(string|Closure|null $url): static
    {
        $this->url = $url;
        $this->route = null;

        return $this;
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
    public function generateRoute(mixed $row): ?string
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
        if (! $this->isRoute()) {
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
            if (! is_string($value) || ! self::rowHas($row, $value)) {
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
                || $row->hasGetMutator($first) || $row->hasAttributeMutator($first) || $row->isRelation($first),
            is_array($row) => array_key_exists($first, $row),
            $row instanceof ArrayAccess => $row->offsetExists($first),
            is_object($row) => property_exists($row, $first) || isset($row->{$first}),
            default => false,
        };

        // An empty step on the way ("author" is null) still names row data: the action then has no link.
        return $has && ($rest === null || ($next = data_get($row, $first)) === null || self::rowHas($next, $rest));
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
        return is_callable($this->visible)
            ? (bool) ($this->visible)($row, $this)
            : $this->visible;
    }

    public function invoke(object $component, mixed $row): mixed
    {
        return $this->invokeWith($component, $row);
    }
}
