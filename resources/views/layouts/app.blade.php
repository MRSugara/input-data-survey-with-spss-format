<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Input Data Cepat' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 font-sans text-stone-900 antialiased">
    <header class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
            <a href="{{ route('surveys.index') }}" class="text-sm font-semibold tracking-tight">
                Input Data Cepat
            </a>
            @auth
                <div class="flex items-center gap-4 text-sm text-stone-500">
                    <a href="{{ route('surveys.index') }}" class="hover:text-stone-900">Semua survei</a>
                    <form method="POST" action="{{ route('logout') }}" class="flex items-center gap-2">
                        @csrf
                        <span class="text-stone-400">{{ auth()->user()->name }}</span>
                        <button type="submit" class="hover:text-stone-900">Keluar</button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-6">
        {{ $slot }}
    </main>
</body>
</html>
