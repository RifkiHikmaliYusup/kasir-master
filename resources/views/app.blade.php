<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f3f6f4">
    <title>{{ config('app.name', 'Kasir') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
</head>
<body>
    <div id="app"></div>
    <script>
        window.kasirUser = @json([
            'name' => auth()->user()->name,
            'role' => auth()->user()->role?->name,
        ]);
        window.csrfToken = @json(csrf_token());
    </script>
</body>
</html>
