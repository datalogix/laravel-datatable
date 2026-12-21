@if ($user = $column->getUser($value, $row))
    <tk:avatar.profile
        :user="$user"
        :size="$column->getSize()"
        :logo="$column->isLogo()"
        :attributes="new \Illuminate\View\ComponentAttributeBag([...$column->getSubtitleProps($user, $row), ...$column->getImageProps($user, $row)])"
    />
@endif
