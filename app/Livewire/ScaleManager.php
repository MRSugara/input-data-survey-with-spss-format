<?php

namespace App\Livewire;

use App\Analysis\Stats;
use App\Analysis\SurveyData;
use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Question;
use App\Models\Scale;
use App\Models\Survey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Skala: sekelompok soal berskor yang dijumlahkan menjadi skor total, lalu dikategorikan
 * menurut batas bawah. Skor tiap opsi diatur di tab Soal atau diisi sekaligus dari sini.
 */
class ScaleManager extends Component
{
    use GuardsSurvey;

    public const ABILITY = 'manage';

    public Survey $survey;

    public ?int $editingId = null;

    public string $name = '';

    public string $variable = '';

    public string $questionsText = '';

    public string $categoriesText = '';

    public string $scoresText = '';

    public function save(): void
    {
        $this->validate(
            [
                'name' => 'required|string|max:255',
                'variable' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            ],
            [
                'name' => 'Nama skala wajib diisi.',
                'variable' => 'Nama variabel diawali huruf, hanya huruf, angka, dan garis bawah, maksimal 40 karakter.',
            ],
        );

        $questions = $this->parseQuestions();
        $categories = $this->parseCategories();
        $scores = $this->parseScores($questions);

        DB::transaction(function () use ($questions, $categories, $scores) {
            $attributes = [
                'name' => trim($this->name),
                'variable' => trim($this->variable) === '' ? null : trim($this->variable),
                'categories' => $categories ?: null,
            ];

            $scale = $this->editingId
                ? tap($this->survey->scales()->findOrFail($this->editingId))->update($attributes)
                : $this->survey->scales()->create($attributes + ['position' => (int) $this->survey->scales()->max('position') + 1]);

            $this->survey->questions()->where('scale_id', $scale->id)->update(['scale_id' => null]);
            $this->survey->questions()->whereIn('id', $questions->pluck('id'))->update(['scale_id' => $scale->id]);

            if ($scores) {
                foreach ($questions as $question) {
                    foreach ($question->options as $i => $option) {
                        $option->update(['score' => $scores[$i]]);
                    }
                }
            }
        });

        $this->resetForm();
    }

    /**
     * Daftar nomor soal seperti "10-25, 30".
     *
     * @return Collection<int, Question>
     */
    private function parseQuestions()
    {
        $positions = [];

        foreach (preg_split('/[,;\s]+/', trim($this->questionsText), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (! preg_match('/^(\d+)(?:\s*[-–]\s*(\d+))?$/u', $part, $match)) {
                throw ValidationException::withMessages(['questionsText' => "\"{$part}\" bukan nomor soal. Contoh: 10-25, 30"]);
            }

            $positions = [...$positions, ...range((int) $match[1], (int) ($match[2] ?? $match[1]))];
        }

        $positions = array_values(array_unique($positions));
        $questions = $this->survey->questions()->with('options')->whereIn('position', $positions)->get();

        if ($positions === [] || $questions->count() !== count($positions)) {
            throw ValidationException::withMessages(['questionsText' => 'Isi nomor soal yang ada di survei ini. Contoh: 10-25, 30']);
        }

        if ($text = $questions->firstWhere('type', Question::TYPE_TEXT)) {
            throw ValidationException::withMessages(['questionsText' => "Soal nomor {$text->position} adalah isian teks, jadi tidak bisa diberi skor."]);
        }

        return $questions;
    }

    /**
     * Satu kategori per baris, "Label | batas bawah", diurutkan dari batas terendah.
     *
     * @return array<int, array{label: string, min: float}>
     */
    private function parseCategories(): array
    {
        $categories = [];

        foreach (preg_split('/\R/u', $this->categoriesText) as $line) {
            if (trim($line) === '') {
                continue;
            }

            if (! preg_match('/^(.+?)\s*\|\s*(-?\d+(?:[.,]\d+)?)\s*$/u', trim($line), $match)) {
                throw ValidationException::withMessages(['categoriesText' => "Baris \"{$line}\" harus berbentuk: Label | batas bawah. Contoh: Sedang | 6"]);
            }

            $categories[] = ['label' => trim($match[1]), 'min' => (float) str_replace(',', '.', $match[2])];
        }

        usort($categories, fn ($a, $b) => $a['min'] <=> $b['min']);

        return $categories;
    }

    /**
     * Skor opsi sekaligus, mis. "4, 3, 2, 1" untuk opsi pertama sampai keempat tiap soal.
     *
     * @param  Collection<int, Question>  $questions
     * @return array<int, float>
     */
    private function parseScores($questions): array
    {
        if (trim($this->scoresText) === '') {
            return [];
        }

        // Dipisah spasi, titik koma, atau koma; koma dibaca sebagai desimal hanya kalau ada pemisah lain.
        $text = trim($this->scoresText);
        $parts = preg_split(preg_match('/[;\s]/', $text) ? '/[;\s]+|,\s+/' : '/,/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $scores = [];

        foreach ($parts as $part) {
            $part = rtrim($part, ',');

            if (! is_numeric(str_replace(',', '.', $part))) {
                throw ValidationException::withMessages(['scoresText' => "\"{$part}\" bukan angka. Contoh: 4 3 2 1"]);
            }

            $scores[] = (float) str_replace(',', '.', $part);
        }

        $mismatch = $questions->first(fn (Question $question) => $question->options->count() !== count($scores));

        if ($mismatch) {
            throw ValidationException::withMessages([
                'scoresText' => 'Ada '.count($scores)." skor, tetapi soal nomor {$mismatch->position} punya {$mismatch->options->count()} opsi. Atur skor soal itu di tab Soal, atau keluarkan dari skala ini.",
            ]);
        }

        return $scores;
    }

    public function edit(int $scaleId): void
    {
        $scale = $this->survey->scales()->findOrFail($scaleId);

        $this->resetErrorBag();
        $this->editingId = $scale->id;
        $this->name = $scale->name;
        $this->variable = (string) $scale->variable;
        $this->questionsText = $this->ranges($scale->questions()->pluck('position')->all());
        $this->categoriesText = collect($scale->categories ?? [])
            ->map(fn ($category) => $category['label'].' | '.$this->number($category['min']))
            ->implode("\n");
        $this->scoresText = '';
    }

    /**
     * Isi kolom kategori dari data yang sudah terinput, untuk skala yang sedang diubah:
     * "median" membagi dua (di bawah / mulai dari median), "sd" membagi tiga dengan batas
     * rata-rata − SD dan rata-rata + SD. Hasilnya masih bisa disunting sebelum disimpan.
     */
    public function fillCategories(string $method): void
    {
        $data = new SurveyData($this->survey);
        $scale = $data->scales->firstWhere('id', $this->editingId);

        if (! $scale) {
            return;
        }

        $totals = $data->responses
            ->map(fn ($response) => $data->scaleTotal($response, $scale))
            ->filter(fn ($total) => $total !== null)
            ->values()
            ->all();

        if (count($totals) < 2) {
            throw ValidationException::withMessages(['categoriesText' => 'Belum cukup data berskor untuk menghitung batas kategori.']);
        }

        $lowest = $data->scaleRange($scale)[0] ?? min($totals);

        $categories = $method === 'median'
            ? ['Rendah' => $lowest, 'Tinggi' => Stats::median($totals)]
            : ['Rendah' => $lowest, 'Sedang' => Stats::mean($totals) - Stats::sd($totals), 'Tinggi' => Stats::mean($totals) + Stats::sd($totals)];

        $this->resetErrorBag('categoriesText');
        $this->categoriesText = collect($categories)
            ->map(fn (float $min, string $label) => $label.' | '.$this->number(round($min, 2)))
            ->implode("\n");
    }

    public function delete(int $scaleId): void
    {
        $scale = $this->survey->scales()->findOrFail($scaleId);

        DB::transaction(function () use ($scale) {
            $this->survey->questions()->where('scale_id', $scale->id)->update(['scale_id' => null]);
            $scale->delete();
        });

        if ($this->editingId === $scaleId) {
            $this->resetForm();
        }
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'variable', 'questionsText', 'categoriesText', 'scoresText');
        $this->resetErrorBag();
    }

    /**
     * [10, 11, 12, 30] menjadi "10-12, 30".
     *
     * @param  array<int, int>  $positions
     */
    private function ranges(array $positions): string
    {
        sort($positions);
        $ranges = [];

        foreach ($positions as $position) {
            $last = array_key_last($ranges);

            if ($last !== null && $ranges[$last][1] === $position - 1) {
                $ranges[$last][1] = $position;
            } else {
                $ranges[] = [$position, $position];
            }
        }

        return implode(', ', array_map(fn ($range) => $range[0] === $range[1] ? (string) $range[0] : "{$range[0]}-{$range[1]}", $ranges));
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    public function render()
    {
        $data = new SurveyData($this->survey);

        $scales = $data->scales->map(function (Scale $scale) use ($data) {
            $questions = $data->scaleQuestions($scale);

            return [
                'scale' => $scale,
                'variable' => SurveyData::scaleVariable($scale),
                'questions' => $this->ranges($questions->pluck('position')->all()),
                'count' => $questions->count(),
                'range' => ($range = $data->scaleRange($scale)) ? $this->number($range[0]).' – '.$this->number($range[1]) : null,
                'unscored' => $questions
                    ->filter(fn (Question $q) => $q->isChoice() && $q->options->contains(fn ($option) => $option->score === null))
                    ->pluck('position')
                    ->all(),
                'categories' => collect($scale->categories ?? [])->map(fn ($c) => $c['label'].' ≥ '.$this->number($c['min']))->all(),
            ];
        });

        return view('livewire.scale-manager', [
            'scales' => $scales,
            'questionCount' => $data->questions->count(),
        ])->title('Skala · '.$this->survey->name);
    }
}
