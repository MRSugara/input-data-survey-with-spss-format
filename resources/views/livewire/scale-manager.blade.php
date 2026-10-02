<div>
    <x-survey-nav :survey="$survey" active="scales" />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        <form wire:submit="save" class="self-start rounded-lg border border-stone-200 bg-white p-4">
            <h2 class="text-sm font-semibold">{{ $editingId ? 'Ubah skala' : 'Tambah skala' }}</h2>
            <p class="mt-1 text-xs text-stone-500">
                Skala menjumlahkan skor beberapa soal menjadi satu skor total, misalnya tingkat pengetahuan atau kepatuhan.
            </p>

            <label class="mt-3 block text-sm font-medium text-stone-700" for="s-name">Nama skala</label>
            <input
                id="s-name"
                type="text"
                wire:model="name"
                placeholder="mis. Health Literacy"
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
            >
            @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

            <div class="mt-3 grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-stone-700" for="s-questions">Nomor soal</label>
                    <input
                        id="s-questions"
                        type="text"
                        wire:model="questionsText"
                        placeholder="10-25"
                        class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                    >
                </div>
                <div>
                    <label class="block text-sm font-medium text-stone-700" for="s-variable">Nama variabel</label>
                    <input
                        id="s-variable"
                        type="text"
                        wire:model="variable"
                        placeholder="opsional, mis. hl"
                        class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                    >
                </div>
            </div>
            @error('questionsText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            @error('variable') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-stone-500">Survei ini punya {{ $questionCount }} soal. Tulis rentang atau daftar, mis. <span class="font-mono">10-25, 30</span>.</p>

            <label class="mt-3 block text-sm font-medium text-stone-700" for="s-scores">Skor opsi sekaligus <span class="font-normal text-stone-400">(opsional)</span></label>
            <input
                id="s-scores"
                type="text"
                wire:model="scoresText"
                placeholder="4 3 2 1"
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
            >
            @error('scoresText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-stone-500">
                Skor untuk opsi pertama, kedua, dan seterusnya, diterapkan ke semua soal di skala ini.
                Kosongkan kalau skor sudah diatur per soal di tab Soal (misalnya ada butir yang dibalik).
            </p>

            <label class="mt-3 block text-sm font-medium text-stone-700" for="s-categories">Kategori <span class="font-normal text-stone-400">(opsional)</span></label>
            <textarea
                id="s-categories"
                wire:model="categoriesText"
                rows="4"
                placeholder="Rendah | 0&#10;Sedang | 6&#10;Tinggi | 8"
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
            ></textarea>
            @error('categoriesText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-stone-500">Satu kategori per baris: label, garis tegak, lalu skor total terendah yang masuk kategori itu.</p>

            @if ($editingId)
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="text-stone-500">Isi otomatis dari data:</span>
                    <button type="button" wire:click="fillCategories('median')" class="rounded-md border border-stone-300 px-2 py-1 font-medium hover:bg-stone-50" title="Dua kategori: di bawah median dan mulai dari median">
                        Median (2 kategori)
                    </button>
                    <button type="button" wire:click="fillCategories('sd')" class="rounded-md border border-stone-300 px-2 py-1 font-medium hover:bg-stone-50" title="Tiga kategori dengan batas rata-rata − SD dan rata-rata + SD">
                        Rata-rata ± SD (3 kategori)
                    </button>
                </div>
                <p class="mt-1 text-xs text-stone-500">Batasnya dihitung dari responden yang sudah terinput dan baru berlaku setelah disimpan. Pilih cara yang sesuai acuan penelitian.</p>
            @endif

            <div class="mt-4 flex items-center gap-3">
                <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
                    {{ $editingId ? 'Simpan perubahan' : 'Tambah skala' }}
                </button>
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit" class="text-sm text-stone-500 hover:text-stone-900">Batal</button>
                @endif
            </div>
        </form>

        <div class="space-y-2">
            @forelse ($scales as $item)
                <div
                    wire:key="scale-{{ $item['scale']->id }}"
                    @class([
                        'rounded-lg border bg-white px-4 py-3',
                        'border-teal-600 ring-1 ring-teal-600' => $editingId === $item['scale']->id,
                        'border-stone-200' => $editingId !== $item['scale']->id,
                    ])
                >
                    <div class="flex items-start justify-between gap-4">
                        <p class="font-medium">
                            {{ $item['scale']->name }}
                            <span class="ml-1 font-mono text-xs font-normal text-stone-500">{{ $item['variable'] }}_total</span>
                        </p>
                        <div class="flex shrink-0 items-center gap-2 text-sm text-stone-400">
                            <button type="button" wire:click="edit({{ $item['scale']->id }})" class="hover:text-teal-700">Ubah</button>
                            <button
                                type="button"
                                wire:click="delete({{ $item['scale']->id }})"
                                wire:confirm="Hapus skala &quot;{{ $item['scale']->name }}&quot;? Soal dan jawabannya tidak ikut terhapus."
                                class="hover:text-red-600"
                            >Hapus</button>
                        </div>
                    </div>

                    <p class="mt-1 text-sm text-stone-600">
                        {{ $item['count'] }} soal (nomor {{ $item['questions'] }})
                        @if ($item['range'])
                            · skor total {{ $item['range'] }}
                        @endif
                    </p>

                    @if ($item['categories'])
                        <div class="mt-2 flex flex-wrap gap-1.5 text-sm">
                            @foreach ($item['categories'] as $category)
                                <span class="rounded-md bg-stone-100 px-2 py-0.5">{{ $category }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if ($item['unscored'])
                        <p class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                            Soal nomor {{ implode(', ', $item['unscored']) }} punya opsi yang belum diberi skor, jadi skor totalnya belum bisa dihitung.
                            Isi "Skor opsi sekaligus" lewat Ubah, atau atur per soal di tab Soal.
                        </p>
                    @endif
                </div>
            @empty
                <p class="rounded-lg border border-dashed border-stone-300 px-4 py-8 text-center text-sm text-stone-500">
                    Belum ada skala. Skor total, kategori, dan reliabilitas di tab Hasil dihitung dari skala yang dibuat di sini.
                </p>
            @endforelse
        </div>
    </div>
</div>
