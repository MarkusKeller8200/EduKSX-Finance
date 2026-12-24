{{-- Zweiten Faktor bestätigen (Core Auth\StepUp), Gestaltung wie die Anmeldung --}}
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Zweiten Faktor bestätigen · EduKSX-Finance</title>
    @include('partials.color-scheme')
    @vite(['resources/css/app.css'])
</head>
<body class="bg-background text-foreground grid min-h-dvh place-items-center p-4">
<main class="bg-card w-full max-w-sm rounded-xl border p-6 shadow-sm">
    <h1 class="text-xl font-semibold">Zweiten Faktor bestätigen</h1>
    <p class="text-muted-foreground mt-2 text-sm">Bitte den sechsstelligen Code aus der Authenticator-App oder einen Wiederherstellungscode eingeben.</p>
    @if (session('status'))
        <p role="status" class="mt-3 text-sm">{{ session('status') }}</p>
    @endif
    <form method="post" action="{{ $action }}" class="mt-5 grid gap-2">
        @csrf
        <label for="code" class="text-sm font-medium">Code</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" maxlength="20" required autofocus
               class="border-input bg-background focus-visible:ring-ring h-11 rounded-md border px-3 text-lg tracking-widest outline-none focus-visible:ring-2"
               @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
        @error('code')
            <p id="code-error" role="alert" class="text-destructive text-sm">{{ $message }}</p>
        @enderror
        <button type="submit" class="bg-primary text-primary-foreground hover:bg-primary/90 mt-3 h-11 rounded-md px-4 text-sm font-medium">Bestätigen</button>
    </form>
    <form method="post" action="/abmelden" class="mt-3">
        @csrf
        <button type="submit" class="text-muted-foreground h-11 w-full text-sm underline underline-offset-4">Abmelden</button>
    </form>
</main>
</body>
</html>
