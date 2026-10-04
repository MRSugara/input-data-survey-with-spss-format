<?php

namespace App\Spss;

use App\Analysis\SurveyData;
use App\Models\Question;
use App\Models\Response;
use App\Models\Survey;
use App\Spss\Profiles\TbSurveyProfile;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use SPSS\Sav\Variable;
use SPSS\Sav\Writer;

/**
 * Menyusun data survei menjadi file SPSS (.sav): jawaban dijadikan kode angka, lengkap
 * dengan label variabel, label nilai, dan skala ukur.
 *
 * Aturan umum, berlaku untuk survei apa pun:
 *  - soal satu jawaban  -> satu variabel, kode = nomor urut opsi, "Lainnya" = kode sesudah opsi terakhir
 *  - soal multi-jawaban -> satu variabel 1/0 per opsi
 *  - soal dikosongkan   -> system-missing
 *
 * Survei yang cocok dengan sebuah profil mendapat nama variabel, pengodean, dan skor
 * total khusus (lihat App\Spss\Profiles).
 */
class SpssExporter
{
    /**
     * @return array<int, array{name: string, label: string, type: string, decimals?: int, measure?: string, values?: array<int|string, string>, data: array<int, mixed>}>
     */
    public function variables(Survey $survey): array
    {
        $data = new SurveyData($survey);
        $profile = TbSurveyProfile::matches($data->questions) ? new TbSurveyProfile : null;
        $responses = $data->responses;

        $variables = [
            ['name' => 'no', 'label' => 'Nomor urut', 'type' => 'number', 'measure' => 'scale', 'data' => $responses->isEmpty() ? [] : range(1, $responses->count())],
            ['name' => 'no_rm', 'label' => $profile ? 'Nomor rekam medis' : 'Kode responden', 'type' => 'string', 'data' => $responses->map(fn ($r) => (string) $r->respondent->code)->all()],
            ['name' => 'nama', 'label' => 'Nama responden', 'type' => 'string', 'data' => $responses->map(fn ($r) => $r->respondent->name)->all()],
            ...$this->respondentFields($survey, $responses),
        ];

        foreach ($data->questions as $question) {
            $answers = $responses->map(fn ($response) => $data->answers($response, $question)->values());
            $spec = $profile?->question($question) ?? ['name' => SurveyData::questionVariable($question)];

            array_push($variables, ...match (true) {
                ! $question->isChoice() => [$this->valueVariable($question, $data, $spec)],
                $question->multiple => $this->multipleChoice($question, $answers, $spec),
                default => $this->singleChoice($question, $answers, $spec),
            });
        }

        $variables = [...$variables, ...$this->scaleVariables($data, $profile)];

        // Bab IV skripsi TB menyatakan seluruh data berskala ordinal; tanda skala ukur di SPSS
        // mengikutinya. Ini hanya label di SPSS, tidak mengubah nilai maupun hasil uji.
        if ($profile) {
            $variables = array_map(fn (array $variable) => $variable['type'] === 'number' && $variable['name'] !== 'no'
                ? array_merge($variable, ['measure' => 'ordinal'])
                : $variable, $variables);
        }

        return $this->uniqueNames($variables);
    }

    /**
     * Kolom tambahan responden. Kolom yang semua isinya angka diekspor sebagai variabel numerik.
     *
     * @param  Collection<int, Response>  $responses
     */
    private function respondentFields(Survey $survey, Collection $responses): array
    {
        return $survey->respondentFields()->get()->map(function ($field) use ($responses) {
            $values = $responses->map(fn ($response) => trim((string) ($response->respondent->extra[$field->id] ?? '')));
            $name = SurveyData::variableName($field->name) ?: 'kolom'.$field->position;

            return $this->numericOrText($name, $field->name, $values->all());
        })->all();
    }

    /**
     * Soal isian: angka menjadi variabel numerik berskala, teks menjadi variabel string.
     *
     * @param  array<string, mixed>  $spec
     */
    private function valueVariable(Question $question, SurveyData $data, array $spec): array
    {
        $values = $data->responses->map(fn ($response) => (string) $data->value($response, $question))->all();
        $name = $spec['name'] ?? 'q'.$question->position;

        if ($question->type === Question::TYPE_TEXT) {
            return ['name' => $name, 'label' => $question->text, 'type' => 'string', 'data' => $values];
        }

        return $this->numericOrText($name, $question->text, $values);
    }

    /**
     * @param  array<int, string>  $values
     */
    private function numericOrText(string $name, string $label, array $values): array
    {
        $filled = array_filter($values, fn ($value) => $value !== '');
        $numeric = $filled !== [] && array_filter($filled, fn ($value) => ! is_numeric(str_replace(',', '.', $value))) === [];

        if (! $numeric) {
            return ['name' => $name, 'label' => $label, 'type' => 'string', 'data' => $values];
        }

        $data = array_map(fn ($value) => $value === '' ? null : (float) str_replace(',', '.', $value), $values);

        return ['name' => $name, 'label' => $label, 'type' => 'number', 'measure' => 'scale', 'decimals' => $this->decimals($data), 'data' => $data];
    }

    /**
     * Skor per butir, skor total, dan kategori untuk tiap skala yang diatur di tab Skala.
     */
    private function scaleVariables(SurveyData $data, ?TbSurveyProfile $profile = null): array
    {
        $variables = [];

        foreach ($data->scales as $scale) {
            $name = SurveyData::scaleVariable($scale);

            foreach ($data->scaleQuestions($scale) as $question) {
                $scores = $data->responses->map(fn ($response) => $data->itemScore($response, $question))->all();
                $variables[] = [
                    'name' => ($profile?->question($question)['name'] ?? SurveyData::questionVariable($question)).'_skor',
                    'label' => "Skor {$scale->name}: {$question->text}",
                    'type' => 'number',
                    'measure' => 'scale',
                    'decimals' => $this->decimals($scores),
                    'data' => $scores,
                ];
            }

            $totals = $data->responses->map(fn ($response) => $data->scaleTotal($response, $scale))->all();
            $range = $data->scaleRange($scale);
            $variables[] = [
                'name' => $name.'_total',
                'label' => "Skor total {$scale->name}".($range ? ' ('.$this->number($range[0]).'-'.$this->number($range[1]).')' : ''),
                'type' => 'number',
                'measure' => 'scale',
                'decimals' => $this->decimals($totals),
                'data' => $totals,
            ];

            if ($scale->categories) {
                $variables[] = [
                    'name' => $name.'_kategori',
                    'label' => "Kategori {$scale->name}",
                    'type' => 'number',
                    'measure' => 'ordinal',
                    'values' => collect($scale->categories)->mapWithKeys(fn ($category, $i) => [$i + 1 => $category['label']])->all(),
                    'data' => array_map(fn ($total) => ($index = $scale->categoryIndex($total)) === null ? null : $index + 1, $totals),
                ];
            }
        }

        return $variables;
    }

    /**
     * @param  array<int, float|int|null>  $values
     */
    private function decimals(array $values): int
    {
        return array_filter($values, fn ($value) => $value !== null && floor($value) != $value) === [] ? 0 : 2;
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    /**
     * SPSS menolak nama variabel kembar; yang bentrok diberi akhiran angka.
     *
     * @param  array<int, array<string, mixed>>  $variables
     * @return array<int, array<string, mixed>>
     */
    private function uniqueNames(array $variables): array
    {
        $seen = [];

        foreach ($variables as &$variable) {
            $base = $variable['name'];
            $suffix = 1;

            while (isset($seen[mb_strtolower($variable['name'])])) {
                $variable['name'] = $base.'_'.++$suffix;
            }

            $seen[mb_strtolower($variable['name'])] = true;
        }

        return $variables;
    }

    public function write(Survey $survey, string $path): void
    {
        $writer = new Writer([
            'header' => [
                'prodName' => '@(#) Input Data Cepat',
                'fileLabel' => mb_substr($survey->name, 0, 64),
            ],
            // Tanpa ini pustaka menulis penanda system-missing sebagai 0, sehingga SPSS
            // menganggap semua jawaban berkode 0 ("Tidak") sebagai data kosong.
            'info' => [
                'machineInteger' => ['machineCode' => 720, 'version' => [23, 0, 0]],
                'machineFloatingPoint' => [
                    'sysmis' => -1.7976931348623157e+308,
                    'highest' => 1.7976931348623157e+308,
                    'lowest' => -1.7976931348623155e+308,
                ],
            ],
            'variables' => array_map($this->toSavVariable(...), $this->variables($survey)),
        ]);

        $writer->save($path);
    }

    /**
     * Data berkode yang sama dengan file .sav, untuk dibuka di Excel atau diimpor ke SPSS:
     * lembar "Data" berisi angkanya, lembar "Buku kode" berisi label variabel dan arti tiap kode.
     */
    public function writeXlsx(Survey $survey, string $path): void
    {
        $variables = $this->variables($survey);
        $bold = (new Style)->withFontBold(true);

        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Data');
        $writer->addRow(Row::fromValuesWithStyle(array_column($variables, 'name'), $bold));

        foreach (array_keys($variables[0]['data']) as $case) {
            $writer->addRow(Row::fromValues(array_map(fn (array $variable) => $variable['data'][$case], $variables)));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Buku kode');
        $writer->addRow(Row::fromValuesWithStyle(['Variabel', 'Label', 'Skala ukur', 'Kode'], $bold));

        foreach ($variables as $variable) {
            $values = $variable['values'] ?? [];
            ksort($values);

            $writer->addRow(Row::fromValues([
                $variable['name'],
                $variable['label'],
                $variable['type'] === 'string' ? 'teks' : ($variable['measure'] ?? 'nominal'),
                implode('; ', array_map(fn ($code, $label) => "{$code} = {$label}", array_keys($values), $values)),
            ]));
        }

        $writer->close();
    }

    /**
     * @param  Collection<int, Collection>  $answers  jawaban soal ini, satu koleksi per responden
     * @param  array<string, mixed>  $spec
     */
    private function singleChoice(Question $question, Collection $answers, array $spec): array
    {
        $name = $spec['name'] ?? 'q'.$question->position;
        $label = $spec['label'] ?? $question->text;
        $codes = $spec['codes'] ?? range(1, max(1, $question->options->count()));
        $codeOf = $question->options->pluck('id')->combine(array_slice($codes, 0, $question->options->count()));
        $otherCode = $question->options->count() + 1;

        $values = $spec['values'] ?? $question->options->mapWithKeys(fn ($option) => [$codeOf[$option->id] => $option->label])->all();
        $texts = $answers->map(fn ($given) => trim((string) $given->firstWhere('is_other', true)?->other_text));

        $data = $answers->map(function ($given) use ($codeOf, $otherCode) {
            $answer = $given->first();

            return match (true) {
                $answer === null => null,
                (bool) $answer->is_other => $otherCode,
                default => $codeOf[$answer->option_id] ?? null,
            };
        });

        $main = ['name' => $name, 'label' => $label, 'type' => 'number', 'measure' => $spec['measure'] ?? 'nominal', 'values' => $values, 'data' => $data->all()];

        if (! $question->has_other) {
            return [$main];
        }

        $main['values'][$otherCode] ??= 'Lainnya';
        $values = array_diff_key($values, [$otherCode => true]);

        // Rincian: tiap isian "Lainnya" yang berbeda jadi kategori sendiri, yang terbanyak lebih dulu.
        $detailCodes = $texts->filter()->map(fn ($text) => mb_strtolower($text))->countBy()->sortKeys()->sortDesc()->keys()
            ->values()->mapWithKeys(fn ($text, $i) => [$text => $otherCode + $i]);

        // "Lainnya" yang dicentang tanpa isian mendapat kode tersendiri sesudah semua isian.
        $untyped = $otherCode + $detailCodes->count();
        $detail = $data->map(fn ($code, $i) => $code === $otherCode ? ($detailCodes[mb_strtolower($texts[$i])] ?? $untyped) : $code);

        return [
            $main,
            // Kolom teks isian bisa dilewati (profil TB): isinya sudah terwakili kode angka di "_rinci".
            ...(($spec['otherText'] ?? true) ? [['name' => $name.'_lain', 'label' => $label.' lainnya (isian)', 'type' => 'string', 'data' => $texts->all()]] : []),
            [
                'name' => $name.'_rinci',
                'label' => $label.' (isian Lainnya dirinci)',
                'type' => 'number',
                'measure' => 'nominal',
                'values' => $values + $detailCodes->mapWithKeys(fn ($code, $text) => [$code => mb_convert_case($text, MB_CASE_TITLE)])->all()
                    + ($detail->contains($untyped) ? [$untyped => 'Lainnya (tanpa isian)'] : []),
                'data' => $detail->all(),
            ],
        ];
    }

    /**
     * @param  Collection<int, Collection>  $answers
     * @param  array<string, mixed>  $spec
     */
    private function multipleChoice(Question $question, Collection $answers, array $spec): array
    {
        $name = $spec['name'] ?? 'q'.$question->position;
        $label = $spec['label'] ?? $question->text;
        $yesNo = [1 => 'Ya', 0 => 'Tidak'];

        $blank = $answers->map(fn ($given) => $given->whereNotNull('option_id')->isEmpty() && ! $given->contains('is_other', true));
        $flag = fn (callable $chosen) => $answers->map(fn ($given, $i) => $blank[$i] ? null : (int) $chosen($given))->all();

        // Satu variabel ringkas untuk soal multi-jawaban (mis. SITB di Bab IV): opsi bernomor
        // terkecil yang dicentang, "Lainnya" sesudah opsi terakhir.
        $summary = [];

        if ($single = $spec['single'] ?? null) {
            $order = $question->options->pluck('id')->values()->flip();
            $otherCode = $question->options->count() + 1;
            $summary[] = [
                'name' => $single['name'],
                'label' => $single['label'],
                'type' => 'number',
                'measure' => 'nominal',
                'values' => $single['values'] ?? $question->options->values()->mapWithKeys(fn ($option, $i) => [$i + 1 => $option->label])->all()
                    + ($question->has_other ? [$otherCode => 'Lainnya'] : []),
                'data' => $answers->map(function ($given, $i) use ($blank, $order, $otherCode) {
                    if ($blank[$i]) {
                        return null;
                    }

                    $positions = $given->pluck('option_id')->filter()->map(fn ($id) => $order[$id] + 1);

                    return $positions->isEmpty() ? $otherCode : $positions->min();
                })->all(),
            ];
        }

        // Cukup variabel ringkasnya saja kalau profil memintanya (SITB di Bab IV).
        if ($summary && ($single['only'] ?? false)) {
            return $summary;
        }

        $variables = [...$summary, ...$question->options->values()->map(fn ($option, $i) => [
            'name' => $spec['optionNames'][$i] ?? $name.'_'.($spec['options'][$i] ?? $i + 1),
            'label' => $label.': '.$option->label,
            'type' => 'number',
            'measure' => 'nominal',
            'values' => $yesNo,
            'data' => $flag(fn ($given) => $given->contains('option_id', $option->id)),
        ])->all()];

        if ($question->has_other) {
            $variables[] = ['name' => $name.'_lain', 'label' => $label.': Lainnya', 'type' => 'number', 'measure' => 'nominal', 'values' => $yesNo, 'data' => $flag(fn ($given) => $given->contains('is_other', true))];
            $variables[] = [
                'name' => $name.'_lain_isian',
                'label' => $label.' lainnya (isian)',
                'type' => 'string',
                'data' => $answers->map(fn ($given) => trim((string) $given->firstWhere('is_other', true)?->other_text))->all(),
            ];
        }

        return $variables;
    }

    /**
     * @param  array<string, mixed>  $variable
     * @return array<string, mixed>
     */
    private function toSavVariable(array $variable): array
    {
        if ($variable['type'] === 'string') {
            $width = max(8, ...array_map(fn ($value) => strlen((string) $value), $variable['data'] ?: ['']));

            return [
                'name' => $variable['name'],
                'label' => mb_substr($variable['label'], 0, 250),
                'format' => Variable::FORMAT_TYPE_A,
                'width' => min(255, $width),
                'columns' => min(40, $width),
                'alignment' => Variable::ALIGN_LEFT,
                'measure' => Variable::MEASURE_NOMINAL,
                'data' => array_map(fn ($value) => (string) $value, $variable['data']),
            ];
        }

        return [
            'name' => $variable['name'],
            'label' => mb_substr($variable['label'], 0, 250),
            'format' => Variable::FORMAT_TYPE_F,
            'width' => 8,
            'decimals' => $variable['decimals'] ?? 0,
            'columns' => 8,
            'alignment' => Variable::ALIGN_RIGHT,
            'measure' => match ($variable['measure'] ?? 'nominal') {
                'scale' => Variable::MEASURE_SCALE,
                'ordinal' => Variable::MEASURE_ORDINAL,
                default => Variable::MEASURE_NOMINAL,
            },
            'values' => $variable['values'] ?? [],
            // String kosong adalah cara pustaka ini menandai system-missing.
            'data' => array_map(fn ($value) => $value ?? '', $variable['data']),
        ];
    }
}
