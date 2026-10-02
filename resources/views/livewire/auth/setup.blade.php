<div class="mx-auto mt-10 max-w-sm">
    <h1 class="text-xl font-semibold tracking-tight">Buat akun pertama</h1>
    <p class="mt-1 text-sm text-stone-500">
        Aplikasi ini berisi data responden, jadi sekarang perlu login. Buat akun Anda di sini; halaman ini hanya muncul sekali.
    </p>

    <form wire:submit="create" class="mt-5 rounded-lg border border-stone-200 bg-white p-4">
        <label class="block text-sm font-medium text-stone-700" for="name">Nama</label>
        <input
            id="name"
            type="text"
            wire:model="name"
            autocomplete="name"
            autofocus
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <label class="mt-3 block text-sm font-medium text-stone-700" for="email">Email</label>
        <input
            id="email"
            type="email"
            wire:model="email"
            autocomplete="username"
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <label class="mt-3 block text-sm font-medium text-stone-700" for="password">Kata sandi <span class="font-normal text-stone-400">(minimal 8 karakter)</span></label>
        <input
            id="password"
            type="password"
            wire:model="password"
            autocomplete="new-password"
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <label class="mt-3 block text-sm font-medium text-stone-700" for="password_confirmation">Ulangi kata sandi</label>
        <input
            id="password_confirmation"
            type="password"
            wire:model="password_confirmation"
            autocomplete="new-password"
            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >

        <button type="submit" class="mt-4 w-full rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
            Buat akun dan masuk
        </button>
    </form>
</div>
