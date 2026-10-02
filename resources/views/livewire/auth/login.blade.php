<div class="mx-auto mt-10 max-w-sm">
    <h1 class="text-xl font-semibold tracking-tight">Masuk</h1>
    <p class="mt-1 text-sm text-stone-500">Data responden hanya bisa dibuka setelah masuk.</p>

    <form wire:submit="login" class="mt-5 rounded-lg border border-stone-200 bg-white p-4">
        <label class="block text-sm font-medium text-stone-700" for="email">Email</label>
        <input
            id="email"
            type="email"
            wire:model="email"
            autocomplete="username"
            autofocus
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <label class="mt-3 block text-sm font-medium text-stone-700" for="password">Kata sandi</label>
        <input
            id="password"
            type="password"
            wire:model="password"
            autocomplete="current-password"
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <button type="submit" class="mt-4 w-full rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
            Masuk
        </button>
    </form>

    <p class="mt-3 text-center text-sm text-stone-500">
        Belum punya akun? <a href="{{ route('register') }}" class="font-medium text-teal-700 hover:underline">Buat akun</a>
    </p>
</div>
