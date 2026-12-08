<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#FDFBF7">

    <title>{{ $title ?? 'TUT.EDU — Learn. Build. Share.' }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>

<body class="min-h-screen overflow-x-hidden bg-tut-background font-sans text-tut-ink antialiased selection:bg-tut-accent selection:text-tut-ink">

    {{ $slot }}

    @livewireScripts
    @stack('scripts')

</body>
</html>