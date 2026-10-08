@props(['builder', 'row'])
@php

$visibleActions = collect();

foreach ($builder->actions() as $candidateAction) {
    if ($candidateAction->isVisible($row) && $candidateAction->isAuthorized($row)) {
        $visibleActions->push($candidateAction);
    }
}

$recordKey = $builder->recordKey($row);

// Each action's route and confirm message are worked out once per row: they may run user closures (a route
// built from the row, a message naming it), and the button needs them in more than one place.
$actionRoutes = $visibleActions->mapWithKeys(fn ($action) => [$action->name() => $action->generateRoute($row)]);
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

    $onClick = $href
        ? 'askConfirm(' . Js::from($confirmMessage) . ', () => Livewire.navigate(' . Js::from($href) . '), ' . Js::from($isDanger) . ')'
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
            'label' => $action->label(),
            'icon' => $action->iconName(),
            ...$actionClickAttributes($action),
        ] + $action->attributes())"
    />
@else
    @foreach ($visibleActions as $action)
        <tk:button
            size="sm"
            loading
            :href="$actionRoutes[$action->name()]"
            :label="$action->label()"
            :icon="$action->iconName()"
            :attributes="TALLKit::attributes($actionClickAttributes($action), $action->attributesBag())"
        />
    @endforeach
@endif
