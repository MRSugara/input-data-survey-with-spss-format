<div>
    <x-survey-nav :survey="$survey" active="team" />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        <form wire:submit="add" class="self-start rounded-lg border border-stone-200 bg-white p-4">
            <h2 class="text-sm font-semibold">Tambah anggota</h2>
            <p class="mt-1 text-xs text-stone-500">
                Anggota masuk dengan akunnya sendiri dan langsung melihat survei ini di daftarnya.
                Orangnya harus sudah punya akun.
            </p>

            <label class="mt-3 block text-sm font-medium text-stone-700" for="t-email">Email akun</label>
            <input
                id="t-email"
                type="email"
                wire:model="email"
                autofocus
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
            >
            @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

            <label class="mt-3 block text-sm font-medium text-stone-700" for="t-role">Peran</label>
            <select
                id="t-role"
                wire:model="role"
                class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
            >
                <option value="entry">Penginput: hanya layar Input</option>
                <option value="manager">Pengelola: semua tab kecuali Tim</option>
            </select>
            @error('role') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

            <button type="submit" class="mt-4 rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
                Tambahkan
            </button>

            <p class="mt-3 text-xs text-stone-500">
                Penginput tidak bisa mengubah soal, melihat hasil, maupun mengunduh data. Hanya pemilik yang bisa mengatur tim,
                mengganti nama, dan menghapus survei.
            </p>
        </form>

        <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
            <table class="w-full text-sm">
                <thead class="border-b border-stone-200 bg-stone-50 text-left text-xs text-stone-500">
                    <tr>
                        <th class="px-4 py-2 font-medium">Nama</th>
                        <th class="px-4 py-2 font-medium">Peran</th>
                        <th class="px-4 py-2 text-right font-medium">Responden diinput</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    <tr>
                        <td class="px-4 py-2">
                            {{ $owner?->name }}
                            <span class="block text-xs text-stone-400">{{ $owner?->email }}</span>
                        </td>
                        <td class="px-4 py-2 text-stone-600">Pemilik</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $entered[$owner?->id] ?? 0 }}</td>
                        <td class="px-4 py-2"></td>
                    </tr>
                    @foreach ($members as $member)
                        <tr wire:key="member-{{ $member->id }}">
                            <td class="px-4 py-2">
                                {{ $member->name }}
                                <span class="block text-xs text-stone-400">{{ $member->email }}</span>
                            </td>
                            <td class="px-4 py-2">
                                <select
                                    wire:change="changeRole({{ $member->id }}, $event.target.value)"
                                    aria-label="Peran {{ $member->name }}"
                                    class="rounded-md border border-stone-300 bg-white px-2 py-1 text-sm focus:border-teal-600 focus:outline-none"
                                >
                                    <option value="entry" @selected($member->pivot->role === 'entry')>Penginput</option>
                                    <option value="manager" @selected($member->pivot->role === 'manager')>Pengelola</option>
                                </select>
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $entered[$member->id] ?? 0 }}</td>
                            <td class="px-4 py-2 text-right">
                                <button
                                    type="button"
                                    wire:click="remove({{ $member->id }})"
                                    wire:confirm="Keluarkan {{ $member->name }} dari survei ini? Jawaban yang sudah diinputnya tetap ada."
                                    class="text-stone-400 hover:text-red-600"
                                >Keluarkan</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($members->isEmpty())
                <p class="border-t border-stone-100 px-4 py-6 text-center text-sm text-stone-500">Belum ada anggota. Survei ini hanya bisa dibuka oleh pemiliknya.</p>
            @endif
        </div>
    </div>
</div>
