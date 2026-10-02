<?php

namespace App\Analysis;

use App\Models\Answer;
use App\Models\Question;
use App\Models\Response;
use App\Models\Scale;
use App\Models\Survey;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Seluruh jawaban satu survei yang dimuat sekali, plus perhitungan skor per butir dan per
 * skala. Dipakai bersama oleh tab Hasil dan unduhan, supaya angkanya selalu sama.
 */
class SurveyData
{
    /** @var Collection<int, Question> */
    public Collection $questions;

    /** @var Collection<int, Scale> */
    public Collection $scales;

    /** @var Collection<int, Response> diurutkan menurut nama responden */
    public Collection $responses;

    /** @var array<int, Collection> jawaban per response, dikelompokkan per soal */
    private array $answers = [];

    public function __construct(public Survey $survey)
    {
        $this->questions = $survey->questions()->with('options')->get();
        $this->scales = $survey->scales()->get();

        $this->responses = $survey->responses()
            ->with(['respondent', 'answers'])
            ->join('respondents', 'respondents.id', '=', 'responses.respondent_id')
            ->orderBy('respondents.name')
            ->select('responses.*')
            ->get();

        foreach ($this->responses as $response) {
            $this->answers[$response->id] = $response->answers->groupBy('question_id');
        }
    }

    /**
     * @return Collection<int, Answer>
     */
    public function answers(Response $response, Question $question): Collection
    {
        return $this->answers[$response->id]->get($question->id, collect());
    }

    /**
     * Soal dikosongkan: tidak ada baris jawaban, atau barisnya tanpa pilihan, Lainnya, maupun isian.
     */
    public function isBlank(Response $response, Question $question): bool
    {
        return $this->answers($response, $question)
            ->every(fn ($answer) => $answer->option_id === null && ! $answer->is_other && ($answer->value === null || $answer->value === ''));
    }

    /**
     * Isian soal angka/teks.
     */
    public function value(Response $response, Question $question): ?string
    {
        $value = $this->answers($response, $question)->first()?->value;

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * Pemeriksaan null di sini harus ketat (containsStrict): skor 0 adalah skor yang sah.
     *
     * Skor satu butir: skor opsi yang dipilih (dijumlahkan pada soal multi-jawaban), atau
     * angkanya sendiri pada soal isian angka. Null kalau kosong, "Lainnya", atau opsinya belum diberi skor.
     */
    public function itemScore(Response $response, Question $question): ?float
    {
        if ($this->isBlank($response, $question)) {
            return null;
        }

        if ($question->type === Question::TYPE_NUMBER) {
            return (float) $this->value($response, $question);
        }

        if (! $question->isChoice()) {
            return null;
        }

        $scores = $this->answers($response, $question)
            ->whereNotNull('option_id')
            ->map(fn ($answer) => $question->options->firstWhere('id', $answer->option_id)?->score);

        return $scores->isEmpty() || $scores->containsStrict(null) ? null : (float) $scores->sum();
    }

    /**
     * @return Collection<int, Question>
     */
    public function scaleQuestions(Scale $scale): Collection
    {
        return $this->questions->where('scale_id', $scale->id)->values();
    }

    /**
     * Skor total skala; null kalau ada butir yang tidak punya skor.
     */
    public function scaleTotal(Response $response, Scale $scale): ?float
    {
        $scores = $this->scaleQuestions($scale)->map(fn (Question $question) => $this->itemScore($response, $question));

        return $scores->isEmpty() || $scores->containsStrict(null) ? null : (float) $scores->sum();
    }

    /**
     * Rentang skor total yang mungkin, dari skor opsi terendah dan tertinggi tiap butir.
     *
     * @return array{0: float, 1: float}|null
     */
    public function scaleRange(Scale $scale): ?array
    {
        $min = 0.0;
        $max = 0.0;

        foreach ($this->scaleQuestions($scale) as $question) {
            $scores = $question->options->pluck('score')->filter(fn ($score) => $score !== null);

            if (! $question->isChoice() || $scores->isEmpty()) {
                return null;
            }

            $min += $question->multiple ? min(0, $scores->filter(fn ($s) => $s < 0)->sum()) : $scores->min();
            $max += $question->multiple ? $scores->filter(fn ($s) => $s > 0)->sum() : $scores->max();
        }

        return [$min, $max];
    }

    /**
     * Nama variabel untuk unduhan dan tab Hasil.
     */
    public static function questionVariable(Question $question): string
    {
        return self::variableName((string) $question->variable) ?: 'q'.$question->position;
    }

    public static function scaleVariable(Scale $scale): string
    {
        return self::variableName((string) $scale->variable) ?: (self::variableName($scale->name) ?: 'skala'.$scale->position);
    }

    /**
     * Ubah teks bebas menjadi nama variabel yang sah di SPSS: huruf kecil, angka, garis
     * bawah, diawali huruf, paling panjang 40 karakter.
     */
    public static function variableName(string $text): string
    {
        $name = trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(Str::ascii($text))), '_');

        if ($name === '') {
            return '';
        }

        return substr(preg_match('/^[a-z]/', $name) ? $name : 'v_'.$name, 0, 40);
    }
}
