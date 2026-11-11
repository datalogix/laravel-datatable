@if ($user = $column->user($value, $row))
    <tk:avatar.profile :user="$user" />
@endif
