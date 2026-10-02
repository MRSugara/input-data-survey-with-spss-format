<div>
    <x-survey-nav :survey="$survey" active="respondents" />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        <div class="space-y-4 self-start">
            <form wire:submit="import" class="rounded-lg border border-stone-200 bg-white p-4">
                <h2 class="text-sm font-semibold">Tambah atau lengkapi responden</h2>
                <p class="mt-1 text-xs text-stone-500">
                    Tempel dari Excel, satu responden per baris. Kalau baris pertama berisi judul kolom
                    (harus ada <span class="font-medium text-stone-700">Nama</span>), tiap kolom dikenali dari judulnya:
                    kolom baru otomatis ditambahkan, dan responden yang sudah ada dilengkapi, bukan digandakan.
                </p>
                <p class="mt-1 text-xs text-stone-500">Tanpa judul: nama saja, atau kode lalu nama.</p>
                <textarea
                    wire:model="bulkText"
                    rows="9"
                    placeholder="No. RM&#9;Nama&#9;Komplikasi&#10;357322&#9;SUBAIRI&#9;HT"
                    class="mt-3 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-xs focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                ></textarea>
                @error('bulkText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                <button type="submit" class="mt-2 rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
                    Proses
                </button>
                @if ($notice)
                    <p class="mt-2 text-sm text-teal-700">{{ $notice }}</p>
                @endif
            </form>

            <div class="rounded-lg border border-stone-200 bg-white p-4">
                <h2 class="text-sm font-semibold">Kolom tambahan</h2>
                <p class="mt-1 text-xs text-stone-500">
                    Keterangan responden di luar kode dan nama, misalnya komplikasi atau alamat. Ikut tampil saat input dan ikut diunduh.
                </p>

                <ul class="mt-3 space-y-1.5">
                    @foreach ($fields as $field)
                        <li wire:key="field-{{ $field->id }}" class="flex items-center gap-2">
                            <input
                                type="text"
                                value="{{ $field->name }}"
                                wire:change="renameField({{ $field->id }}, $event.target.value)"
                                aria-label="Nama kolom"
                                class="w-full rounded-md border border-stone-300 px-2.5 py-1.5 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                            >
                            <button
                                type="button"
                                wire:click="deleteField({{ $field->id }})"
                                wire:confirm="Hapus kolom &quot;{{ $field->name }}&quot; beserta isinya di semua responden?"
                                class="shrink-0 text-sm text-stone-400 hover:text-red-600"
                            >Hapus</button>
                        </li>
                    @endforeach
                </ul>

                <form wire:submit="addField" class="mt-2 flex gap-2">
                    <input
                        type="text"
                        wire:model="newField"
                        placeholder="Nama kolom baru"
                        class="w-full rounded-md border border-stone-300 px-2.5 py-1.5 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                    >
                    <button type="submit" class="shrink-0 rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-50">Tambah</button>
                </form>
                @error('newField') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="min-w-0">
            <div class="flex items-center justify-between gap-4">
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Cari nama, kode, atau isi kolom"
                    class="w-full max-w-xs rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                >
                <p class="shrink-0 text-sm text-stone-500">{{ $done }} / {{ $total }} terinput</p>
            </div>

            <div class="mt-3 overflow-x-auto rounded-lg border border-stone-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-stone-200 bg-stone-50 text-left text-xs text-stone-500">
                        <tr>
                            <th class="px-4 py-2 font-medium">Kode</th>
                            <th class="px-4 py-2 font-medium">Nama</th>
                            @foreach ($fields as $field)
                                <th class="px-4 py-2 font-medium">{{ $field->name }}</th>
                            @endforeach
                            <th class="px-4 py-2 font-medium">Status</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @forelse ($respondents as $respondent)
                            @if ($editingId === $respondent->id)
                                <tr wire:key="respondent-{{ $respondent->id }}-edit" class="bg-teal-50/50">
                                    <td class="px-2 py-2 align-top">
                                        <input type="text" wire:model="editCode" wire:keydown.enter="saveRespondent" aria-label="Kode" class="w-24 rounded-md border border-stone-300 px-2 py-1 font-mono text-xs focus:border-teal-600 focus:outline-none">
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <input type="text" wire:model="editName" wire:keydown.enter="saveRespondent" aria-label="Nama" class="w-full min-w-40 rounded-md border border-stone-300 px-2 py-1 text-sm focus:border-teal-600 focus:outline-none">
                                        @error('editName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    @foreach ($fields as $field)
                                        <td class="px-2 py-2 align-top">
                                            <input type="text" wire:model="editExtra.{{ $field->id }}" wire:keydown.enter="saveRespondent" aria-label="{{ $field->name }}" class="w-full min-w-28 rounded-md border border-stone-300 px-2 py-1 text-sm focus:border-teal-600 focus:outline-none">
                                        </td>
                                    @endforeach
                                    <td colspan="2" class="whitespace-nowrap px-4 py-2 text-right align-top">
                                        <button type="button" wire:click="saveRespondent" class="rounded-md bg-teal-700 px-3 py-1 text-xs font-medium text-white hover:bg-teal-800">Simpan</button>
                                        <button type="button" wire:click="cancelEdit" class="ml-1 text-xs text-stone-500 hover:text-stone-900">Batal</button>
                                    </td>
                                </tr>
                            @else
                                <tr wire:key="respondent-{{ $respondent->id }}">
                                    <td class="px-4 py-2 font-mono text-xs text-stone-500">{{ $respondent->code }}</td>
                                    <td class="px-4 py-2">{{ $respondent->name }}</td>
                                    @foreach ($fields as $field)
                                        <td class="px-4 py-2 text-stone-600">{{ $respondent->extra[$field->id] ?? '' }}</td>
                                    @endforeach
                                    <td class="whitespace-nowrap px-4 py-2">
                                        @if ($respondent->response)
                                            <span class="text-teal-700">Terinput</span>
                                            <span class="text-xs text-stone-400">
                                                {{ $respondent->response->updated_at->timezone('Asia/Jakarta')->format('d/m H:i') }}{{ $respondent->response->enteredBy ? ' · '.$respondent->response->enteredBy->name : '' }}
                                            </span>
                                        @else
                                            <span class="text-stone-400">Belum</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right text-stone-400">
                                        <button type="button" wire:click="edit({{ $respondent->id }})" class="hover:text-teal-700">Ubah</button>
                                        <span class="px-1">·</span>
                                        @if ($respondent->response)
                                            <button
                                                type="button"
                                                wire:click="clearResponse({{ $respondent->id }})"
                                                wire:confirm="Hapus jawaban {{ $respondent->name }}? Namanya tetap ada di daftar."
                                                class="hover:text-red-600"
                                            >Hapus jawaban</button>
                                            <span class="px-1">·</span>
                                        @endif
                                        <button
                                            type="button"
                                            wire:click="delete({{ $respondent->id }})"
                                            wire:confirm="Hapus {{ $respondent->name }} dari daftar{{ $respondent->response ? ' beserta jawabannya' : '' }}?"
                                            class="hover:text-red-600"
                                        >Hapus</button>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ 4 + $fields->count() }}" class="px-4 py-8 text-center text-stone-500">
                                    {{ $search !== '' ? 'Tidak ada yang cocok.' : 'Belum ada responden.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">{{ $respondents->links() }}</div>
        </div>
    </div>
</div>
