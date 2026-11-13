@if ($value === null)
    <tk:icon name="minus" class="text-zinc-400" />
@else
    <tk:icon
        name="{{ $value ? 'check' : 'close' }}"
        class="{{ $value ? 'text-green-500' : 'text-red-500' }}"
        aria-label="{{ $value ? __('Yes') : __('No') }}"
    />
@endif
