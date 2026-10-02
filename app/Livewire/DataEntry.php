<?php

namespace App\Livewire;

use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Respondent;
use App\Models\Response;
use App\Models\Survey;
use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Component;

class DataEntry extends Component
{
    use GuardsSurvey;

    public const ABILITY = 'enter';

    /** Lama tanda "sedang diisi" bertahan tanpa diperbarui. Layar memperbaruinya tiap beberapa detik. */
    private const LOCK_SECONDS = 45;

    public Survey $survey;

    /** @var array<int, int>|null id kolom tambahan responden, dimuat sekali per permintaan */
    private ?array $fieldIds = null;

    /**
     * Jawaban tersimpan milik satu responden, dalam bentuk yang dipakai layar input.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Renderless]
    public function load(int $respondentId): array
    {
        $respondent = $this->survey->respondents()->findOrFail($respondentId);
        $multiple = $this->survey->questions()->pluck('multiple', 'id');

        return Answer::whereIn('response_id', $respondent->response()->select('id'))
            ->get()
            ->groupBy('question_id')
            ->map(function ($rows, $questionId) use ($multiple) {
                $other = $rows->firstWhere('is_other', true);
                $options = $rows->pluck('option_id')->filter()->values();
                $value = $rows->first()->value;

                if ($value !== null && $value !== '') {
                    return ['q' => $questionId, 'type' => 'value', 'text' => $value];
                }

                if ($options->isEmpty() && ! $other) {
                    return ['q' => $questionId, 'type' => 'blank'];
                }

                if ($multiple->get($questionId)) {
                    return [
                        'q' => $questionId,
                        'type' => 'multi',
                        'options' => $options->all(),
                        'other' => (bool) $other,
                        'text' => $other?->other_text,
                    ];
                }

                return [
                    'q' => $questionId,
                    'type' => $other ? 'other' : 'option',
                    'option' => $options->first(),
                    'text' => $other?->other_text,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Simpan seluruh jawaban satu responden sekaligus. Dipanggil sekali per responden.
     *
     * @param  array<int, array<string, mixed>>  $answers
     */
    #[Renderless]
    public function save(int $respondentId, array $answers, bool $expectNew = false): array
    {
        $respondent = $this->survey->respondents()->findOrFail($respondentId);

        // Input bersama: penginput mengira responden ini belum diisi, padahal sudah disimpan
        // orang lain (atau tab lain) sejak ia membukanya. Jangan ditimpa diam-diam.
        if ($expectNew && ($existing = $respondent->response()->with('enteredBy')->first())) {
            return ['conflict' => [
                'by' => $existing->enteredBy?->name ?? 'pengguna lain',
                'at' => $existing->updated_at->timezone('Asia/Jakarta')->format('H:i'),
            ]];
        }
        $questions = $this->survey->questions()->with('options')->get()->keyBy('id');
        $given = collect($answers)->keyBy('q');

        $rows = $questions->flatMap(function (Question $question) use ($given) {
            $rows = $this->rowsFor($question, $given->get($question->id) ?? []);

            if ($rows === null) {
                throw ValidationException::withMessages([
                    'answers' => "Jawaban soal nomor {$question->position} tidak valid.",
                ]);
            }

            return array_map(fn (array $row) => ['question_id' => $question->id] + $row, $rows);
        });

        DB::transaction(function () use ($respondent, $rows) {
            $response = Response::firstOrCreate(
                ['respondent_id' => $respondent->id],
                ['survey_id' => $this->survey->id],
            );

            $response->answers()->delete();
            $response->answers()->createMany($rows->all());
            $response->forceFill(['user_id' => auth()->id()])->touch();
        });

        $this->release($respondentId);

        // Cadangan otomatis menumpang pada penyimpanan: dijalankan sesudah respons terkirim,
        // paling sering sekali per jarak minimum, jadi input tidak ikut melambat.
        defer(fn () => DatabaseBackup::run())->name('cadangan-database');

        return ['done' => $this->survey->responses()->count()];
    }

    /**
     * Tandai responden sedang diisi oleh pengguna ini, supaya penginput lain melihatnya.
     * Tanda kedaluwarsa sendiri kalau tidak diperbarui (tab ditutup, koneksi putus).
     */
    #[Renderless]
    public function claim(int $respondentId): void
    {
        $locks = $this->locks();
        $locks[$respondentId] = ['user' => auth()->id(), 'name' => auth()->user()->name, 'until' => now()->addSeconds(self::LOCK_SECONDS)->getTimestamp()];

        Cache::put($this->lockKey(), $locks, self::LOCK_SECONDS * 2);
    }

    #[Renderless]
    public function release(int $respondentId): void
    {
        $locks = $this->locks();

        if (($locks[$respondentId]['user'] ?? null) === auth()->id()) {
            unset($locks[$respondentId]);
            Cache::put($this->lockKey(), $locks, self::LOCK_SECONDS * 2);
        }
    }

    /**
     * Keadaan terkini untuk layar yang sedang terbuka: siapa saja yang sudah terinput,
     * responden yang sedang diisi orang lain, dan responden yang baru ditambahkan.
     *
     * @return array{done: array<int, int>, locks: array<int, string>, respondents: array<int, array<string, mixed>>}
     */
    #[Renderless]
    public function status(int $knownMaxId = 0, ?int $current = null): array
    {
        if ($current) {
            $this->claim($current);
        }

        return [
            'done' => $this->survey->responses()->pluck('respondent_id')->all(),
            'locks' => collect($this->locks())
                ->reject(fn (array $lock) => $lock['user'] === auth()->id())
                ->map(fn (array $lock) => $lock['name'])
                ->all(),
            'respondents' => $this->survey->respondents()->where('id', '>', $knownMaxId)->get()
                ->map(fn (Respondent $r) => $this->present($r, false))
                ->all(),
        ];
    }

    /**
     * @return array<int, array{user: int, name: string, until: int}> tanda yang masih berlaku, per id responden
     */
    private function locks(): array
    {
        return array_filter(Cache::get($this->lockKey(), []), fn (array $lock) => $lock['until'] > now()->getTimestamp());
    }

    private function lockKey(): string
    {
        return "sedang-diisi:{$this->survey->id}";
    }

    /**
     * Baris tabel answers untuk satu soal, atau null kalau jawabannya tidak cocok dengan soalnya.
     *
     * @param  array<string, mixed>  $answer
     * @return array<int, array{option_id: ?int, is_other: bool, other_text: ?string, value: ?string}>|null
     */
    private function rowsFor(Question $question, array $answer): ?array
    {
        $type = $answer['type'] ?? null;
        $empty = ['option_id' => null, 'is_other' => false, 'other_text' => null, 'value' => null];
        $option = fn (int $id) => ['option_id' => $id] + $empty;
        $other = function () use ($answer, $empty) {
            $text = trim((string) ($answer['text'] ?? ''));

            return ['is_other' => true, 'other_text' => $text === '' ? null : mb_substr($text, 0, 255)] + $empty;
        };

        if ($type === 'blank') {
            return [$empty];
        }

        // Soal isian: angka menerima koma maupun titik desimal dan disimpan dengan titik.
        if (! $question->isChoice()) {
            $text = trim((string) ($answer['text'] ?? ''));

            if ($type !== 'value' || $text === '') {
                return null;
            }

            if ($question->type === Question::TYPE_NUMBER) {
                $text = str_replace(',', '.', $text);

                return is_numeric($text) ? [['value' => (string) ($text + 0)] + $empty] : null;
            }

            return [['value' => mb_substr($text, 0, 1000)] + $empty];
        }

        if ($type === 'multi' && $question->multiple) {
            $ids = collect($answer['options'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $withOther = ! empty($answer['other']);

            if ($ids->diff($question->options->pluck('id'))->isNotEmpty()
                || ($withOther && ! $question->has_other)
                || ($ids->isEmpty() && ! $withOther)) {
                return null;
            }

            return [...$ids->map($option)->all(), ...($withOther ? [$other()] : [])];
        }

        if ($type === 'option' && ! $question->multiple && $question->options->contains('id', $answer['option'] ?? null)) {
            return [$option((int) $answer['option'])];
        }

        if ($type === 'other' && ! $question->multiple && $question->has_other) {
            return [$other()];
        }

        return null;
    }

    #[Renderless]
    public function addRespondent(string $name): array
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['name' => 'Nama tidak valid.']);
        }

        $respondent = $this->survey->respondents()->create(['name' => $name]);

        return $this->present($respondent, false);
    }

    /**
     * Perkiraan detik per responden, dari jarak waktu antar input yang berurutan.
     * Jarak di atas 10 menit dianggap jeda istirahat dan tidak dihitung.
     */
    private function pace(): ?float
    {
        $times = $this->survey->responses()->orderBy('created_at')->pluck('created_at')
            ->map(fn ($time) => $time->getTimestamp())
            ->values();

        $gaps = $times->skip(1)->values()
            ->map(fn (int $time, int $i) => $time - $times[$i])
            ->filter(fn (int $gap) => $gap >= 5 && $gap <= 600);

        return $gaps->count() >= 3 ? (float) $gaps->median() : null;
    }

    private function present(Respondent $respondent, bool $done): array
    {
        return [
            'id' => $respondent->id,
            'code' => $respondent->code,
            'name' => $respondent->name,
            'info' => implode(' · ', array_filter(array_map(
                fn (int $fieldId) => trim((string) ($respondent->extra[$fieldId] ?? '')),
                $this->fieldIds ??= $this->survey->respondentFields()->pluck('id')->all(),
            ), 'strlen')),
            'done' => $done,
        ];
    }

    public function render()
    {
        $questions = $this->survey->questions()->with('options')->get();
        $doneIds = $this->survey->responses()->pluck('respondent_id')->flip();

        $suggestions = Answer::whereIn('question_id', $questions->pluck('id'))
            ->where('is_other', true)
            ->whereNotNull('other_text')
            ->select('question_id', 'other_text', DB::raw('count(*) as total'))
            ->groupBy('question_id', 'other_text')
            ->orderByDesc('total')
            ->get()
            ->groupBy('question_id')
            ->map(fn ($group) => $group->pluck('other_text')->all());

        return view('livewire.data-entry', [
            'config' => [
                'surveyId' => $this->survey->id,
                'shared' => $this->survey->members()->exists(),
                'pace' => $this->pace(),
                'questions' => $questions->map(fn (Question $q) => [
                    'id' => $q->id,
                    'section' => $q->section,
                    'text' => $q->text,
                    'type' => $q->type,
                    'hasOther' => $q->has_other,
                    'multiple' => $q->multiple,
                    'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->all(),
                ])->all(),
                'respondents' => $this->survey->respondents()->get()
                    ->map(fn (Respondent $r) => $this->present($r, $doneIds->has($r->id)))
                    ->all(),
                'suggestions' => (object) $suggestions->all(),
            ],
        ])->title('Input · '.$this->survey->name);
    }
}
