@props(['builder', 'row'])
@php

$visibleActions = collect();

foreach ($builder->actions() as $candidateAction) {
    if ($candidateAction->isVisible($row)) {
        $visibleActions->push($candidateAction);
    }
}

$recordKey = $builder->recordKey($row);
$asDropdown = $builder->shouldUseActionsDropdownForCount($visibleActions->count());

@endphp
@if ($asDropdown)
    <tk:button.menu
        size="sm"
        :items="$visibleActions->map(fn ($action) => [
            'action' => 'runAction(' . Js::from($builder->key) . ', ' . Js::from($action->name()) . ', ' . Js::from($recordKey) . ')',
            'href' => $action->generateRoute($row),
            'wire:confirm' => $action->getConfirmMessage($row),
            'label' => $action->label(),
            'icon' => $action->iconName(),
        ] + $action->attributes())"
    />
@else
    @foreach ($visibleActions as $action)
        <tk:button
            size="sm"
            action="runAction({{ Js::from($builder->key) }}, {{ Js::from($action->name()) }}, {{ Js::from($recordKey) }})"
            :href="$action->generateRoute($row)"
            :wire:confirm="$action->getConfirmMessage($row)"
            :label="$action->label()"
            :icon="$action->iconName()"
            :attributes="$action->attributesBag()"
        />
    @endforeach
@endif
