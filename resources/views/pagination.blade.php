@if ($builder->hasPagination())
    @php
        $perPageModel = $builder->name ? "dataTableStates.{$builder->name}.perPage" : 'dataTableStates.perPage';
        $pageModel = $builder->name ? "dataTableStates.{$builder->name}.page" : 'dataTableStates.page';
        $hasPerPageOptions = $builder->hasPerPageOptions();
    @endphp
    <nav aria-label="{{ __('Table pagination') }}" class="flex flex-wrap items-center justify-between gap-2">
        @php
            $currentPage = method_exists($rows, 'currentPage') ? max(1, (int) $rows->currentPage()) : 1;
            $lastPage = method_exists($rows, 'lastPage') ? max(1, (int) $rows->lastPage()) : 1;
            $onFirstPage = method_exists($rows, 'onFirstPage') ? $rows->onFirstPage() : false;
            $hasMorePages = method_exists($rows, 'hasMorePages') ? $rows->hasMorePages() : true;
        @endphp
        @if (method_exists($rows, 'total'))
            {{-- "Page [2] of 3 · [15] per page · 40 results": the inputs are a page number and a page size, never a range of rows. --}}
            <div class="flex flex-wrap items-center gap-2">
                <span>{{ __('Page') }}</span>
                {{-- Sent on change (blur, Enter, the arrows), not while typing: an emptied field would go to the first page. --}}
                <tk:input
                    wire:model.live.change="{{ $pageModel }}"
                    :label="false"
                    aria-label="{{ __('Page') }}"
                    type="number"
                    min="1"
                    max="{{ $lastPage }}"
                    size="sm"
                    class="w-16"
                />
                <span>{{ __('of') }} {{ $lastPage }}</span>
                <span aria-hidden="true">·</span>
                @if ($hasPerPageOptions)
                    <tk:select
                        wire:model.live="{{ $perPageModel }}"
                        :label="false"
                        aria-label="{{ __('Items per page') }}"
                        :placeholder="false"
                        :options="$builder->availablePerPageOptions()"
                        size="sm"
                        class="w-20"
                    />
                @else
                    <span>{{ method_exists($rows, 'perPage') ? $rows->perPage() : $state->perPage }}</span>
                @endif
                <span>{{ __('per page') }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ \Datalogix\DataTable\Support\NumberFormat::count($rows->total()) }} {{ trans_choice('result|results', $rows->total()) }}</span>
            </div>
        @endif
        <div class="flex items-center justify-between gap-2">
            <tk:button
                :disabled="$onFirstPage"
                action="pageDataTableTo({{ Js::from($builder->key) }}, {{ Js::from($currentPage - 1) }})"
                icon="chevron-left"
                tooltip="Previous page"
            />
            <tk:button
                :disabled="! $hasMorePages"
                action="pageDataTableTo({{ Js::from($builder->key) }}, {{ Js::from($currentPage + 1) }})"
                icon="chevron-right"
                tooltip="Next page"
            />
        </div>
    </nav>
@endif
