<div>
    <x-survey-nav :survey="$survey" active="questions" />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        <div>
            <form
                wire:submit="save"
                x-data
                x-on:question-saved.window="$refs.text.focus()"
                x-on:question-editing.window="$refs.text.focus(); $el.scrollIntoView({ block: 'nearest' })"
                class="rounded-lg border border-stone-200 bg-white p-4 lg:sticky lg:top-4"
            >
                <h2 class="text-sm font-semibold">{{ $editingId ? 'Ubah soal' : 'Tambah soal' }}</h2>

                <label class="mt-3 block text-sm font-medium text-stone-700" for="q-section">Bagian <span class="font-normal text-stone-400">(opsional)</span></label>
                <input
                    id="q-section"
                    type="text"
                    wire:model="section"
                    placeholder="mis. I. Identitas"
                    class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                >
                @error('section') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                <label class="mt-3 block text-sm font-medium text-stone-700" for="q-text">Pertanyaan</label>
                <input
                    id="q-text"
                    type="text"
                    x-ref="text"
                    wire:model="text"
                    x-on:keydown.enter.prevent="$refs.options.focus()"
                    autofocus
                    class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                >
                @error('text') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-stone-700" for="q-type">Jenis jawaban</label>
                        <select
                            id="q-type"
                            wire:model.live="type"
                            class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        >
                            <option value="choice">Pilihan</option>
                            <option value="number">Isian angka</option>
                            <option value="text">Isian teks</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-stone-700" for="q-variable">Nama variabel</label>
                        <input
                            id="q-variable"
                            type="text"
                            wire:model="variable"
                            placeholder="opsional, mis. usia"
                            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        >
                    </div>
                </div>
                @error('type') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                @error('variable') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                @if ($type !== 'choice')
                    <p class="mt-3 rounded-md bg-stone-50 px-3 py-2 text-xs text-stone-600">
                        {{ $type === 'number' ? 'Saat input, operator mengetik angkanya lalu Enter.' : 'Saat input, operator mengetik jawabannya lalu Enter.' }}
                    </p>
                @endif

                <div @class(['hidden' => $type !== 'choice'])>
                <label class="mt-3 block text-sm font-medium text-stone-700" for="q-options">Opsi jawaban, satu per baris</label>
                <textarea
                    id="q-options"
                    x-ref="options"
                    wire:model="optionsText"
                    x-on:keydown.ctrl.enter.prevent="$wire.save()"
                    x-on:keydown.meta.enter.prevent="$wire.save()"
                    rows="6"
                    class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                ></textarea>
                @error('optionsText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-stone-500">
                    Untuk soal berskor, tulis skornya setelah garis tegak:
                    <span class="font-mono text-stone-700">Sangat setuju | 4</span>
                </p>

                <label class="mt-3 flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="hasOther" class="size-4 rounded border-stone-300 accent-teal-700">
                    Ada jawaban Lainnya (diketik manual)
                </label>
                @error('hasOther') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                <label class="mt-2 flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="multiple" class="size-4 rounded border-stone-300 accent-teal-700">
                    Boleh pilih lebih dari satu jawaban
                </label>
                @error('multiple') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4 flex items-center gap-3">
                    <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
                        {{ $editingId ? 'Simpan perubahan' : 'Tambah soal' }}
                    </button>
                    @if ($editingId)
                        <button type="button" wire:click="cancelEdit" class="text-sm text-stone-500 hover:text-stone-900">Batal</button>
                    @endif
                </div>
                <p class="mt-3 text-xs text-stone-500">Enter pindah ke opsi, Ctrl+Enter menyimpan soal.</p>
            </form>

            <div class="mt-4 rounded-lg border border-stone-200 bg-white p-4">
                <button type="button" wire:click="$toggle('showBulk')" class="text-sm font-medium text-teal-700 hover:text-teal-900">
                    {{ $showBulk ? 'Tutup' : 'Tempel banyak soal sekaligus' }}
                </button>

                @if ($showBulk)
                    <form wire:submit="importBulk" class="mt-3">
                        <p class="text-xs text-stone-500">
                            Pisahkan tiap soal dengan satu baris kosong. Baris pertama pertanyaan, baris berikutnya opsi.
                            Baris "Lainnya" otomatis menjadi jawaban yang diketik manual.
                        </p>
                        <textarea
                            wire:model="bulkText"
                            rows="12"
                            placeholder="Pekerjaan&#10;PNS&#10;Swasta&#10;Petani&#10;Lainnya&#10;&#10;Jenis kelamin&#10;Laki-laki&#10;Perempuan"
                            class="mt-2 w-full rounded-md border border-stone-300 px-3 py-2 font-mono text-xs focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        ></textarea>
                        @error('bulkText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        <button type="submit" class="mt-2 rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-50">
                            Tambahkan semua
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="space-y-2">
            @forelse ($questions as $question)
                @if ($question->section && $question->section !== ($questions[$loop->index - 1]->section ?? null))
                    <h2 class="pt-3 text-sm font-semibold text-stone-600 first:pt-0">{{ $question->section }}</h2>
                @endif
                <div
                    wire:key="question-{{ $question->id }}"
                    @class([
                        'rounded-lg border bg-white px-4 py-3',
                        'border-teal-600 ring-1 ring-teal-600' => $editingId === $question->id,
                        'border-stone-200' => $editingId !== $question->id,
                    ])
                >
                    <div class="flex items-start justify-between gap-4">
                        <p class="font-medium"><span class="text-stone-400">{{ $loop->iteration }}.</span> {{ $question->text }}</p>
                        <div class="flex shrink-0 items-center gap-2 text-sm text-stone-400">
                            <button type="button" wire:click="move({{ $question->id }}, -1)" @disabled($loop->first) class="hover:text-stone-900 disabled:opacity-30" title="Naikkan">↑</button>
                            <button type="button" wire:click="move({{ $question->id }}, 1)" @disabled($loop->last) class="hover:text-stone-900 disabled:opacity-30" title="Turunkan">↓</button>
                            <button type="button" wire:click="edit({{ $question->id }})" class="hover:text-teal-700">Ubah</button>
                            <button
                                type="button"
                                wire:click="delete({{ $question->id }})"
                                wire:confirm="Hapus soal ini beserta jawaban yang sudah terinput untuk soal ini?"
                                class="hover:text-red-600"
                            >Hapus</button>
                        </div>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1.5 text-sm">
                        @if (! $question->isChoice())
                            <span class="rounded-md bg-sky-100 px-2 py-0.5 text-sky-900">{{ $question->type === 'number' ? 'Isian angka' : 'Isian teks' }}</span>
                        @endif
                        @if ($question->variable)
                            <span class="self-center font-mono text-xs text-stone-500">{{ $question->variable }}</span>
                        @endif
                        @foreach ($question->options as $option)
                            <span class="rounded-md bg-stone-100 px-2 py-0.5">
                                <span class="font-mono text-xs text-stone-500">{{ $loop->iteration }}</span> {{ $option->label }}
                                @if ($option->score !== null)
                                    <span class="ml-0.5 rounded bg-teal-100 px-1 font-mono text-xs text-teal-800" title="Skor">{{ rtrim(rtrim(number_format($option->score, 2, ',', ''), '0'), ',') }}</span>
                                @endif
                            </span>
                        @endforeach
                        @if ($question->has_other)
                            <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-900">
                                <span class="font-mono text-xs">+</span> Lainnya
                            </span>
                        @endif
                        @if ($question->multiple)
                            <span class="self-center text-xs text-stone-500">· boleh lebih dari satu</span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="rounded-lg border border-dashed border-stone-300 px-4 py-8 text-center text-sm text-stone-500">
                    Belum ada soal. Tambahkan lewat formulir di samping.
                </p>
            @endforelse
        </div>
    </div>
</div>
