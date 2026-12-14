@php
    // The table's page lives in its state, not in Livewire's WithPagination: every button goes through pageDataTableTo().
    $pageAction = 'pageDataTableTo('.Js::from($builder->key).', :page)';
    $perPageOptions = $builder->hasPerPageOptions() ? $builder->getPerPageOptions() : null;
    $perPageName = $builder->name ? 'dataTableStates.'.$builder->name.'.perPage' : 'dataTableStates.perPage';
@endphp
@if ($builder->isPaginated() && $builder->hasSimplePagination())
    {{-- "Page 2 · [15]", then previous and next: no total, which isn't known. tallkit's simple pagination has only the buttons. --}}
    @if ($rows->hasPages() || ($perPageOptions && $rows->isNotEmpty()))
        <div class="flex items-center justify-between gap-3">
            <div class="flex shrink-0 items-center gap-3">
                <tk:text :label="__('Page :page', ['page' => TALLKit::formatNumber($rows->currentPage())])" />

                @if ($perPageOptions)
                    <tk:pagination.per-page
                        :paginator="$rows"
                        :action="$pageAction"
                        :options="$perPageOptions"
                        :name="$perPageName"
                    />
                @endif
            </div>

            <tk:pagination
                :paginator="$rows"
                :action="$pageAction"
                :total="false"
                :scroll-to="false"
                :separator="false"
                container:class="p-0"
            />
        </div>
    @endif
@elseif ($builder->isPaginated())
    <tk:pagination
        :paginator="$rows"
        :action="$pageAction"
        :per-page="$perPageOptions"
        :per-page-name="$perPageName"
        {{-- "Page [2] of 3 · [15] · 40 results": the page and the page size say where the reader is, no range of rows. --}}
        total="count"
        :scroll-to="false"
        :separator="false"
        jump
        container:class="p-0"
    />
@endif
