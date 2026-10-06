<div>
    <x-survey-nav :survey="$survey" active="results" />

    <div class="flex items-center justify-between gap-4">
        <p class="text-sm text-stone-600">
            <span class="text-2xl font-semibold text-stone-900">{{ $responses }}</span>
            dari {{ $respondents }} responden sudah terinput
        </p>
        @if ($responses > 0)
            <div class="flex shrink-0 gap-2">
                <a
                    href="{{ route('surveys.report', $survey) }}"
                    title="Tabel karakteristik, skor skala, validitas, korelasi, dan tabel silang dalam satu file Word"
                    class="rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50"
                >
                    Unduh laporan Word
                </a>
                <a href="{{ route('surveys.export', $survey) }}" class="rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50">
                    Unduh Excel
                </a>
                {{-- Dua format untuk data berkode angka: .sav siap dibuka di SPSS, .xlsx menyertakan buku kode. --}}
                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                    <button
                        type="button"
                        x-on:click="open = !open"
                        :aria-expanded="open"
                        aria-haspopup="menu"
                        class="flex items-center gap-1.5 rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800"
                    >
                        Unduh SPSS
                        <svg class="size-4 transition-transform" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                        </svg>
                    </button>

                    <div
                        x-show="open"
                        x-cloak
                        role="menu"
                        class="absolute right-0 z-20 mt-1 w-64 overflow-hidden rounded-lg border border-stone-200 bg-white text-sm shadow-lg"
                    >
                        <a href="{{ route('surveys.spss', [$survey, 'sav']) }}" role="menuitem" x-on:click="open = false" class="block px-4 py-2.5 hover:bg-stone-50">
                            <span class="font-medium">File SPSS (.sav)</span>
                            <span class="block text-xs text-stone-500">Label variabel dan label nilai sudah terpasang</span>
                        </a>
                        <a href="{{ route('surveys.spss', [$survey, 'xlsx']) }}" role="menuitem" x-on:click="open = false" class="block border-t border-stone-100 px-4 py-2.5 hover:bg-stone-50">
                            <span class="font-medium">Excel berkode angka (.xlsx)</span>
                            <span class="block text-xs text-stone-500">Dengan lembar Buku kode</span>
                        </a>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @php
        $num = fn ($value, int $decimals = 2) => $value === null ? '–' : rtrim(rtrim(number_format($value, $decimals, ',', '.'), '0'), ',');
        $fixed = fn ($value, int $decimals = 2) => $value === null ? '–' : number_format($value, $decimals, ',', '.');
    @endphp

    {{-- Uji hipotesis: hipotesis penelitian yang ditetapkan peneliti, dengan keputusan H0/H1 --}}
    @if ($responses > 0)
        <h2 class="mt-8 text-sm font-semibold text-stone-600">Uji hipotesis</h2>
        <div class="mt-2 space-y-3">
            @foreach ($hypotheses as $item)
                @php
                    $test = $item['primary'];
                    $symbol = fn (?string $s) => $s === 'rs' ? 'r<sub>s</sub>' : e($s);
                @endphp
                <div wire:key="hypothesis-{{ $item['hypothesis']->id }}" class="rounded-lg border bg-white px-4 py-3 {{ $item['rejected'] ?? false ? 'border-teal-300' : 'border-stone-200' }}">
                    <div class="flex items-start justify-between gap-4">
                        <p class="font-medium">H{{ $loop->iteration }}: {{ $item['hypothesis']->statement }}</p>
                        <button
                            type="button"
                            wire:click="deleteHypothesis({{ $item['hypothesis']->id }})"
                            wire:confirm="Hapus hipotesis ini? Datanya tidak ikut terhapus."
                            class="shrink-0 text-sm text-stone-400 hover:text-red-600"
                        >Hapus</button>
                    </div>

                    @if ($item['missing'])
                        <p class="mt-2 text-sm text-amber-800">Salah satu variabelnya sudah tidak ada (soal atau skalanya diubah). Hapus lalu buat ulang hipotesis ini.</p>
                    @else
                        <p class="mt-1 text-sm text-stone-600">
                            {{ $item['x'] }} <span class="text-stone-400">×</span> {{ $item['y'] }}
                            · uji {{ mb_strtolower($test['name'] ?? '') ?: $item['hypothesis']->test }} · α = 0,05
                        </p>

                        @if ($test)
                            <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-md bg-stone-50 px-2 py-2">
                                    <dt class="text-xs text-stone-500">{!! $symbol($test['symbol']) !!}{{ $test['df'] ? ' (df '.$test['df'].')' : '' }}</dt>
                                    <dd class="text-lg font-semibold tabular-nums">{{ $fixed($test['value'], 3) }}</dd>
                                </div>
                                <div class="rounded-md bg-stone-50 px-2 py-2">
                                    <dt class="text-xs text-stone-500">p</dt>
                                    <dd class="text-lg font-semibold tabular-nums">{{ $test['p'] < 0.001 ? '< 0,001' : $fixed($test['p'], 3) }}</dd>
                                </div>
                                <div class="rounded-md bg-stone-50 px-2 py-2">
                                    <dt class="text-xs text-stone-500">n</dt>
                                    <dd class="text-lg font-semibold tabular-nums">{{ $test['n'] }}</dd>
                                </div>
                            </dl>

                            <p class="mt-3 rounded-md px-3 py-2 text-sm {{ $item['rejected'] ? 'bg-teal-50 text-teal-900' : 'bg-stone-50 text-stone-700' }}">
                                @if ($item['rejected'])
                                    <span class="font-semibold">H0 ditolak, H1 diterima</span> (p ≤ 0,05): terdapat hubungan yang signifikan,
                                    kekuatan {{ $item['strength'] }}{{ $test['direction'] ? ', arah '.$test['direction'] : '' }}.
                                @else
                                    <span class="font-semibold">H0 diterima</span> (p > 0,05): tidak terdapat hubungan yang signifikan.
                                @endif
                            </p>

                            @if (! $test['valid'])
                                <p class="mt-2 text-sm text-amber-800">
                                    {{ $test['lowExpected'] }} dari {{ $test['cells'] }} sel punya frekuensi harapan di bawah 5, jadi syarat chi-square tidak terpenuhi.
                                </p>
                            @endif

                            {{-- Hasil uji lain pada pasangan variabel yang sama, sebagai pembanding --}}
                            @if ($item['others'])
                                <div class="mt-3 overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead>
                                            <tr class="border-b border-stone-200 text-xs text-stone-500">
                                                <th class="py-1.5 pr-3 text-left font-medium">Uji lain pada variabel yang sama</th>
                                                <th class="px-3 py-1.5 text-right font-medium">Nilai</th>
                                                <th class="px-3 py-1.5 text-right font-medium">p</th>
                                                <th class="py-1.5 pl-3 text-left font-medium">Hasil</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-stone-100">
                                            @foreach ($item['others'] as $other)
                                                <tr>
                                                    <td class="py-1.5 pr-3">{{ $other['name'] }}</td>
                                                    <td class="px-3 py-1.5 text-right tabular-nums">
                                                        {!! $symbol($other['symbol']) !!} = {{ $fixed($other['value'], 3) }}{{ $other['df'] ? ', df '.$other['df'] : '' }}
                                                    </td>
                                                    <td class="px-3 py-1.5 text-right tabular-nums">{{ $other['p'] < 0.001 ? '< 0,001' : $fixed($other['p'], 3) }}</td>
                                                    <td class="py-1.5 pl-3 {{ $other['rejected'] ? 'text-teal-700' : 'text-stone-600' }}">
                                                        {{ $other['rejected'] ? 'Bermakna' : 'Tidak bermakna' }}
                                                        @unless ($other['valid'])
                                                            <span class="text-amber-700">· syarat tidak terpenuhi ({{ $other['lowExpected'] }}/{{ $other['cells'] }} sel harapan &lt; 5)</span>
                                                        @endunless
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    <p class="mt-1 text-xs text-stone-500">Keputusan hipotesis memakai uji yang dipilih di atas; baris ini hanya pembanding.</p>
                                </div>
                            @endif

                            @if ($item['crosstab'])
                                <div class="mt-3 overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead>
                                            <tr class="border-b border-stone-200 text-xs text-stone-500">
                                                <th class="py-1.5 pr-3 text-left font-medium">{{ $item['crosstab']['row']['label'] }}</th>
                                                @foreach ($item['crosstab']['column']['categories'] as $category)
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ $category }}</th>
                                                @endforeach
                                                <th class="py-1.5 pl-3 text-right font-medium">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-stone-100">
                                            @foreach ($item['crosstab']['row']['categories'] as $r => $category)
                                                <tr>
                                                    <th class="py-1.5 pr-3 text-left font-medium">{{ $category }}</th>
                                                    @foreach ($item['crosstab']['table'][$r] as $count)
                                                        <td class="px-3 py-1.5 text-right tabular-nums">
                                                            {{ $count }}
                                                            <span class="text-xs text-stone-400">({{ $item['crosstab']['rowTotals'][$r] ? $fixed($count / $item['crosstab']['rowTotals'][$r] * 100, 1) : '0,0' }}%)</span>
                                                        </td>
                                                    @endforeach
                                                    <td class="py-1.5 pl-3 text-right tabular-nums">{{ $item['crosstab']['rowTotals'][$r] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            @if (($item['excluded'] ?? 0) > 0)
                                <p class="mt-2 text-xs text-stone-500">{{ $item['excluded'] }} responden tidak dihitung karena salah satu nilainya kosong.</p>
                            @endif
                        @else
                            <p class="mt-2 text-sm text-stone-500">Uji belum bisa dihitung: datanya kurang, atau salah satu variabel nilainya sama semua.</p>
                        @endif
                    @endif
                </div>
            @endforeach

            <details class="rounded-lg border border-dashed border-stone-300 bg-white px-4 py-3" @if ($hypotheses->isEmpty() || $errors->has('hypothesisX')) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-teal-700">Tambah hipotesis</summary>
                <form wire:submit="addHypothesis" class="mt-3 space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-stone-500" for="h-statement">Bunyi hipotesis (H1) <span class="font-normal text-stone-400">(opsional)</span></label>
                        <input
                            id="h-statement"
                            type="text"
                            wire:model="hypothesisStatement"
                            placeholder="Terdapat hubungan health literacy dengan kepatuhan minum obat"
                            class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        >
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-medium text-stone-500" for="h-test">Uji</label>
                            <select id="h-test" wire:model.live="hypothesisTest" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none">
                                <option value="spearman">Korelasi Spearman rank</option>
                                <option value="pearson">Korelasi Pearson</option>
                                <option value="chi_square">Chi-square</option>
                            </select>
                        </div>
                        @foreach (['hypothesisX' => 'Variabel independen', 'hypothesisY' => 'Variabel dependen'] as $property => $label)
                            <div>
                                <label class="block text-xs font-medium text-stone-500" for="h-{{ $property }}">{{ $label }}</label>
                                <select id="h-{{ $property }}" wire:model="{{ $property }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none">
                                    <option value="">Pilih variabel…</option>
                                    @foreach ($hypothesisVariables as $key => $variable)
                                        <option value="{{ $key }}">{{ \Illuminate\Support\Str::limit($variable['label'], 60) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    @error('hypothesisX') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    @error('hypothesisTest') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">Simpan hipotesis</button>
                    <p class="text-xs text-stone-500">
                        Spearman untuk dua variabel berjenjang (mis. kategori dua skala), Pearson untuk dua skor angka, chi-square untuk dua variabel kategori.
                        Hasil dua uji lainnya ikut ditampilkan sebagai pembanding.
                        H0 ditolak bila p ≤ 0,05.
                    </p>
                </form>
            </details>
        </div>
    @endif

    {{-- Rekomendasi: hubungan terkuat hasil penjelajahan otomatis semua pasangan variabel --}}
    @if ($recommendations)
        <h2 class="mt-8 text-sm font-semibold text-stone-600">Rekomendasi hubungan terkuat</h2>
        <div class="mt-2 grid gap-3 lg:grid-cols-2">
            @foreach ($recommendations as $item)
                <button
                    type="button"
                    wire:click="pick('{{ $item['kind'] }}', '{{ $item['first'] }}', '{{ $item['second'] }}')"
                    x-data
                    x-on:click="setTimeout(() => document.getElementById('{{ $item['kind'] === 'crosstab' ? 'tabel-silang' : 'korelasi' }}')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 300)"
                    @class([
                        'rounded-lg border bg-white px-4 py-3 text-left hover:border-teal-600',
                        'border-teal-300' => $item['significant'],
                        'border-stone-200' => ! $item['significant'],
                    ])
                >
                    <p class="text-xs font-medium text-stone-500">{{ $item['title'] }}</p>
                    <p class="mt-1 font-medium">
                        {{ \Illuminate\Support\Str::limit($item['x'], 48) }}
                        <span class="text-stone-400">×</span>
                        {{ \Illuminate\Support\Str::limit($item['y'], 48) }}
                    </p>
                    <p class="mt-1 text-sm tabular-nums text-stone-700">
                        {{ $item['stat'] }} · p {{ $item['p'] < 0.001 ? '< 0,001' : '= '.$fixed($item['p'], 3) }}
                    </p>
                    <p class="mt-1 text-sm {{ $item['significant'] ? 'text-teal-800' : 'text-stone-500' }}">
                        @if ($item['significant'])
                            Bermakna, kekuatan {{ $item['strength'] }}{{ $item['direction'] ? ', arah '.$item['direction'] : '' }}.
                        @else
                            Ini yang terkuat, tetapi tidak bermakna secara statistik (p ≥ 0,05).
                        @endif
                    </p>
                </button>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-stone-500">
            Dipilih otomatis dari {{ $correlationSuggestions['pairs'] }} pasangan korelasi dan {{ $crosstabSuggestions['pairs'] }} pasangan tabel silang.
            Makin banyak pasangan yang diuji, makin besar peluang ada yang tampak bermakna karena kebetulan, jadi perlakukan sebagai petunjuk awal. Klik kartu untuk melihat rinciannya.
        </p>
    @endif

    {{-- Skor skala: deskriptif, kategori, dan reliabilitas --}}
    @if ($scales->isNotEmpty())
        <h2 class="mt-8 text-sm font-semibold text-stone-600">Skor skala</h2>
        <div class="mt-2 grid gap-3 lg:grid-cols-2">
            @foreach ($scales as $item)
                <div class="rounded-lg border border-stone-200 bg-white px-4 py-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="font-medium">{{ $item['scale']->name }}</p>
                        <p class="shrink-0 text-xs text-stone-500">
                            {{ $item['items'] }} butir
                            @if ($item['range'])
                                · rentang {{ $num($item['range'][0]) }}–{{ $num($item['range'][1]) }}
                            @endif
                        </p>
                    </div>

                    @if ($item['stats']['n'] === 0)
                        <p class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                            Skor belum bisa dihitung. Pastikan semua opsi di soal-soalnya sudah diberi skor
                            (<a href="{{ route('surveys.scales', $survey) }}" class="underline">tab Skala</a>).
                        </p>
                    @else
                        <dl class="mt-3 grid grid-cols-3 gap-2 text-center sm:grid-cols-6">
                            @foreach ([
                                'n' => $item['stats']['n'],
                                'Rata-rata' => $fixed($item['stats']['mean']),
                                'Simp. baku' => $fixed($item['stats']['sd']),
                                'Median' => $num($item['stats']['median']),
                                'Min' => $num($item['stats']['min']),
                                'Maks' => $num($item['stats']['max']),
                            ] as $label => $value)
                                <div class="rounded-md bg-stone-50 px-1 py-2">
                                    <dt class="text-xs text-stone-500">{{ $label }}</dt>
                                    <dd class="font-semibold tabular-nums">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        <p class="mt-3 text-sm text-stone-700">
                            Cronbach's alpha:
                            <span class="font-semibold tabular-nums">{{ $item['alpha'] === null ? '–' : $fixed($item['alpha'], 3) }}</span>
                            @if ($item['alpha'] !== null)
                                <span class="text-stone-500">({{ $item['alpha'] >= 0.7 ? 'reliabel, ≥ 0,70' : 'di bawah 0,70' }})</span>
                            @endif
                        </p>

                        @if ($item['categories']->isNotEmpty())
                            <div class="mt-3 space-y-1.5">
                                @foreach ($item['categories'] as $category)
                                    <div class="grid grid-cols-[minmax(0,10rem)_minmax(0,1fr)_5rem] items-center gap-2 text-sm">
                                        <span class="truncate">{{ $category['label'] }} <span class="text-xs text-stone-400">≥ {{ $num($category['min']) }}</span></span>
                                        <span class="h-2 overflow-hidden rounded-full bg-stone-100">
                                            <span class="block h-full rounded-full bg-teal-600" style="width: {{ round($category['total'] / $item['stats']['n'] * 100, 1) }}%"></span>
                                        </span>
                                        <span class="text-right tabular-nums text-stone-600">
                                            {{ $category['total'] }} <span class="text-xs text-stone-400">{{ round($category['total'] / $item['stats']['n'] * 100) }}%</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if ($item['missing'] > 0)
                            <p class="mt-2 text-xs text-stone-500">{{ $item['missing'] }} responden tidak dihitung karena ada butir yang kosong atau tanpa skor.</p>
                        @endif

                        @if ($item['rTable'] !== null)
                            @php $invalid = collect($item['validity'])->where('valid', false)->count(); @endphp
                            <details class="mt-3 border-t border-stone-100 pt-2">
                                <summary class="cursor-pointer text-sm font-medium text-teal-700">
                                    Uji validitas butir:
                                    {{ $invalid === 0 ? 'semua '.count($item['validity']).' butir valid' : $invalid.' dari '.count($item['validity']).' butir tidak valid' }}
                                </summary>
                                <table class="mt-2 w-full text-sm">
                                    <thead>
                                        <tr class="border-b border-stone-200 text-xs text-stone-500">
                                            <th class="py-1.5 pr-2 text-left font-medium">Butir</th>
                                            <th class="px-2 py-1.5 text-right font-medium">r hitung</th>
                                            <th class="px-2 py-1.5 text-left font-medium">Keterangan</th>
                                            <th class="py-1.5 pl-2 text-right font-medium" title="Cronbach's alpha skala kalau butir ini dibuang">Alpha tanpa butir</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-stone-100">
                                        @foreach ($item['validity'] as $row)
                                            <tr>
                                                <td class="py-1.5 pr-2" title="{{ $row['question']->text }}">
                                                    <span class="text-stone-400">{{ $row['question']->position }}.</span>
                                                    {{ \Illuminate\Support\Str::limit($row['question']->text, 38) }}
                                                </td>
                                                <td class="px-2 py-1.5 text-right tabular-nums">{{ $fixed($row['r'], 3) }}</td>
                                                <td class="px-2 py-1.5 {{ $row['valid'] ? 'text-teal-700' : 'text-amber-700' }}">{{ $row['valid'] ? 'Valid' : 'Tidak valid' }}</td>
                                                <td class="py-1.5 pl-2 text-right tabular-nums {{ $row['alphaWithout'] !== null && $item['alpha'] !== null && $row['alphaWithout'] > $item['alpha'] + 0.0005 ? 'font-medium text-amber-700' : '' }}">
                                                    {{ $row['alphaWithout'] === null ? '–' : $fixed($row['alphaWithout'], 3) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <p class="mt-2 text-xs text-stone-500">
                                    Butir valid kalau r hitung (korelasi Pearson butir dengan skor total) lebih besar dari
                                    r tabel = {{ $fixed($item['rTable'], 3) }} (n = {{ $item['stats']['n'] }}, taraf 5%, dua sisi).
                                    Alpha yang ditandai berarti reliabilitas skala naik kalau butir itu dibuang.
                                </p>
                            </details>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Tabel silang dengan uji chi-square --}}
    @if ($variables->count() >= 2 && $responses > 0)
        <h2 id="tabel-silang" class="mt-8 scroll-mt-4 text-sm font-semibold text-stone-600">Tabel silang</h2>
        <div class="mt-2 rounded-lg border border-stone-200 bg-white px-4 py-3">
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['rowVar' => 'Baris', 'colVar' => 'Kolom'] as $property => $label)
                    <div>
                        <label class="block text-xs font-medium text-stone-500" for="ct-{{ $property }}">{{ $label }}</label>
                        <select
                            id="ct-{{ $property }}"
                            wire:model.live="{{ $property }}"
                            class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        >
                            <option value="">Pilih variabel…</option>
                            @foreach ($variables as $key => $variable)
                                <option value="{{ $key }}">{{ \Illuminate\Support\Str::limit($variable['label'], 70) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            @if ($crosstab)
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-stone-200 text-xs text-stone-500">
                                <th class="py-2 pr-3 text-left font-medium"></th>
                                @foreach ($crosstab['column']['categories'] as $category)
                                    <th class="px-3 py-2 text-right font-medium">{{ $category }}</th>
                                @endforeach
                                <th class="py-2 pl-3 text-right font-medium">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($crosstab['row']['categories'] as $r => $category)
                                <tr>
                                    <th class="py-2 pr-3 text-left font-medium">{{ $category }}</th>
                                    @foreach ($crosstab['table'][$r] as $count)
                                        <td class="px-3 py-2 text-right tabular-nums">
                                            {{ $count }}
                                            <span class="block text-xs text-stone-400">{{ $crosstab['rowTotals'][$r] ? $fixed($count / $crosstab['rowTotals'][$r] * 100, 1) : '0,0' }}%</span>
                                        </td>
                                    @endforeach
                                    <td class="py-2 pl-3 text-right font-medium tabular-nums">{{ $crosstab['rowTotals'][$r] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-stone-200 font-medium">
                                <th class="py-2 pr-3 text-left">Total</th>
                                @foreach ($crosstab['columnTotals'] as $total)
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $total }}</td>
                                @endforeach
                                <td class="py-2 pl-3 text-right tabular-nums">{{ array_sum($crosstab['rowTotals']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="mt-1 text-xs text-stone-500">Persentase dihitung per baris.</p>

                @if ($test = $crosstab['test'])
                    <div class="mt-3 rounded-md bg-stone-50 px-3 py-2 text-sm">
                        <p>
                            Chi-square (Pearson) = <span class="font-semibold tabular-nums">{{ $fixed($test['chi2'], 3) }}</span>,
                            df = <span class="font-semibold tabular-nums">{{ $test['df'] }}</span>,
                            p = <span class="font-semibold tabular-nums">{{ $test['p'] < 0.001 ? '< 0,001' : $fixed($test['p'], 3) }}</span>,
                            n = <span class="tabular-nums">{{ $test['n'] }}</span>
                        </p>
                        <p class="mt-1 text-stone-600">
                            {{ $test['p'] < 0.05 ? 'Ada hubungan yang bermakna secara statistik (p < 0,05).' : 'Tidak ada hubungan yang bermakna secara statistik (p ≥ 0,05).' }}
                        </p>
                        @if ($test['lowExpected'] / $test['cells'] > 0.2 || $test['minExpected'] < 1)
                            <p class="mt-1 text-amber-800">
                                {{ $test['lowExpected'] }} dari {{ $test['cells'] }} sel ({{ round($test['lowExpected'] / $test['cells'] * 100) }}%)
                                punya frekuensi harapan di bawah 5 (terkecil {{ $fixed($test['minExpected']) }}), jadi syarat chi-square tidak terpenuhi.
                                Gabungkan kategori, atau pakai Fisher's Exact Test di SPSS.
                            </p>
                        @endif
                    </div>
                @else
                    <p class="mt-3 text-sm text-stone-500">Chi-square tidak bisa dihitung: salah satu variabel hanya punya satu kategori yang terisi.</p>
                @endif

                @if ($crosstab['excluded'] > 0)
                    <p class="mt-2 text-xs text-stone-500">{{ $crosstab['excluded'] }} responden tidak masuk tabel karena salah satu jawabannya kosong.</p>
                @endif
            @else
                <p class="mt-3 text-sm text-stone-500">Pilih dua variabel yang berbeda untuk melihat tabel silang dan uji chi-square.</p>
            @endif

            {{-- Saran: pasangan yang bermakna dari penjelajahan otomatis semua pasangan --}}
            <div class="mt-4 border-t border-stone-100 pt-3">
                <p class="text-xs font-medium text-stone-500">Saran pasangan yang berhubungan (p &lt; 0,05)</p>
                @if ($crosstabSuggestions['found'])
                    <div class="mt-2 flex flex-col gap-1.5">
                        @foreach ($crosstabSuggestions['found'] as $suggestion)
                            <button
                                type="button"
                                wire:click="pick('crosstab', '{{ $suggestion['first'] }}', '{{ $suggestion['second'] }}')"
                                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 rounded-md border border-stone-200 px-3 py-1.5 text-left text-sm hover:border-teal-600 hover:bg-teal-50"
                            >
                                <span class="min-w-0">
                                    {{ \Illuminate\Support\Str::limit($suggestion['x'], 45) }}
                                    <span class="text-stone-400">×</span>
                                    {{ \Illuminate\Support\Str::limit($suggestion['y'], 45) }}
                                </span>
                                <span class="shrink-0 text-xs tabular-nums text-stone-600">
                                    χ² = {{ $fixed($suggestion['chi2'], 2) }} · p {{ $suggestion['p'] < 0.001 ? '< 0,001' : '= '.$fixed($suggestion['p'], 3) }}
                                    @unless ($suggestion['valid'])
                                        <span class="text-amber-700">· syarat chi-square tidak terpenuhi</span>
                                    @endunless
                                </span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="mt-1 text-sm text-stone-500">Tidak ada pasangan yang bermakna.</p>
                @endif
                <p class="mt-2 text-xs text-stone-500">
                    {{ $crosstabSuggestions['pairs'] }} pasangan diuji otomatis (butir di dalam skala dilewati; yang dipakai skor totalnya).
                    Dengan batas 0,05, kira-kira 1 dari 20 pasangan bisa tampak bermakna hanya karena kebetulan,
                    jadi pakai daftar ini sebagai petunjuk awal, bukan kesimpulan.
                </p>
            </div>
        </div>
    @endif

    {{-- Korelasi Spearman dan Pearson antara dua variabel yang punya urutan --}}
    @if ($rankVariables->count() >= 2 && $responses > 0)
        <h2 id="korelasi" class="mt-8 scroll-mt-4 text-sm font-semibold text-stone-600">Korelasi (Spearman dan Pearson)</h2>
        <div class="mt-2 rounded-lg border border-stone-200 bg-white px-4 py-3">
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['corX' => 'Variabel pertama', 'corY' => 'Variabel kedua'] as $property => $label)
                    <div>
                        <label class="block text-xs font-medium text-stone-500" for="cor-{{ $property }}">{{ $label }}</label>
                        <select
                            id="cor-{{ $property }}"
                            wire:model.live="{{ $property }}"
                            class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                        >
                            <option value="">Pilih variabel…</option>
                            @foreach ($rankVariables as $key => $variable)
                                <option value="{{ $key }}">{{ \Illuminate\Support\Str::limit($variable['label'], 70) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            @if ($correlation && ($test = $correlation['test']))
                @php
                    $size = abs($test['rho']);
                    $strength = match (true) {
                        $size < 0.20 => 'sangat lemah',
                        $size < 0.40 => 'lemah',
                        $size < 0.60 => 'sedang',
                        $size < 0.80 => 'kuat',
                        default => 'sangat kuat',
                    };
                @endphp
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-md bg-stone-50 px-2 py-2">
                        <dt class="text-xs text-stone-500">Spearman (r<sub>s</sub>)</dt>
                        <dd class="text-lg font-semibold tabular-nums">{{ $fixed($test['rho'], 3) }}</dd>
                    </div>
                    <div class="rounded-md bg-stone-50 px-2 py-2">
                        <dt class="text-xs text-stone-500">p (2 sisi)</dt>
                        <dd class="text-lg font-semibold tabular-nums">{{ $test['p'] < 0.001 ? '< 0,001' : $fixed($test['p'], 3) }}</dd>
                    </div>
                    <div class="rounded-md bg-stone-50 px-2 py-2">
                        <dt class="text-xs text-stone-500">n</dt>
                        <dd class="text-lg font-semibold tabular-nums">{{ $test['n'] }}</dd>
                    </div>
                </dl>
                @if ($pearson = $correlation['pearson'])
                    <p class="mt-2 rounded-md bg-stone-50 px-3 py-2 text-sm tabular-nums text-stone-700">
                        Pearson: r = <span class="font-semibold">{{ $fixed($pearson['r'], 3) }}</span>,
                        p = <span class="font-semibold">{{ $pearson['p'] < 0.001 ? '< 0,001' : $fixed($pearson['p'], 3) }}</span>,
                        n = {{ $pearson['n'] }}
                        <span class="text-stone-500">({{ $pearson['p'] <= 0.05 ? 'bermakna' : 'tidak bermakna' }})</span>
                    </p>
                @endif
                <p class="mt-3 text-sm text-stone-700">
                    @if ($test['p'] < 0.05)
                        Menurut Spearman, ada hubungan yang bermakna secara statistik (p &lt; 0,05), arahnya
                        <span class="font-medium">{{ $test['rho'] > 0 ? 'positif' : 'negatif' }}</span>
                        dengan kekuatan <span class="font-medium">{{ $strength }}</span>:
                        makin tinggi variabel pertama, makin {{ $test['rho'] > 0 ? 'tinggi' : 'rendah' }} variabel kedua.
                    @else
                        Menurut Spearman, tidak ada hubungan yang bermakna secara statistik (p ≥ 0,05).
                    @endif
                </p>
                <p class="mt-1 text-xs text-stone-500">
                    Pearson mengandaikan kedua variabel berupa angka berjarak sama dan berdistribusi normal; untuk kategori berjenjang, Spearman yang lazim dipakai.
                    Kekuatan: &lt; 0,20 sangat lemah · 0,20–0,39 lemah · 0,40–0,59 sedang · 0,60–0,79 kuat · ≥ 0,80 sangat kuat.
                    Sesuaikan dengan acuan yang dipakai di penelitian Anda.
                </p>
                @if ($correlation['excluded'] > 0)
                    <p class="mt-1 text-xs text-stone-500">{{ $correlation['excluded'] }} responden tidak dihitung karena salah satu nilainya kosong.</p>
                @endif
            @elseif ($correlation)
                <p class="mt-3 text-sm text-stone-500">Korelasi tidak bisa dihitung: datanya kurang dari 3 responden, atau salah satu variabel nilainya sama semua.</p>
            @else
                <p class="mt-3 text-sm text-stone-500">Pilih dua variabel yang berbeda. Soal pilihan dihitung menurut skor opsinya, atau urutan opsinya kalau belum diberi skor.</p>
            @endif

            {{-- Saran: pasangan yang bermakna dari penjelajahan otomatis semua pasangan --}}
            <div class="mt-4 border-t border-stone-100 pt-3">
                <p class="text-xs font-medium text-stone-500">Saran pasangan yang berhubungan (p &lt; 0,05)</p>
                @if ($correlationSuggestions['found'])
                    <div class="mt-2 flex flex-col gap-1.5">
                        @foreach ($correlationSuggestions['found'] as $suggestion)
                            <button
                                type="button"
                                wire:click="pick('correlation', '{{ $suggestion['first'] }}', '{{ $suggestion['second'] }}')"
                                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 rounded-md border border-stone-200 px-3 py-1.5 text-left text-sm hover:border-teal-600 hover:bg-teal-50"
                            >
                                <span class="min-w-0">
                                    {{ \Illuminate\Support\Str::limit($suggestion['x'], 45) }}
                                    <span class="text-stone-400">×</span>
                                    {{ \Illuminate\Support\Str::limit($suggestion['y'], 45) }}
                                </span>
                                <span class="shrink-0 text-xs tabular-nums text-stone-600">
                                    r<sub>s</sub> = {{ $fixed($suggestion['rho'], 3) }} · p {{ $suggestion['p'] < 0.001 ? '< 0,001' : '= '.$fixed($suggestion['p'], 3) }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="mt-1 text-sm text-stone-500">Tidak ada pasangan yang bermakna.</p>
                @endif
                <p class="mt-2 text-xs text-stone-500">
                    {{ $correlationSuggestions['pairs'] }} pasangan diuji otomatis (butir di dalam skala dilewati; yang dipakai skor totalnya).
                    Dengan batas 0,05, kira-kira 1 dari 20 pasangan bisa tampak bermakna hanya karena kebetulan,
                    jadi pakai daftar ini sebagai petunjuk awal, bukan kesimpulan.
                    Pasangan bertanda "urutan opsi" hanya berarti kalau opsinya memang berjenjang (misalnya pendidikan), bukan kategori seperti pekerjaan.
                </p>
            </div>
        </div>
    @endif

    <h2 class="mt-8 text-sm font-semibold text-stone-600">Rekap per soal</h2>
    <div class="mt-2 space-y-3">
        @forelse ($summary as $item)
            @if ($item['question']->section && $item['question']->section !== ($summary[$loop->index - 1]['question']->section ?? null))
                <h3 class="pt-3 text-sm font-semibold text-stone-600">{{ $item['question']->section }}</h3>
            @endif
            <div class="rounded-lg border border-stone-200 bg-white px-4 py-3">
                <p class="font-medium">
                    <span class="text-stone-400">{{ $loop->iteration }}.</span> {{ $item['question']->text }}
                    @if ($item['question']->multiple)
                        <span class="ml-1 rounded bg-stone-100 px-1.5 py-0.5 text-xs font-normal text-stone-500">boleh lebih dari satu</span>
                    @endif
                </p>

                @if ($item['question']->type === 'number')
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-center sm:grid-cols-6">
                        @foreach ([
                            'n' => $item['stats']['n'],
                            'Rata-rata' => $fixed($item['stats']['mean']),
                            'Simp. baku' => $fixed($item['stats']['sd']),
                            'Median' => $num($item['stats']['median']),
                            'Min' => $num($item['stats']['min']),
                            'Maks' => $num($item['stats']['max']),
                        ] as $label => $value)
                            <div class="rounded-md bg-stone-50 px-1 py-2">
                                <dt class="text-xs text-stone-500">{{ $label }}</dt>
                                <dd class="font-semibold tabular-nums">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @elseif ($item['question']->type === 'text')
                    <div class="mt-2 flex flex-wrap gap-1.5 text-sm">
                        @forelse ($item['texts']->take(40) as $text => $total)
                            <span class="rounded-md bg-stone-100 px-2 py-0.5">{{ $text }} <span class="font-mono text-xs text-stone-500">{{ $total }}</span></span>
                        @empty
                            <span class="text-stone-500">Belum ada isian.</span>
                        @endforelse
                    </div>
                @else
                    @php
                        $rows = $item['options']->map(fn ($o, $i) => ['key' => $i + 1, 'label' => $o['label'], 'total' => $o['total']]);
                        if ($item['question']->has_other) {
                            $rows->push(['key' => '+', 'label' => 'Lainnya', 'total' => $item['other']]);
                        }
                        $answered = max(1, $item['answered']);
                    @endphp

                    <div class="mt-3 space-y-1.5">
                        @foreach ($rows as $row)
                            <div class="grid grid-cols-[1.25rem_minmax(0,12rem)_minmax(0,1fr)_5rem] items-center gap-2 text-sm">
                                <span class="font-mono text-xs text-stone-400">{{ $row['key'] }}</span>
                                <span class="truncate" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                <span class="h-2 overflow-hidden rounded-full bg-stone-100">
                                    <span class="block h-full rounded-full bg-teal-600" style="width: {{ round($row['total'] / $answered * 100, 1) }}%"></span>
                                </span>
                                <span class="text-right tabular-nums text-stone-600">
                                    {{ $row['total'] }} <span class="text-xs text-stone-400">{{ round($row['total'] / $answered * 100) }}%</span>
                                </span>
                            </div>
                        @endforeach
                    </div>

                    @if ($item['otherTexts']->isNotEmpty())
                        <div class="mt-3 border-t border-stone-100 pt-2 text-sm">
                            <p class="text-xs font-medium text-stone-500">Isian Lainnya</p>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                @foreach ($item['otherTexts'] as $text => $total)
                                    <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-900">
                                        {{ $text === '' ? '(tanpa isian)' : $text }}
                                        <span class="font-mono text-xs">{{ $total }}</span>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif

                @if ($item['blank'] > 0)
                    <p class="mt-2 text-xs text-stone-500">{{ $item['blank'] }} responden mengosongkan soal ini.</p>
                @endif
            </div>
        @empty
            <p class="rounded-lg border border-dashed border-stone-300 px-4 py-8 text-center text-sm text-stone-500">
                Belum ada soal.
            </p>
        @endforelse
    </div>
</div>
