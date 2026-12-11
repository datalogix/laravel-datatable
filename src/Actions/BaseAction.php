<?php

namespace Datalogix\DataTable\Actions;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Support\Label;
use LogicException;

/**
 * @phpstan-consistent-constructor
 */
abstract class BaseAction
{
    use InteractsWithAttributes;

    protected ?string $componentMethod = null;

    protected ?Closure $handler = null;

    protected array|Closure $arguments = [];

    protected string|Closure|null $confirm = null;

    protected ?Closure $authorizeUsing = null;

    public function __construct(
        protected string $name,
        protected string $label,
        protected ?string $icon = null,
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

    /**
     * What the action does is one thing: calling a component method replaces a handler (or, on a row action,
     * a link) set before.
     */
    public function call(string $method, array|Closure $arguments = []): static
    {
        $this->forgetBehavior();
        $this->componentMethod = $method;
        $this->arguments = $arguments;

        return $this;
    }

    public function handleUsing(Closure $handler): static
    {
        $this->forgetBehavior();
        $this->handler = $handler;

        return $this;
    }

    protected function forgetBehavior(): void
    {
        $this->componentMethod = null;
        $this->arguments = [];
        $this->handler = null;
    }

    /**
     * Whether the action does something when clicked: a handler or a component method to call.
     */
    public function hasBehavior(): bool
    {
        return $this->handler instanceof Closure || $this->componentMethod !== null;
    }

    /**
     * An action with nothing to do is a mistake in the table: loud while debugging, the button left out otherwise.
     */
    public function isRunnable(): bool
    {
        if ($this->hasBehavior()) {
            return true;
        }

        throw_if(config('app.debug'), LogicException::class, "Data table action [{$this->name}] has nothing to do: give it a route(), url(), call() or handleUsing().");

        return false;
    }

    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * tk:button's variant; "danger" also gives the confirm question a danger look.
     */
    public function variant(?string $variant): static
    {
        $this->attributes['variant'] = $variant;

        return $this;
    }

    public function isDanger(): bool
    {
        return ($this->attributes['variant'] ?? null) === 'danger';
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
        return ! $this->authorizeUsing instanceof Closure || (bool) ($this->authorizeUsing)($subject, $this);
    }

    public function getName(): string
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
        if (blank($this->confirm)) {
            return null;
        }

        // A closure's message is the table's own text, translated or not; a fixed one goes through the translations.
        if ($this->confirm instanceof Closure) {
            $message = ($this->confirm)($subject, $this);

            return blank($message) ? null : (string) $message;
        }

        return __($this->confirm);
    }

    protected function invokeWith(object $component, mixed $subject): mixed
    {
        if ($this->handler instanceof Closure) {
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
