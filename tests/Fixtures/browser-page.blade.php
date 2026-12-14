{{-- A whole page around one component, for the browser tests: Livewire and tallkit inject their scripts into it. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Data table</title>
    {{-- No Tailwind build here: without its classes the handle that resizes a column has no size to be grabbed by. --}}
    <style>
        th {
            position: relative;
        }
        th [role='separator'] {
            position: absolute;
            inset: 0 0 0 auto;
            width: 6px;
        }
    </style>
</head>
<body>
    @livewire($component)
    {{-- What tk:html puts on an app's page: the dialog tallkit.confirm() asks through. --}}
    <tk:confirm />
</body>
</html>
