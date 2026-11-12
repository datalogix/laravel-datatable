@php
    $visibleActions = collect();

    $actionRoutes = [];

    // Each action's route is worked out once per row: it may run user closures (a route built from the row), and the
    // button needs it in more than one place. A link the row can't make (an empty route parameter, an unsafe URL, a
    // route name that isn't registered) leaves the action out rather than showing a button that goes nowhere.
    foreach ($builder->actions() as $candidateAction) {
        if (! $candidateAction->isVisible($row) || ! $candidateAction->isAuthorized($row) || ! $candidateAction->isRunnable()) {
            continue;
        }

        $actionRoutes[$candidateAction->name()] = $candidateAction->resolveUrl($row);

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
        $isDanger = $action->isDanger();
        $runCall = 'runDataTableAction('.Js::from($builder->key).', '.Js::from($action->name()).', '.Js::from($recordKey).')';

        // The click reaches $wire.runDataTableAction() through Alpine (directly, or from inside askConfirm's callback),
        // never through a wire:click attribute tk:button's `loading` could infer a wire:target from on its own.
        // Without one, wire:loading fires for ANY request the component makes, lighting up every row's button.
        $wireTarget = ['wire:target' => $runCall];

        if (! $href && ! $confirmMessage) {
            return $wireTarget + ['x-on:click' => "\$wire.{$runCall}"];
        }

        if ($href && ! $confirmMessage) {
            return [];
        }

        // Once confirmed, the link goes where tk:element would have sent it: a new tab for target="_blank", a page load
        // for a file or another site, Livewire.navigate otherwise. It gets no wire:navigate of its own (navigate: false),
        // which Livewire runs on mousedown, before this click could ask anything.
        $navigable = ($action->attributes()['target'] ?? null) !== '_blank'
            && ! preg_match('/\.(?!html?$|php$)[a-z0-9]{2,5}$/i', (string) parse_url((string) $href, PHP_URL_PATH));
        $follow = "((el) => el.target === '_blank' ? window.open(el.href, '_blank', 'noopener') : (".Js::from($navigable).' && el.origin === window.location.origin ? Livewire.navigate(el.href) : window.location.assign(el.href)))($el)';

        $onClick = $href
            ? 'askConfirm('.Js::from($confirmMessage).", () => {$follow}, ".Js::from($isDanger).')'
            : 'askConfirm('.Js::from($confirmMessage).", () => \$wire.{$runCall}, ".Js::from($isDanger).')';

        // A confirmed href navigates instead of calling the wire method, so it has no request to scope to.
        return ($href ? ['navigate' => false] : $wireTarget) + [$href ? 'x-on:click.prevent' : 'x-on:click' => $onClick];
    };
@endphp
@if ($asDropdown)
    <tk:button.menu
        size="sm"
        :items="$visibleActions->map(fn ($action) => [
            'href' => $actionRoutes[$action->name()],
            'label' => $action->getLabel($row),
            'icon' => $action->getIcon($row),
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
            :label="$action->getLabel($row)"
            :icon="$action->getIcon($row)"
            :attributes="TALLKit::attributesMerge($actionClickAttributes($action), $action->attributesBag())"
        />
    @endforeach
@endif
