<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use LogicException;

trait InteractsWithView
{
    protected ?string $view = null;

    protected array|Closure $viewData = [];

    public function view(string $view, array|Closure $data = []): static
    {
        $this->view = $view;
        $this->viewData = $data;

        return $this;
    }

    protected function resolveView(): string
    {
        $segments = explode('\\', get_class($this));

        if (count($segments) !== 4) {
            throw new LogicException(sprintf(
                'Unable to resolve a view for [%s] automatically; call $this->view() explicitly in configure() instead.',
                static::class,
            ));
        }

        [, $namespace, $group, $name] = $segments;

        return Str::of($namespace)
            ->append('::')
            ->append($group)
            ->append('.')
            ->append(Str::kebab(Str::replaceLast(Str::singular($group), '', $name)))
            ->lower()
            ->toString();
    }

    protected function resolveViewData(array $data): array
    {
        $extraData = is_callable($this->viewData)
            ? ($this->viewData)(...$data)
            : $this->viewData;

        return array_merge($data, $extraData);
    }

    protected function makeView(array $data): View
    {
        return view($this->view ?: $this->resolveView(), $this->resolveViewData($data));
    }
}
