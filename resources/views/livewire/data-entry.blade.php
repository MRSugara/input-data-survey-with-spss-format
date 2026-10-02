<div>
    <x-survey-nav :survey="$survey" active="entry" />

    @if (count($config['questions']) === 0)
        <p class="rounded-lg border border-dashed border-stone-300 px-4 py-8 text-center text-sm text-stone-500">
            Survei ini belum punya soal.
            <a href="{{ route('surveys.questions', $survey) }}" class="font-medium text-teal-700 hover:underline">Tambahkan soal dulu.</a>
        </p>
    @else
        {{-- Bagian yang berganti-ganti disembunyikan lewat class, bukan x-show: x-show baru
             menampilkan elemen pada tick berikutnya sehingga focus() ke kolom input meleset. --}}
        <div wire:ignore x-data="dataEntry(@js($config))" x-on:keydown.window="onKey($event)">
            {{-- Tahap 1: pilih nama --}}
            <div :class="phase === 'name' ? '' : 'hidden'">
                {{-- Pendakian Semeru: pendaki maju di jalur tiap satu responden tersimpan, pos di tiap
                     seperempat jalan, dan langit berubah dari malam ke matahari terbit menjelang puncak. --}}
                <div class="overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm">
                    <svg viewBox="0 0 800 200" class="block w-full" role="img" :aria-label="`Progres ${doneCount} dari ${respondents.length} responden`">
                        <defs>
                            <linearGradient id="sky-night" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#0b1026" /><stop offset="1" stop-color="#27346b" />
                            </linearGradient>
                            <linearGradient id="sky-dawn" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#4c1d95" /><stop offset="0.55" stop-color="#e11d48" /><stop offset="1" stop-color="#fbbf24" />
                            </linearGradient>
                            <linearGradient id="sky-day" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#38bdf8" /><stop offset="1" stop-color="#fde68a" />
                            </linearGradient>
                            <radialGradient id="sun-glow">
                                <stop offset="0" stop-color="#fff7ed" /><stop offset="0.4" stop-color="#fde047" /><stop offset="1" stop-color="#fde047" stop-opacity="0" />
                            </radialGradient>
                        </defs>

                        <rect width="800" height="200" fill="url(#sky-night)" />
                        <rect width="800" height="200" fill="url(#sky-dawn)" class="scene-fade" :opacity="dawn" />
                        <rect width="800" height="200" fill="url(#sky-day)" class="scene-fade" :opacity="daylight" />

                        <g class="scene-fade" :opacity="1 - dawn">
                            <circle class="scene-star" cx="339" cy="25" r="1.4" style="animation-delay: -0.3s" />
                            <circle class="scene-star" cx="82" cy="74" r="0.7" style="animation-delay: -2.3s" />
                            <circle class="scene-star" cx="604" cy="13" r="0.9" style="animation-delay: -0.2s" />
                            <circle class="scene-star" cx="96" cy="61" r="1.4" style="animation-delay: -0.4s" />
                            <circle class="scene-star" cx="254" cy="17" r="1.4" style="animation-delay: -0.3s" />
                            <circle class="scene-star" cx="587" cy="21" r="0.9" style="animation-delay: -4.0s" />
                            <circle class="scene-star" cx="650" cy="80" r="0.7" style="animation-delay: -3.6s" />
                            <circle class="scene-star" cx="607" cy="56" r="0.7" style="animation-delay: -1.4s" />
                            <circle class="scene-star" cx="55" cy="77" r="0.9" style="animation-delay: -1.8s" />
                            <circle class="scene-star" cx="437" cy="24" r="0.7" style="animation-delay: -3.6s" />
                            <circle class="scene-star" cx="323" cy="77" r="0.9" style="animation-delay: -0.6s" />
                            <circle class="scene-star" cx="603" cy="79" r="0.9" style="animation-delay: -2.3s" />
                            <circle class="scene-star" cx="107" cy="76" r="0.7" style="animation-delay: -3.6s" />
                            <circle class="scene-star" cx="69" cy="85" r="0.9" style="animation-delay: -3.1s" />
                            <circle class="scene-star" cx="704" cy="74" r="1.4" style="animation-delay: -2.0s" />
                            <circle class="scene-star" cx="484" cy="80" r="1.4" style="animation-delay: -2.3s" />
                            <circle class="scene-star" cx="314" cy="37" r="0.9" style="animation-delay: -1.5s" />
                            <circle class="scene-star" cx="91" cy="79" r="1.1" style="animation-delay: -3.3s" />
                            <circle class="scene-star" cx="514" cy="49" r="1.4" style="animation-delay: -1.8s" />
                            <circle class="scene-star" cx="631" cy="15" r="0.7" style="animation-delay: -3.2s" />
                            <circle class="scene-star" cx="436" cy="27" r="1.1" style="animation-delay: -0.9s" />
                            <circle class="scene-star" cx="508" cy="59" r="0.7" style="animation-delay: -0.4s" />
                            <circle class="scene-star" cx="790" cy="77" r="1.1" style="animation-delay: -2.1s" />
                            <circle class="scene-star" cx="719" cy="50" r="1.4" style="animation-delay: -3.7s" />
                            <circle class="scene-star" cx="475" cy="14" r="0.7" style="animation-delay: -1.7s" />
                            <circle class="scene-star" cx="493" cy="95" r="0.7" style="animation-delay: -0.3s" />
                            <circle class="scene-star" cx="756" cy="95" r="1.1" style="animation-delay: -3.6s" />
                            <circle class="scene-star" cx="705" cy="63" r="1.1" style="animation-delay: -2.4s" />
                            <circle class="scene-star" cx="692" cy="50" r="0.7" style="animation-delay: -2.9s" />
                            <circle class="scene-star" cx="371" cy="27" r="0.7" style="animation-delay: -3.1s" />
                            <circle class="scene-star" cx="68" cy="33" r="1.1" style="animation-delay: -0.8s" />
                            <circle class="scene-star" cx="764" cy="37" r="1.4" style="animation-delay: -2.5s" />
                            <circle class="scene-star" cx="516" cy="16" r="0.9" style="animation-delay: -2.8s" />
                            <circle class="scene-star" cx="419" cy="76" r="1.1" style="animation-delay: -0.8s" />
                            <circle class="scene-star" cx="448" cy="76" r="1.1" style="animation-delay: -2.6s" />
                            <circle class="scene-star" cx="375" cy="93" r="1.4" style="animation-delay: -1.4s" />
                            <circle class="scene-star" cx="162" cy="16" r="0.9" style="animation-delay: -0.9s" />
                            <circle class="scene-star" cx="245" cy="90" r="0.9" style="animation-delay: -0.0s" />
                        </g>

                        {{-- Matahari naik dari balik lereng mulai separuh jalan. --}}
                        <circle cx="545" r="46" fill="url(#sun-glow)" class="scene-rise" :style="`transform: translateY(${215 - Math.max(0, percent - 45) * 2.9}px)`" />

                        <path d="M0 200 L0 152 L70 128 L140 146 L215 112 L300 140 L380 120 L470 150 L800 150 L800 200 Z" fill="#1e293b" opacity="0.55" />
                        <path d="M330 200 L470 132 L560 86 L618 52 L650 34 L684 56 L730 98 L800 140 L800 200 Z" fill="#0f172a" />
                        <path d="M618 52 L650 34 L684 56 L668 52 L656 60 L644 50 L632 58 Z" fill="#e2e8f0" opacity="0.85" />
                        <path d="M0 200 L0 178 L120 172 L260 160 L400 150 L470 132 L330 200 Z" fill="#134e4a" />
                        <path d="M0 200 L0 186 L800 186 L800 200 Z" fill="#0f172a" />

                        {{-- Asap kawah Jonggring Saloko. --}}
                        <g fill="#e2e8f0">
                            <circle class="scene-smoke" cx="650" cy="32" r="5" />
                            <circle class="scene-smoke" cx="650" cy="32" r="4" style="animation-delay: -1.6s" />
                            <circle class="scene-smoke" cx="650" cy="32" r="6" style="animation-delay: -3.2s" />
                        </g>

                        {{-- Danau Ranu Kumbolo di pos pertama. --}}
                        <ellipse rx="26" ry="5" fill="#38bdf8" opacity="0.75" :cx="camps[1].x + 34" :cy="camps[1].y + 12" />

                        <path :d="trailPath" fill="none" stroke="#f8fafc" stroke-opacity="0.35" stroke-width="2" stroke-dasharray="1 5" stroke-linecap="round" />
                        <path :d="trailPath" fill="none" stroke="#fbbf24" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" pathLength="100" class="scene-trail" :stroke-dasharray="`${percent} 100`" />

                        <g :transform="`translate(${camps[0].x} ${camps[0].y})`">
                            <path d="M-6 0 L0 -9 L6 0 Z" :fill="percent >= camps[0].mark ? '#fbbf24' : '#94a3b8'" stroke="#0f172a" stroke-width="0.8" />
                            <text y="13" text-anchor="start" x="-8" class="scene-label" :opacity="percent >= camps[0].mark ? 1 : 0.6" x-text="camps[0].name"></text>
                        </g>
                        <g :transform="`translate(${camps[1].x} ${camps[1].y})`">
                            <path d="M-6 0 L0 -9 L6 0 Z" :fill="percent >= camps[1].mark ? '#fbbf24' : '#94a3b8'" stroke="#0f172a" stroke-width="0.8" />
                            <text y="13" text-anchor="middle" x="0" class="scene-label" :opacity="percent >= camps[1].mark ? 1 : 0.6" x-text="camps[1].name"></text>
                        </g>
                        <g :transform="`translate(${camps[2].x} ${camps[2].y})`">
                            <path d="M-6 0 L0 -9 L6 0 Z" :fill="percent >= camps[2].mark ? '#fbbf24' : '#94a3b8'" stroke="#0f172a" stroke-width="0.8" />
                            <text y="13" text-anchor="middle" x="0" class="scene-label" :opacity="percent >= camps[2].mark ? 1 : 0.6" x-text="camps[2].name"></text>
                        </g>
                        <g :transform="`translate(${camps[3].x} ${camps[3].y})`">
                            <path d="M-6 0 L0 -9 L6 0 Z" :fill="percent >= camps[3].mark ? '#fbbf24' : '#94a3b8'" stroke="#0f172a" stroke-width="0.8" />
                            <text y="13" text-anchor="middle" x="0" class="scene-label" :opacity="percent >= camps[3].mark ? 1 : 0.6" x-text="camps[3].name"></text>
                        </g>
                        <g :transform="`translate(${camps[4].x} ${camps[4].y})`">
                            <path d="M-6 0 L0 -9 L6 0 Z" :fill="percent >= camps[4].mark ? '#fbbf24' : '#94a3b8'" stroke="#0f172a" stroke-width="0.8" />
                            <text y="-16" text-anchor="end" x="-10" class="scene-label" :opacity="percent >= camps[4].mark ? 1 : 0.6" x-text="camps[4].name"></text>
                        </g>

                        <g class="scene-climber" :style="`transform: translate(${climber.x}px, ${climber.y}px)`">
                            <circle r="9" fill="#fbbf24" opacity="0.35" class="scene-pulse" />
                            <circle r="3.5" fill="#fff" stroke="#0f172a" stroke-width="1" />
                            <text x="0" y="-9" text-anchor="middle" font-size="26" transform="scale(-1 1)">🚶</text>
                        </g>

                        <text x="14" y="22" class="scene-label" font-size="11" opacity="0.9">Pendakian Semeru</text>
                        <text x="786" y="22" text-anchor="end" class="scene-label" font-size="11" opacity="0.9" x-text="altitudeLabel"></text>
                    </svg>

                    <div class="px-4 pb-3 pt-3">
                        <div class="flex items-baseline justify-between gap-4">
                            <p class="text-sm text-stone-600">
                                <span class="text-2xl font-semibold tabular-nums text-stone-900" x-text="doneCount"></span>
                                dari <span x-text="respondents.length"></span> responden
                                <span class="text-stone-400">· <span x-text="Math.round(percent)"></span>%</span>
                            </p>
                            <button
                                type="button"
                                tabindex="-1"
                                x-on:click="toggleSound()"
                                :aria-pressed="!muted"
                                class="rounded-md px-2 py-1 text-xs text-stone-500 hover:bg-stone-100"
                                x-text="muted ? '🔇 Bunyi mati' : '🔊 Bunyi nyala'"
                            ></button>
                        </div>

                        <p class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-stone-500">
                            <span x-show="nextCampLabel" class="font-medium text-teal-700" x-text="nextCampLabel"></span>
                            <span x-show="remaining === 0 && respondents.length > 0" class="font-medium text-teal-700">Sudah di puncak 🌄</span>
                            <span x-show="etaLabel">Perkiraan selesai <span class="font-medium text-stone-700" x-text="etaLabel"></span></span>
                            <span x-show="todayCount > 0">Hari ini <span class="font-medium text-stone-700" x-text="todayCount"></span></span>
                            <span x-show="paceLabel">Rata-rata <span class="font-medium text-stone-700" x-text="paceLabel"></span></span>
                            <span x-show="bestLabel">Rekor <span class="font-medium text-stone-700" x-text="bestLabel"></span></span>
                        </p>

                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            <template x-for="badge in badges" :key="badge.id">
                                <span
                                    class="rounded-full border px-2 py-0.5 text-xs"
                                    :class="badge.earned ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-stone-200 bg-stone-50 text-stone-400'"
                                    :title="badge.hint"
                                >
                                    <span :class="badge.earned ? '' : 'opacity-40 grayscale'" x-text="badge.icon"></span>
                                    <span x-text="badge.name"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Ditaruh di atas kolom karena daftar nama yang terbuka menutupi area di bawahnya. --}}
                <div
                    class="mt-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 rounded-lg border border-teal-200 bg-teal-50 px-4 py-2"
                    :class="cheerPulse ? 'cheer-pop' : ''"
                    x-show="cheer"
                    role="status"
                >
                    <p>
                        <span class="font-semibold text-teal-900" x-text="cheer?.title"></span>
                        <span class="ml-1 text-sm text-teal-800" x-text="cheer?.detail"></span>
                    </p>
                    <p class="text-sm text-teal-800" x-show="lastSaved">
                        <button type="button" tabindex="-1" class="underline" x-on:click="pick(lastSaved, questions.length - 1)">Buka lagi</button>
                        <span class="text-teal-700/70">(Ctrl+Z)</span>
                    </p>
                </div>

                <p class="mt-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900" x-show="lockWarning" role="alert">
                    Responden ini sedang diisi oleh <span class="font-medium" x-text="locks[lockWarning]"></span>.
                    Tekan Enter sekali lagi kalau tetap ingin membukanya, atau pilih responden lain.
                </p>

                <label for="respondent-search" class="mt-3 block text-sm font-medium text-stone-700">Nama responden</label>

                {{-- Select dengan pencarian: daftar terbuka saat kolom difokus, menyaring saat diketik. --}}
                <div class="relative mt-1" x-on:click.outside="open = false">
                    <input
                        id="respondent-search"
                        type="text"
                        role="combobox"
                        aria-controls="respondent-options"
                        aria-autocomplete="list"
                        :aria-expanded="open"
                        :aria-activedescendant="open && matches.length ? `respondent-option-${highlight}` : null"
                        x-ref="name"
                        x-model="query"
                        x-on:focus="open = true"
                        x-on:click="open = true"
                        x-on:input="open = true; highlight = 0; browsing = false; lockWarning = null"
                        x-on:keydown="onNameKey($event)"
                        autocomplete="off"
                        placeholder="Pilih atau ketik nama / No. RM"
                        class="w-full rounded-lg border border-stone-300 bg-white py-3 pl-4 pr-12 text-lg focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                    <button
                        type="button"
                        tabindex="-1"
                        aria-label="Buka daftar nama"
                        x-on:click="open = !open; $refs.name.focus()"
                        class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-stone-400 hover:text-stone-700"
                    >
                        <svg class="size-5 transition-transform" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                        </svg>
                    </button>

                    <div
                        :class="open ? '' : 'hidden'"
                        class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-lg border border-stone-200 bg-white shadow-lg"
                    >
                        <ul id="respondent-options" role="listbox" class="max-h-64 overflow-y-auto" x-show="matches.length > 0">
                            <template x-for="(item, i) in matches" :key="item.id">
                                <li
                                    :id="`respondent-option-${i}`"
                                    role="option"
                                    :aria-selected="i === highlight && (browsing || query.trim() !== '')"
                                    x-on:click="pick(item)"
                                    class="flex cursor-pointer items-center justify-between gap-4 border-b border-stone-100 px-4 py-2 last:border-b-0"
                                    :class="i === highlight && (browsing || query.trim() !== '') ? 'bg-teal-50' : 'hover:bg-stone-50'"
                                >
                                    <span class="min-w-0 truncate">
                                        <span class="font-mono text-xs text-stone-400" x-show="item.code" x-text="item.code"></span>
                                        <span :class="item.done ? 'text-stone-400' : ''" x-text="item.name"></span>
                                        <span class="ml-1 text-xs text-stone-400" x-show="item.info" x-text="item.info"></span>
                                    </span>
                                    <span class="shrink-0 text-xs text-amber-700" x-show="locks[item.id] && !item.done">sedang diisi <span x-text="locks[item.id]"></span></span>
                                    <span class="shrink-0 text-xs text-teal-700" x-show="item.done">sudah terinput</span>
                                </li>
                            </template>
                        </ul>

                        <p class="px-4 py-3 text-sm text-stone-600" x-show="matches.length === 0 && query.trim() !== ''">
                            Tidak ada di daftar. Tekan <kbd class="rounded border border-stone-300 bg-white px-1.5 font-mono text-xs">Enter</kbd>
                            untuk menambahkan "<span class="font-medium" x-text="query.trim()"></span>" sebagai responden baru.
                        </p>

                        <p class="px-4 py-3 text-sm text-stone-500" x-show="matches.length === 0 && query.trim() === ''">
                            Belum ada responden. Ketik nama lalu Enter untuk menambahkan.
                        </p>

                        <p class="border-t border-stone-100 bg-stone-50 px-4 py-1.5 text-xs text-stone-500" x-show="matches.length > 0">
                            <span x-text="matches.length"></span> nama · ↑ ↓ pilih · Enter buka · Esc tutup
                        </p>
                    </div>
                </div>

            </div>

            {{-- Layar puncak: muncul sekali saat responden terakhir tersimpan. --}}
            <div
                :class="finale ? '' : 'hidden'"
                class="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/80 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="finale-title"
                x-cloak
            >
                <div class="cheer-pop w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-2xl">
                    <p class="text-5xl">🌄</p>
                    <h2 id="finale-title" class="mt-3 text-2xl font-semibold tracking-tight">Puncak Mahameru!</h2>
                    <p class="mt-1 text-sm text-stone-500">3.676 mdpl · semua responden terinput</p>

                    <dl class="mt-5 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-lg bg-stone-100 px-2 py-3">
                            <dt class="text-xs text-stone-500">Responden</dt>
                            <dd class="text-xl font-semibold tabular-nums" x-text="respondents.length"></dd>
                        </div>
                        <div class="rounded-lg bg-stone-100 px-2 py-3">
                            <dt class="text-xs text-stone-500">Soal terjawab</dt>
                            <dd class="text-xl font-semibold tabular-nums" x-text="(respondents.length * questions.length).toLocaleString('id-ID')"></dd>
                        </div>
                        <div class="rounded-lg bg-stone-100 px-2 py-3">
                            <dt class="text-xs text-stone-500">Rekor</dt>
                            <dd class="text-xl font-semibold tabular-nums" x-text="bestLabel ?? '–'"></dd>
                        </div>
                    </dl>

                    <p class="mt-4 text-sm text-stone-600">Kerja keras yang rapi. Datanya siap diolah.</p>

                    <div class="mt-5 flex flex-wrap justify-center gap-2">
                        <a href="{{ route('surveys.results', $survey) }}" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">Lihat hasil</a>
                        <a href="{{ route('surveys.export', $survey) }}" class="rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-50">Unduh Excel</a>
                        <button type="button" x-on:click="closeFinale()" class="rounded-md px-4 py-2 text-sm text-stone-500 hover:bg-stone-100">Tutup (Esc)</button>
                    </div>
                </div>
            </div>

            {{-- Tahap 2: jawab soal --}}
            <div :class="phase === 'answers' ? '' : 'hidden'" x-cloak>
                <div class="sticky top-0 z-10 -mx-4 border-b border-stone-200 bg-stone-100/95 px-4 py-3 backdrop-blur">
                    <div class="flex items-center justify-between gap-4">
                        <p class="truncate text-lg font-semibold">
                            <span class="font-mono text-sm font-normal text-stone-400" x-show="respondent?.code" x-text="respondent?.code"></span>
                            <span x-text="respondent?.name"></span>
                            <span class="ml-1 text-sm font-normal text-stone-500" x-show="respondent?.info" x-text="respondent?.info"></span>
                            <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-900" x-show="respondent?.done">mengubah</span>
                        </p>
                        <p class="shrink-0 text-sm tabular-nums text-stone-500">
                            <span x-show="combo >= 5" class="font-medium text-amber-700">🔥 <span x-text="combo"></span> beruntun ·</span>
                            <span x-show="elapsedLabel"><span x-text="elapsedLabel"></span> ·</span>
                            Soal <span class="font-semibold text-stone-900" x-text="current + 1"></span> / <span x-text="questions.length"></span>
                        </p>
                    </div>
                    <div class="mt-2 h-1 overflow-hidden rounded-full bg-stone-200" aria-hidden="true">
                        <div
                            class="h-full rounded-full bg-teal-600 transition-[width] duration-200 ease-out"
                            :style="`width: ${(answeredCount / questions.length) * 100}%`"
                        ></div>
                    </div>
                    <p class="mt-1 text-xs text-stone-500" x-show="!cancelArmed && !error && !saving">
                        Angka = pilih · <kbd class="font-mono">+</kbd> = Lainnya · <kbd class="font-mono">0</kbd> = kosong ·
                        Backspace = soal sebelumnya · Esc = batal
                    </p>
                    <p class="mt-1 text-xs font-medium text-amber-700" x-show="cancelArmed">
                        Tekan Esc sekali lagi untuk membatalkan input responden ini.
                    </p>
                    <p class="mt-1 text-xs font-medium text-stone-600" x-show="saving">Menyimpan…</p>
                    <p class="mt-1 text-xs font-medium text-red-600" x-show="error" x-text="error"></p>
                </div>

                <div class="mt-3 space-y-2 pb-[50vh]">
                    <template x-for="(q, i) in questions" :key="q.id">
                      <div>
                        <h2
                            class="pb-1 pt-3 text-sm font-semibold text-stone-600"
                            x-show="q.section && q.section !== questions[i - 1]?.section"
                            x-text="q.section"
                        ></h2>
                        <div
                            :id="`question-${i}`"
                            class="rounded-lg border bg-white px-4 py-3 transition-colors"
                            :class="{
                                'border-teal-600 ring-2 ring-teal-600': i === current && !(rejected && i === current),
                                'border-red-500 ring-2 ring-red-500': rejected && i === current,
                                'border-stone-200': i !== current,
                                'opacity-60': i !== current && isAnswered(i),
                            }"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <p class="font-medium"><span class="text-stone-400" x-text="`${i + 1}.`"></span> <span x-text="q.text"></span></p>
                                <span
                                    class="shrink-0 rounded bg-stone-900 px-2 py-0.5 font-mono text-sm text-white"
                                    x-show="i === current && buffer !== ''"
                                    x-text="`${buffer}_`"
                                ></span>
                            </div>

                            <div class="mt-2 flex flex-wrap gap-1.5 text-sm">
                                <template x-for="(option, n) in q.options" :key="option.id">
                                    <button
                                        type="button"
                                        tabindex="-1"
                                        x-on:click="clickOption(i, n + 1)"
                                        class="rounded-md px-2 py-1 text-left"
                                        :class="isSelected(i, n)
                                            ? 'bg-teal-700 text-white'
                                            : 'bg-stone-100 hover:bg-stone-200'"
                                    >
                                        <span class="font-mono text-xs opacity-70" x-text="n + 1"></span>
                                        <span x-text="option.label"></span>
                                    </button>
                                </template>

                                <button
                                    type="button"
                                    tabindex="-1"
                                    x-show="q.hasOther"
                                    x-on:click="clickOther(i)"
                                    class="rounded-md px-2 py-1 text-left"
                                    :class="otherLabel(i) !== null ? 'bg-amber-600 text-white' : 'bg-amber-100 text-amber-900 hover:bg-amber-200'"
                                >
                                    <span class="font-mono text-xs opacity-70">+</span>
                                    <span x-text="otherLabel(i) ?? 'Lainnya'"></span>
                                </button>

                                <span class="rounded-md bg-stone-200 px-2 py-1 text-stone-600" x-show="answers[i]?.type === 'blank'">
                                    <span class="font-mono text-xs opacity-70">0</span> Kosong
                                </span>
                            </div>

                            <template x-if="q.type !== 'choice'">
                                <div class="mt-2">
                                    <input
                                        type="text"
                                        :id="`value-${i}`"
                                        :inputmode="q.type === 'number' ? 'decimal' : 'text'"
                                        :value="answers[i]?.type === 'value' ? answers[i].text : ''"
                                        x-on:keydown="onValueKey($event, i)"
                                        x-on:focus="focusValue(i)"
                                        autocomplete="off"
                                        :placeholder="q.type === 'number' ? 'Ketik angka, lalu Enter' : 'Ketik jawaban, lalu Enter'"
                                        class="w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                                        :class="q.type === 'number' ? 'max-w-48 font-mono' : ''"
                                    >
                                    <p class="mt-1 text-xs text-stone-500">Enter tanpa isi = dikosongkan.</p>
                                </div>
                            </template>

                            <p class="mt-1.5 text-xs text-stone-500" x-show="q.multiple">
                                Boleh lebih dari satu: tekan tiap angka yang dicentang, lalu
                                <kbd class="rounded border border-stone-300 bg-white px-1 font-mono">Enter</kbd> untuk lanjut.
                            </p>

                            <div :class="otherOpen && i === current ? 'mt-2' : 'hidden'">
                                <input
                                    type="text"
                                    :id="`other-${i}`"
                                    x-model="otherText"
                                    x-on:keydown="onOtherKey($event)"
                                    maxlength="255"
                                    autocomplete="off"
                                    placeholder="Ketik jawaban Lainnya, lalu Enter"
                                    class="w-full rounded-md border border-amber-400 px-3 py-2 text-sm focus:border-amber-600 focus:outline-none focus:ring-1 focus:ring-amber-600"
                                >
                                <div class="mt-1 flex flex-wrap gap-1.5 text-sm" x-show="i === current && otherMatches.length > 0">
                                    <template x-for="(text, s) in (i === current ? otherMatches : [])" :key="text">
                                        <button
                                            type="button"
                                            tabindex="-1"
                                            x-on:click="otherText = text; document.getElementById(`other-${i}`).focus()"
                                            class="rounded-md px-2 py-0.5"
                                            :class="s === otherHighlight ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-900'"
                                            x-text="text"
                                        ></button>
                                    </template>
                                    <span class="self-center text-xs text-stone-400">↓ pilih · Tab isi</span>
                                </div>
                            </div>
                        </div>
                      </div>
                    </template>
                </div>
            </div>
        </div>
    @endif
</div>
