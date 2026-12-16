<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1C1512">
    <script>
        try {
            if (localStorage.getItem('folio-theme') === 'light') {
                document.documentElement.dataset.theme = 'light';
                document.querySelector('meta[name="theme-color"]').content = '#f7f1e7';
            }
        } catch {
            // Use the default palette when browser storage is unavailable.
        }
    </script>
    <title inertia>{{ config('app.name') }}</title>
    @vite('resources/js/app.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
