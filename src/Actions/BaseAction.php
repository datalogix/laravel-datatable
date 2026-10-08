<?php

namespace Datalogix\DataTable\Actions;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Support\Label;

abstract class BaseAction
{
    use InteractsWithAttributes;

    protected ?Closure $authorizeUsing = null;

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
        $action = new static(
            name: $name,
            label: $label ?? Label::fromName($name),
            icon: $icon,
        );

        return $action->configure();
    }

    protected function configure(): static
    {
        return $this;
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

    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function confirm(string|Closure|null $message): static
    {
        $this->confirm = $message;

        return $this;
    }

    /**
     * Checked on the server before the action runs, with the row (Action) or the selected records
     * (BulkAction): unlike visible(), it can't be skipped by calling the Livewire method directly.
     */
    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function isAuthorized(mixed $subject): bool
    {
        return $this->authorizeUsing === null || (bool) ($this->authorizeUsing)($subject, $this);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getIcon(): ?string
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
