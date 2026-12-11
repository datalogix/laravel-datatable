@if ($column->hasAvatars())
    {{-- The names as tallkit avatars: their initials, the name as accessible name, a "+N" past the limit. --}}
    @if (filled($value))
        <tk:avatar.group :items="array_values((array) $value)" :max="$column->getLimit()" size="sm" />
    @endif
@elseif (($items = $column->getItems($value))->isNotEmpty())
    {{-- tallkit's badges: limit() of them and a "+N" for the rest. --}}
    <tk:badge.group :items="$items" :max="$column->getLimit()" :color="$column->getColor()" />
@endif
