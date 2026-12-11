{{-- A whole page around one component, for the browser tests: Livewire and tallkit inject their scripts into it. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Data table</title>
</head>
<body>
    @livewire($component)
    {{-- What tk:html puts on an app's page: the dialog tallkit.confirm() asks through. --}}
    <tk:confirm />
</body>
</html>
