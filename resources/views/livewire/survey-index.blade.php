<div>
    <h1 class="text-xl font-semibold tracking-tight">Survei</h1>

    <form wire:submit="create" class="mt-4 flex gap-2">
        <input
            type="text"
            wire:model="name"
            placeholder="Nama survei baru"
            autofocus
            class="w-full max-w-md rounded-md border border-stone-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
        <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
            Buat survei
        </button>
    </form>
    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

    <div class="mt-6 space-y-2">
        @forelse ($surveys as $survey)
            <div wire:key="survey-{{ $survey->id }}" class="flex items-center justify-between rounded-lg border border-stone-200 bg-white px-4 py-3">
                <div>
                    <a href="{{ route('surveys.questions', $survey) }}" class="font-medium hover:text-teal-700">{{ $survey->name }}</a>
                    <p class="mt-0.5 text-sm text-stone-500">
                        {{ $survey->questions_count }} soal · {{ $survey->responses_count }} / {{ $survey->respondents_count }} responden terinput
                    </p>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <a href="{{ route('surveys.entry', $survey) }}" class="rounded-md bg-teal-700 px-3 py-1.5 font-medium text-white hover:bg-teal-800">Input</a>
                    <button
                        type="button"
                        wire:click="delete({{ $survey->id }})"
                        wire:confirm="Hapus survei &quot;{{ $survey->name }}&quot; beserta semua soal, responden, dan jawabannya?"
                        class="text-stone-400 hover:text-red-600"
                    >Hapus</button>
                </div>
            </div>
        @empty
            <p class="rounded-lg border border-dashed border-stone-300 px-4 py-8 text-center text-sm text-stone-500">
                Belum ada survei. Ketik nama di atas lalu tekan Enter.
            </p>
        @endforelse
    </div>
</div>
