@props(['survey', 'active'])

@php
    $tabs = [
        'questions' => 'Soal',
        'scales' => 'Skala',
        'respondents' => 'Responden',
        'entry' => 'Input',
        'results' => 'Hasil',
    ];
@endphp

<div class="mb-6">
    <h1 class="text-xl font-semibold tracking-tight">{{ $survey->name }}</h1>
    <nav class="mt-3 flex gap-1 border-b border-stone-200">
        @foreach ($tabs as $route => $label)
            <a
                href="{{ route('surveys.'.$route, $survey) }}"
                @class([
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    'border-teal-600 text-teal-700' => $active === $route,
                    'border-transparent text-stone-500 hover:text-stone-900' => $active !== $route,
                ])
            >{{ $label }}</a>
        @endforeach
    </nav>
</div>
