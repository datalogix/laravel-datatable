@if ($value === null)
    <tk:icon name="minus" class="text-gray-400" />
@else
    <tk:icon
        name="{{ $value ? 'check' : 'times' }}"
        class="{{ $value ? 'text-green-500' : 'text-red-500' }}"
        aria-label="{{ $value ? __('Yes') : __('No') }}"
    />
@endif
