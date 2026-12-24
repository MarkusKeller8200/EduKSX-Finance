<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Finance: Budget und Kostenkontrolle nach HRM2 für Schulen.">
        <title inertia>{{ config('app.name') }}</title>
        @include('partials.color-scheme')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="bg-background text-foreground font-sans antialiased">
        @inertia
    </body>
</html>
