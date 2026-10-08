@if ($builder->hasPagination())
    @php
        $perPageModel = $builder->name ? "dataTableStates.{$builder->name}.perPage" : 'dataTableStates.perPage';
        $pageModel = $builder->name ? "dataTableStates.{$builder->name}.page" : 'dataTableStates.page';
        $hasPerPageOptions = $builder->hasPerPageOptions();
    @endphp
    <div class="flex items-center justify-between gap-2">
        @php
            $currentPage = method_exists($rows, 'currentPage') ? max(1, (int) $rows->currentPage()) : 1;
            $lastPage = method_exists($rows, 'lastPage') ? max(1, (int) $rows->lastPage()) : 1;
            $onFirstPage = method_exists($rows, 'onFirstPage') ? $rows->onFirstPage() : false;
            $hasMorePages = method_exists($rows, 'hasMorePages') ? $rows->hasMorePages() : true;
        @endphp
        @if (method_exists($rows, 'total'))
            {{-- "Page [2] of 3 · [15] per page · 40 results": the inputs are a page number and a page size, never a range of rows. --}}
            <div class="flex items-center gap-2">
                <span>{{ __('Page') }}</span>
                <tk:input
                    wire:model.live="{{ $pageModel }}"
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
                <span>
                    {{ $rows->total() }}
                    {!! trans_choice('pagination.results', $rows->total()) !!}
                </span>
            </div>
        @endif
        <div class="flex items-center gap-2 justify-between">
            <tk:button
                :aria-disabled="$onFirstPage"
                :aria-hidden="$onFirstPage"
                :disabled="$onFirstPage"
                rel="prev"
                action="pageNamedDataTableBy({{ Js::from($builder->key) }}, {{ Js::from($currentPage - 1) }})"
                icon="chevron-left"
                tooltip="pagination.previous"
            />
            <tk:button
                :aria-disabled="!$hasMorePages"
                :aria-hidden="!$hasMorePages"
                :disabled="!$hasMorePages"
                rel="next"
                action="pageNamedDataTableBy({{ Js::from($builder->key) }}, {{ Js::from($currentPage + 1) }})"
                icon="chevron-right"
                tooltip="pagination.next"
            />
        </div>
    </div>
@endif
