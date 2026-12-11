<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use Illuminate\View\ComponentAttributeBag;
use TALLKit\TALLKit;

/**
 * Attributes of each row's <tr>, worked out from its record: a class for an overdue one, a data attribute... and
 * the page a click on the row opens.
 */
trait InteractsWithRowAttributes
{
    /** @var (Closure(Model): array<string, mixed>)|array<string, mixed> */
    protected Closure|array $rowAttributes = [];

    /** @var (Closure(Model): mixed)|null */
    protected ?Closure $recordUrl = null;

    protected bool $recordUrlInNewTab = false;

    /**
     * ->rowAttributes(fn (Post $post) => ['class' => $post->isOverdue() ? 'bg-red-50' : null]). Write classes as
     * whole literal strings, for Tailwind to find them. A null value leaves its attribute out.
     *
     * @param  (Closure(Model): array<string, mixed>)|array<string, mixed>  $attributes
     */
    public function rowAttributes(Closure|array $attributes): static
    {
        $this->rowAttributes = $attributes;

        return $this;
    }

    /**
     * Makes each row open $url's page when clicked: ->recordUrl(fn (Post $post) => route('posts.show', $post)).
     * A click on a link, a button, a field or the row's selection is theirs, not the row's; a Ctrl/Cmd click, or
     * $newTab, opens a new tab. A URL that isn't http(s), mailto or tel (javascript:...), or null, leaves its row
     * unclickable.
     *
     * @param  (Closure(Model): mixed)|null  $url
     */
    public function recordUrl(?Closure $url, bool $newTab = false): static
    {
        $this->recordUrl = $url;
        $this->recordUrlInNewTab = $newTab;

        return $this;
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function recordUrlFor(Model $row): ?string
    {
        $url = $this->recordUrl instanceof Closure ? ($this->recordUrl)($row) : null;

        return app(TALLKit::class)->safeHref($url);
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function rowAttributesFor(Model $row): ComponentAttributeBag
    {
        $attributes = array_filter(
            $this->rowAttributes instanceof Closure ? ($this->rowAttributes)($row) : $this->rowAttributes,
            static fn (mixed $value): bool => $value !== null,
        );

        if (($url = $this->recordUrlFor($row)) !== null) {
            $open = $this->recordUrlInNewTab
                ? 'window.open('.Js::from($url).", '_blank')"
                : '$event.ctrlKey || $event.metaKey ? window.open('.Js::from($url).", '_blank') : window.location.assign(".Js::from($url).')';

            $attributes['x-on:click'] = "if (! \$event.target.closest('a, button, input, select, textarea, label, summary, [role=button], [data-row-click=off]')) { {$open} }";
            $attributes['data-record-url'] = $url;
            $attributes['class'] = trim('cursor-pointer '.($attributes['class'] ?? ''));
        }

        return new ComponentAttributeBag($attributes);
    }
}
