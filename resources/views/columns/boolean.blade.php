<tk:icon
    name="{{ $value === null ? 'minus' : ($value ? 'check' : 'times') }}"
    class="{{ $value === null ? 'text-gray-400' : ($value ? 'text-green-500' : 'text-red-500') }}"
/>
