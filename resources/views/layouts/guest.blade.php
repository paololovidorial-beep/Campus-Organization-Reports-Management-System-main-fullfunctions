<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="guest-shell font-sans text-gray-900 antialiased">
        <div class="guest-shell__frame flex min-h-screen flex-col items-center justify-center px-4 py-8 sm:py-12">
            <div class="guest-shell__brand">
                <a href="/">
                    <x-application-logo class="w-20 h-20 fill-current text-gray-500" />
                </a>
            </div>

            <div class="guest-shell__card mt-6 w-full overflow-hidden bg-white px-6 py-6 sm:max-w-md sm:px-8">
                {{ $slot }}
            </div>
        </div>
        <x-flash-messages />
    </body>
</html>
