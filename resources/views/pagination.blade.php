@if ($builder->isPaginated())
    {{-- The table's page lives in its state, not in Livewire's WithPagination: every button goes through pageDataTableTo(). --}}
    <tk:pagination
        :paginator="$rows"
        :action="'pageDataTableTo(' . Js::from($builder->key) . ', :page)'"
        :per-page="$builder->hasPerPageOptions() ? $builder->getPerPageOptions() : null"
        :per-page-name="$builder->name ? 'dataTableStates.' . $builder->name . '.perPage' : 'dataTableStates.perPage'"
        {{-- "Page [2] of 3 · [15] · 40 results": the page and the page size say where the reader is, no range of rows. --}}
        total="count"
        :scroll-to="false"
        :separator="false"
        jump
        container:class="p-0"
    />
@endif
