@php

$visibleActions = collect();

$actionRoutes = [];

// Each action's route is worked out once per row: it may run user closures (a route built from the row), and the
// button needs it in more than one place. A link the row can't make (an empty route parameter, an unsafe URL, a
// route name that isn't registered) leaves the action out rather than showing a button that goes nowhere.
foreach ($builder->actions() as $candidateAction) {
    if (! $candidateAction->isVisible($row) || ! $candidateAction->isAuthorized($row)) {
        continue;
    }

    $actionRoutes[$candidateAction->name()] = $candidateAction->generateRoute($row);

    if ($actionRoutes[$candidateAction->name()] !== null || ! $candidateAction->hasUrl()) {
        $visibleActions->push($candidateAction);
    }
}

$actionRoutes = collect($actionRoutes);
$recordKey = $builder->recordKey($row);
$asDropdown = $builder->shouldUseActionsDropdownForCount($visibleActions->count());

$actionClickAttributes = function ($action) use ($builder, $row, $recordKey, $actionRoutes) {
    $confirmMessage = $action->getConfirmMessage($row);
    $href = $actionRoutes[$action->name()];
    $isDanger = ($action->attributes()['variant'] ?? null) === 'danger';
    $runCall = 'runAction(' . Js::from($builder->key) . ', ' . Js::from($action->name()) . ', ' . Js::from($recordKey) . ')';

    // The click reaches $wire.runAction() through Alpine (directly, or from inside askConfirm's callback),
    // never through a wire:click attribute tk:button's `loading` could infer a wire:target from on its own.
    // Without one, wire:loading fires for ANY request the component makes, lighting up every row's button.
    $wireTarget = ['wire:target' => $runCall];

    if (! $href && ! $confirmMessage) {
        return $wireTarget + ['x-on:click' => "\$wire.{$runCall}"];
    }

    if ($href && ! $confirmMessage) {
        return [];
    }

    // Once confirmed, the link goes where its own click would have: a new tab for target="_blank", a page load for a
    // file or another site, wire:navigate only where tk:element put it.
    $follow = "((el) => el.target === '_blank' ? window.open(el.href, '_blank', 'noopener') : (el.hasAttribute('wire:navigate') && el.origin === window.location.origin ? Livewire.navigate(el.href) : window.location.assign(el.href)))(\$el)";

    $onClick = $href
        ? 'askConfirm(' . Js::from($confirmMessage) . ", () => {$follow}, " . Js::from($isDanger) . ')'
        : 'askConfirm(' . Js::from($confirmMessage) . ", () => \$wire.{$runCall}, " . Js::from($isDanger) . ')';

    // A confirmed href navigates instead of calling the wire method, so it has no request to scope to.
    return ($href ? [] : $wireTarget) + [$href ? 'x-on:click.prevent' : 'x-on:click' => $onClick];
};

@endphp
@if ($asDropdown)
    <tk:button.menu
        size="sm"
        :items="$visibleActions->map(fn ($action) => [
            'href' => $actionRoutes[$action->name()],
            'label' => $action->getLabel(),
            'icon' => $action->getIcon(),
            ...$actionClickAttributes($action),
        ] + $action->attributes())"
    />
@else
    @foreach ($visibleActions as $action)
        {{-- A link navigates instead of calling the component: no request of its own to show loading for. --}}
        <tk:button
            size="sm"
            :loading="! $actionRoutes[$action->name()]"
            :href="$actionRoutes[$action->name()]"
            :label="$action->getLabel()"
            :icon="$action->getIcon()"
            :attributes="TALLKit::attributesMerge($actionClickAttributes($action), $action->attributesBag())"
        />
    @endforeach
@endif
