<?php

namespace Datalogix\DataTable\Actions;

use Closure;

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
        if ($this->route === null) {
            return false;
        }

        if ($this->route instanceof Closure) {
            return true;
        }

        return app('router')->has($this->route);
    }

    public function route(string|Closure|null $route): static
    {
        $this->route = $route;

        return $this;
    }

    public function generateRoute(mixed $row): ?string
    {
        if ($this->route === null) {
            return null;
        }

        if ($this->route instanceof Closure) {
            return (string) ($this->route)($row, $this);
        }

        if (! $this->isRoute()) {
            return null;
        }

        return route($this->route, $row);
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
        if ($this->confirm === null && $this->route === null) {
            return null;
        }

        if ($this->route !== null && ! $this->isRoute()) {
            return __('Route not found. Are you sure you want to proceed?');
        }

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
