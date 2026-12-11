@php
    $visibleActions = collect();

    $actionRoutes = [];

    // Each action's route is worked out once per row: it may run user closures (a route built from the row), and the
    // button needs it in more than one place. A link the row can't make (an empty route parameter, an unsafe URL, a
    // route name that isn't registered) leaves the action out rather than showing a button that goes nowhere.
    foreach ($builder->getActions() as $candidateAction) {
        if (! $candidateAction->isVisible($row) || ! $candidateAction->isAuthorized($row) || ! $candidateAction->isRunnable()) {
            continue;
        }

        $actionRoutes[$candidateAction->getName()] = $candidateAction->getUrl($row);

        if ($actionRoutes[$candidateAction->getName()] !== null || ! $candidateAction->hasUrl()) {
            $visibleActions->push($candidateAction);
        }
    }

    $actionRoutes = collect($actionRoutes);
    $asDropdown = $builder->shouldUseActionsDropdownForCount($visibleActions->count());
@endphp
@if ($asDropdown)
    <tk:button.menu
        size="sm"
        :items="$visibleActions->map(fn ($action) => [
            'href' => $actionRoutes[$action->getName()],
            'label' => $action->getLabel($row),
            'icon' => $action->getIcon($row),
            ...$action->clickAttributes($builder, $row, $actionRoutes[$action->getName()]),
        ] + $action->getAttributes())"
    />
@else
    @foreach ($visibleActions as $action)
        {{-- A link navigates instead of calling the component: no request of its own to show loading for. --}}
        <tk:button
            size="sm"
            :loading="! $actionRoutes[$action->getName()]"
            :href="$actionRoutes[$action->getName()]"
            :label="$action->getLabel($row)"
            :icon="$action->getIcon($row)"
            :attributes="TALLKit::attributesMerge($action->clickAttributes($builder, $row, $actionRoutes[$action->getName()]), $action->getAttributesBag())"
        />
    @endforeach
@endif
