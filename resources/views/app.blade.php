<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="dark light">

        <title inertia>{{ config('app.name', 'Intelligent Wishlist') }}</title>

        {{-- Apply the saved theme before first paint to avoid a flash --}}
        <script>
            (function () {
                var saved = localStorage.getItem('iw-theme') || @json(auth()->user()?->preferences()->theme ?? 'dark');
                var theme = saved === 'system' ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : saved;
                document.documentElement.setAttribute('data-bs-theme', theme);
            })();
        </script>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=poppins:300,400,500,600,700&display=swap" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
