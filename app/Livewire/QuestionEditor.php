<?php

namespace App\Livewire;

use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Answer;
use App\Models\Option;
use App\Models\Question;
use App\Models\Survey;
use App\Support\QuestionParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class QuestionEditor extends Component
{
    use GuardsSurvey;

    public const ABILITY = 'manage';

    public Survey $survey;

    public ?int $editingId = null;

    public string $text = '';

    public string $optionsText = '';

    public bool $hasOther = false;

    public bool $multiple = false;

    public string $section = '';

    public string $type = Question::TYPE_CHOICE;

    public string $variable = '';

    public string $bulkText = '';

    public bool $showBulk = false;

    public function save(): void
    {
        $this->validate(
            [
                'text' => 'required|string|max:1000',
                'section' => 'nullable|string|max:255',
                'type' => 'in:choice,number,text',
                'variable' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            ],
            [
                'text' => 'Pertanyaan wajib diisi, maksimal 1000 karakter.',
                'section' => 'Nama bagian maksimal 255 karakter.',
                'variable' => 'Nama variabel diawali huruf, hanya huruf, angka, dan garis bawah, maksimal 40 karakter.',
            ],
        );

        $isChoice = $this->type === Question::TYPE_CHOICE;
        [$labels, $otherFromText, $scores] = $isChoice ? QuestionParser::parseOptions($this->optionsText) : [[], false, []];

        if ($isChoice && $labels === []) {
            throw ValidationException::withMessages(['optionsText' => 'Isi minimal satu opsi jawaban.']);
        }

        $attributes = [
            'section' => trim($this->section) === '' ? null : trim($this->section),
            'text' => trim($this->text),
            'type' => $this->type,
            'variable' => trim($this->variable) === '' ? null : trim($this->variable),
            'has_other' => $isChoice && ($this->hasOther || $otherFromText),
            'multiple' => $isChoice && $this->multiple,
        ];

        DB::transaction(function () use ($labels, $scores, $attributes) {
            if ($this->editingId) {
                $question = $this->survey->questions()->findOrFail($this->editingId);

                // Jawaban pilihan dan jawaban isian disimpan berbeda, jadi jenis hanya boleh diganti selagi belum ada jawaban.
                if ($question->type !== $attributes['type'] && $question->answers()->exists()) {
                    throw ValidationException::withMessages(['type' => 'Jenis soal tidak bisa diganti karena sudah ada jawaban yang terinput.']);
                }

                $this->guardRemovals($question, $attributes['has_other'], $attributes['multiple']);
                $question->update($attributes);
            } else {
                $question = $this->survey->questions()->create($attributes + [
                    'position' => (int) $this->survey->questions()->max('position') + 1,
                ]);
            }

            $this->syncOptions($question, $labels, $scores);
        });

        $this->resetForm();
        $this->dispatch('question-saved');
    }

    public function edit(int $questionId): void
    {
        $question = $this->survey->questions()->with('options')->findOrFail($questionId);

        $this->resetErrorBag();
        $this->editingId = $question->id;
        $this->text = $question->text;
        $this->optionsText = $question->options
            ->map(fn (Option $option) => $option->label.($option->score === null ? '' : ' | '.$this->formatScore($option->score)))
            ->implode("\n");
        $this->type = $question->type;
        $this->variable = (string) $question->variable;
        $this->hasOther = $question->has_other;
        $this->multiple = $question->multiple;
        $this->section = (string) $question->section;
        $this->dispatch('question-editing');
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function delete(int $questionId): void
    {
        $question = $this->survey->questions()->findOrFail($questionId);

        DB::transaction(function () use ($question) {
            $question->answers()->delete();
            $question->delete();
            $this->renumber();
        });

        if ($this->editingId === $questionId) {
            $this->resetForm();
        }
    }

    public function move(int $questionId, int $direction): void
    {
        $questions = $this->survey->questions()->get();
        $index = $questions->search(fn (Question $q) => $q->id === $questionId);
        $target = $index === false ? null : $questions->get($index + $direction);

        if (! $target) {
            return;
        }

        $current = $questions[$index];
        [$a, $b] = [$current->position, $target->position];
        $current->update(['position' => $b]);
        $target->update(['position' => $a]);
    }

    public function importBulk(): void
    {
        $parsed = QuestionParser::parseQuestions($this->bulkText);

        if ($parsed === []) {
            throw ValidationException::withMessages(['bulkText' => 'Belum ada soal yang bisa dibaca.']);
        }

        foreach ($parsed as $i => $item) {
            if ($item['options'] === []) {
                throw ValidationException::withMessages([
                    'bulkText' => 'Soal ke-'.($i + 1).' ("'.str($item['text'])->limit(40).'") tidak punya opsi jawaban.',
                ]);
            }
        }

        DB::transaction(function () use ($parsed) {
            $position = (int) $this->survey->questions()->max('position');

            foreach ($parsed as $item) {
                $question = $this->survey->questions()->create([
                    'position' => ++$position,
                    'text' => $item['text'],
                    'has_other' => $item['has_other'],
                ]);

                $this->syncOptions($question, $item['options'], $item['scores']);
            }
        });

        $this->bulkText = '';
        $this->showBulk = false;
    }

    /**
     * Jawaban yang sudah terinput menunjuk ke baris opsi, jadi baris lama harus tetap
     * mewakili pilihan yang sama. Opsi dicocokkan lewat labelnya dulu, sehingga menyisipkan
     * atau mengurutkan ulang opsi tidak menggeser jawaban lama. Label yang tidak ketemu
     * dianggap perbaikan tulisan atas opsi lama yang tersisa, menurut urutannya.
     *
     * @param  array<int, string>  $labels
     * @param  array<int, float|null>  $scores
     */
    private function syncOptions(Question $question, array $labels, array $scores = []): void
    {
        $unmatched = $question->options()->get()->values();
        $normalize = fn (string $label) => mb_strtolower(trim($label));
        $kept = [];

        foreach ($labels as $i => $label) {
            $index = $unmatched->search(fn (Option $option) => $normalize($option->label) === $normalize($label));

            if ($index !== false) {
                $kept[$i] = $unmatched->pull($index);
            }
        }

        $unmatched = $unmatched->values();

        foreach ($labels as $i => $label) {
            $option = $kept[$i] ?? $unmatched->shift();

            if ($option) {
                $option->update(['label' => $label, 'position' => $i + 1, 'score' => $scores[$i] ?? null]);
            } else {
                $question->options()->create(['label' => $label, 'position' => $i + 1, 'score' => $scores[$i] ?? null]);
            }
        }

        foreach ($unmatched as $option) {
            if ($used = $option->answers()->count()) {
                throw ValidationException::withMessages([
                    'optionsText' => "Opsi \"{$option->label}\" sudah dipakai di {$used} jawaban, jadi tidak bisa dihapus.",
                ]);
            }

            $option->delete();
        }
    }

    private function guardRemovals(Question $question, bool $hasOther, bool $multiple): void
    {
        $multiAnswered = Answer::where('question_id', $question->id)
            ->select('response_id')
            ->groupBy('response_id')
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();

        if (! $multiple && $multiAnswered > 0) {
            throw ValidationException::withMessages([
                'multiple' => "Sudah ada {$multiAnswered} responden dengan lebih dari satu jawaban, jadi soal ini tidak bisa dijadikan satu jawaban.",
            ]);
        }

        if (! $hasOther && ($used = Answer::where('question_id', $question->id)->where('is_other', true)->count())) {
            throw ValidationException::withMessages([
                'hasOther' => "Jawaban Lainnya sudah dipakai di {$used} jawaban, jadi tidak bisa dimatikan.",
            ]);
        }
    }

    private function formatScore(float $score): string
    {
        return rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.');
    }

    private function renumber(): void
    {
        foreach ($this->survey->questions()->get() as $i => $question) {
            $question->update(['position' => $i + 1]);
        }
    }

    // Nama bagian sengaja tidak dikosongkan: soal berikutnya biasanya masih di bagian yang sama.
    private function resetForm(): void
    {
        $this->reset('editingId', 'text', 'optionsText', 'hasOther', 'multiple', 'type', 'variable');
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.question-editor', [
            'questions' => $this->survey->questions()->with('options')->get(),
        ])->title('Soal · '.$this->survey->name);
    }
}
