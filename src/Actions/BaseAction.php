<?php

namespace Datalogix\DataTable\Actions;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Illuminate\Support\Str;

abstract class BaseAction
{
    use InteractsWithAttributes;

    public function __construct(
        protected string $name,
        protected string $label,
        protected ?string $icon = null,
        protected ?string $componentMethod = null,
        protected ?Closure $handler = null,
        protected array|Closure $arguments = [],
        protected string|Closure|null $confirm = null,
    ) {}

    public static function make(
        string $name,
        ?string $label = null,
        ?string $icon = null,
    ): static {
        return new static(
            name: $name,
            label: $label ?? Str::headline(str_replace('_', ' ', $name)),
            icon: $icon,
        );
    }

    public function call(string $method, array|Closure $arguments = []): static
    {
        $this->componentMethod = $method;
        $this->arguments = $arguments;

        return $this;
    }

    public function handleUsing(Closure $handler): static
    {
        $this->handler = $handler;

        return $this;
    }

    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function confirm(string|Closure|null $message): static
    {
        $this->confirm = $message;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function iconName(): ?string
    {
        return $this->icon;
    }

    protected function resolveConfirmMessage(mixed $subject): ?string
    {
        if ($this->confirm === null) {
            return null;
        }

        if ($this->confirm instanceof Closure) {
            return (string) ($this->confirm)($subject, $this);
        }

        return $this->confirm;
    }

    protected function invokeWith(object $component, mixed $subject): mixed
    {
        if ($this->handler) {
            return ($this->handler)($subject, $this, $component);
        }

        if ($this->componentMethod === null) {
            return null;
        }

        $arguments = $this->arguments instanceof Closure
            ? ($this->arguments)($subject, $this, $component)
            : $this->arguments;

        if ($arguments === []) {
            $arguments = [$subject];
        } elseif (! is_array($arguments)) {
            $arguments = [$arguments];
        }

        return $component->{$this->componentMethod}(...$arguments);
    }
}
