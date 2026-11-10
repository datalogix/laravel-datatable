@php
    $loading = $builder->getLoadingIndicator();
    $booting = $loading && ($builder->hasColumnToggle() || $builder->hasColumnDraggable() || $builder->hasColumnResizable() || $builder->hasColumnPinnable());
    $stateModel = $builder->name ? "dataTableStates.{$builder->name}" : 'dataTableStates';

    // This table's own properties: a wire:target on a path only matches its own table.
    $targets = [
        "{$stateModel}.page",
        "{$stateModel}.perPage",
    ];

    // Methods every table of the component shares, told apart by their first argument, the table key. A
    // wire:target on a method name alone would light up every table; with arguments it must match all of them.
    $actions = ['sortNamedDataTableBy', 'pageNamedDataTableBy', 'resetNamedDataTableFilters', 'runAction', 'runBulkAction'];
@endphp
@if ($loading)
    <div
        wire:loading.flex.delay.short
        wire:target="{{ implode(',', $targets) }}"
        class="absolute inset-0 z-1000 hidden h-full w-full items-center justify-center rounded bg-white/70 dark:bg-zinc-900/70"
    >
        <tk:loading :variant="$loading" />
    </div>
    {{-- Same overlay for this table's actions, after the same short delay as wire:loading.delay.short (150ms). --}}
    <div
        x-data="{
            pending: 0,
            shown: false,
            timer: null,
            stop: null,
            init() {
                this.stop = $wire.$intercept(({ action, onFinish }) => {
                    if (! {{ Js::from($actions) }}.includes(action.name) || action.params[0] !== {{ Js::from($builder->key) }}) return

                    this.pending++
                    this.timer ??= setTimeout(() => this.shown = this.pending > 0, 150)

                    onFinish(() => {
                        if (--this.pending > 0) return

                        clearTimeout(this.timer)
                        this.timer = null
                        this.shown = false
                    })
                })
            },
            destroy() {
                this.stop?.()
            },
        }"
        x-show="shown"
        x-cloak
        class="absolute inset-0 z-1000 flex h-full w-full items-center justify-center rounded bg-white/70 dark:bg-zinc-900/70"
        style="display: none"
    >
        <tk:loading :variant="$loading" />
    </div>
@endif
@if ($booting)
    {{-- Covers the table until the table has applied the stored column visibility, order and widths (it says so with table-ready). wire:ignore keeps morphs from bringing it back. --}}
    <div
        wire:ignore
        x-show="! ready"
        class="absolute inset-0 z-1000 flex h-full w-full items-start justify-center rounded bg-white pt-32 dark:bg-zinc-900"
    >
        <tk:loading :variant="$loading" />
    </div>
@endif
