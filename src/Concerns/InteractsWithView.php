<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use LogicException;
use ReflectionFunction;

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

    /**
     * Named after the package class this one is or extends ("datatable::columns.badge" for a BadgeColumn):
     * a subclass of a built-in column or filter keeps its parent's view instead of looking for one named
     * after itself. A class that only extends the abstract base has no view of its own to fall back to.
     */
    protected function resolveView(): string
    {
        $segments = [];

        for ($class = static::class; $class !== false; $class = get_parent_class($class)) {
            // A class of the package itself: Datalogix\DataTable\{Group}\{Name}.
            if (count($parts = explode('\\', $class)) === 4 && $parts[0] === 'Datalogix' && $parts[1] === 'DataTable') {
                $segments = $parts;

                break;
            }
        }

        $name = $segments === [] ? '' : Str::replaceLast(Str::singular($segments[2]), '', $segments[3]);

        if ($name === '') {
            throw new LogicException(sprintf(
                'Unable to resolve a view for [%s] automatically; call $this->view() explicitly in configure() instead.',
                static::class,
            ));
        }

        return Str::of($segments[1])
            ->append('::')
            ->append($segments[2])
            ->append('.')
            ->append(Str::kebab($name))
            ->lower()
            ->toString();
    }

    /**
     * A closure gets the view's variables: a parameter named after one ($row, $value...) gets that one, any
     * other the variable in its position ($value, $row, $column for a column), so fn ($v, $r) works too.
     */
    protected function resolveViewData(array $data): array
    {
        if (! $this->viewData instanceof Closure) {
            return array_merge($data, $this->viewData);
        }

        $values = array_values($data);
        $arguments = [];

        foreach ((new ReflectionFunction($this->viewData))->getParameters() as $position => $parameter) {
            if ($parameter->isVariadic()) {
                array_push($arguments, ...array_slice($values, $position));

                break;
            }

            $arguments[] = array_key_exists($parameter->getName(), $data) ? $data[$parameter->getName()] : ($values[$position] ?? null);
        }

        return array_merge($data, ($this->viewData)(...$arguments));
    }

    protected function makeView(array $data): View
    {
        return view($this->view ?: $this->resolveView(), $this->resolveViewData($data));
    }
}
