<?php

namespace App\Analysis;

use App\Models\Hypothesis;
use App\Models\Question;
use App\Models\Response;
use App\Models\Scale;
use Illuminate\Support\Collection;

/**
 * Semua perhitungan analisis untuk satu survei: rekap per soal, skor skala dengan validitas
 * dan reliabilitas, tabel silang, korelasi, serta saran dan rekomendasi pasangan variabel.
 * Dipakai bersama oleh tab Hasil dan laporan Word, supaya angkanya selalu sama.
 */
class Analyzer
{
    private const MAX_SUGGESTIONS = 8;

    /** Batas variabel yang dijelajahi otomatis, supaya survei yang sangat panjang tidak memperlambat halaman. */
    private const MAX_SUGGESTION_VARIABLES = 40;

    /**
     * @return array<string, mixed>
     */
    public function questionSummary(SurveyData $data, Question $question): array
    {
        $answers = $data->responses->map(fn (Response $response) => $data->answers($response, $question));
        $blank = $data->responses->filter(fn (Response $response) => $data->isBlank($response, $question))->count();
        $base = ['question' => $question, 'blank' => $blank, 'answered' => $data->responses->count()];

        if (! $question->isChoice()) {
            $values = $data->responses->map(fn (Response $response) => $data->value($response, $question))->filter(fn ($value) => $value !== null)->values();
            $numbers = $values->map(fn ($value) => (float) $value)->all();

            return $base + [
                'stats' => $question->type === Question::TYPE_NUMBER ? $this->describe($numbers) : null,
                'texts' => $question->type === Question::TYPE_TEXT ? $values->countBy()->sortDesc() : collect(),
            ];
        }

        $chosen = $answers->flatMap(fn (Collection $given) => $given->pluck('option_id')->filter())->countBy();
        $others = $answers->flatMap(fn (Collection $given) => $given->where('is_other', true));

        return $base + [
            'options' => $question->options->map(fn ($option) => [
                'label' => $option->label,
                'score' => $option->score,
                'total' => (int) $chosen->get($option->id, 0),
            ]),
            'other' => $others->count(),
            'otherTexts' => $others->countBy(fn ($answer) => (string) $answer->other_text)->sortDesc(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function scaleSummary(SurveyData $data, Scale $scale): array
    {
        $questions = $data->scaleQuestions($scale);
        $itemRows = $data->responses->map(fn (Response $response) => $questions->map(fn (Question $q) => $data->itemScore($response, $q))->all());
        $complete = $itemRows->filter(fn (array $row) => $row !== [] && ! in_array(null, $row, true))->values();
        $totals = $complete->map(fn (array $row) => array_sum($row))->all();

        $categories = collect($scale->categories ?? [])->map(fn (array $category, int $i) => [
            'label' => $category['label'],
            'min' => $category['min'],
            'total' => count(array_filter($totals, fn ($total) => $scale->categoryIndex($total) === $i)),
        ]);

        return [
            'scale' => $scale,
            'variable' => SurveyData::scaleVariable($scale),
            'items' => $questions->count(),
            'range' => $data->scaleRange($scale),
            'stats' => $this->describe($totals),
            'missing' => $data->responses->count() - count($totals),
            'alpha' => Stats::cronbachAlpha($complete->all()),
            'categories' => $categories,
            'validity' => $this->itemValidity($questions, $complete->all()),
            'rTable' => Stats::rCritical($complete->count()),
        ];
    }

    /**
     * Uji validitas butir: korelasi Pearson tiap butir dengan skor total (r hitung) dibandingkan
     * r tabel, ditambah alpha skala kalau butir itu dibuang.
     *
     * @param  Collection<int, Question>  $questions
     * @param  array<int, array<int, float>>  $rows  skor butir responden yang lengkap
     * @return array<int, array{question: Question, r: ?float, alphaWithout: ?float, valid: bool}>
     */
    public function itemValidity(Collection $questions, array $rows): array
    {
        $totals = array_map('array_sum', $rows);
        $rTable = Stats::rCritical(count($rows));

        return $questions->values()->map(function (Question $question, int $i) use ($rows, $totals, $rTable) {
            $r = Stats::pearson(array_column($rows, $i), $totals)['r'] ?? null;
            $others = array_map(fn (array $row) => array_values(array_diff_key($row, [$i => true])), $rows);

            return [
                'question' => $question,
                'r' => $r,
                'alphaWithout' => Stats::cronbachAlpha($others),
                'valid' => $r !== null && $rTable !== null && $r > $rTable,
            ];
        })->all();
    }

    /**
     * @param  array<int, float>  $values
     * @return array{n: int, mean: ?float, sd: ?float, median: ?float, min: ?float, max: ?float}
     */
    public function describe(array $values): array
    {
        return [
            'n' => count($values),
            'mean' => Stats::mean($values),
            'sd' => Stats::sd($values),
            'median' => Stats::median($values),
            'min' => $values === [] ? null : min($values),
            'max' => $values === [] ? null : max($values),
        ];
    }

    /**
     * Variabel kategorik yang bisa disilangkan: soal satu jawaban, tiap opsi soal multi-jawaban
     * (Ya/Tidak), dan skala yang punya kategori.
     *
     * @return Collection<string, array{label: string, categories: array<int, string>, of: \Closure}>
     */
    public function crosstabVariables(SurveyData $data): Collection
    {
        $variables = collect();

        foreach ($data->scales as $scale) {
            if ($scale->categories) {
                $variables["s:{$scale->id}"] = [
                    'label' => "Kategori {$scale->name}",
                    'categories' => array_column($scale->categories, 'label'),
                    'of' => fn (Response $response) => $scale->categoryIndex($data->scaleTotal($response, $scale)),
                ];
            }
        }

        foreach ($data->questions as $question) {
            if (! $question->isChoice()) {
                continue;
            }

            // Soal multi-jawaban: tiap opsi menjadi satu variabel Ya/Tidak.
            if ($question->multiple) {
                foreach ($question->options as $option) {
                    $variables["m:{$question->id}:{$option->id}"] = [
                        'label' => "{$question->position}. {$question->text}: {$option->label}",
                        'item' => $question->scale_id !== null,
                        'categories' => ['Ya', 'Tidak'],
                        'of' => fn (Response $response) => $data->isBlank($response, $question)
                            ? null
                            : ($data->answers($response, $question)->contains('option_id', $option->id) ? 0 : 1),
                    ];
                }

                continue;
            }

            $optionIds = $question->options->pluck('id')->values();

            $variables["q:{$question->id}"] = [
                'label' => "{$question->position}. {$question->text}",
                'item' => $question->scale_id !== null,
                'categories' => [...$question->options->pluck('label'), ...($question->has_other ? ['Lainnya'] : [])],
                'of' => function (Response $response) use ($data, $question, $optionIds) {
                    $answer = $data->answers($response, $question)->first();

                    return match (true) {
                        $answer === null => null,
                        (bool) $answer->is_other => $optionIds->count(),
                        default => ($index = $optionIds->search($answer->option_id)) === false ? null : $index,
                    };
                },
            ];
        }

        return $variables;
    }

    /**
     * Variabel yang punya urutan, untuk korelasi Spearman: skor total dan kategori skala, soal isian angka,
     * dan soal satu jawaban (dinilai dengan skor opsinya, atau urutan opsinya kalau belum berskor).
     *
     * @return Collection<string, array{label: string, of: \Closure}>
     */
    public function rankVariables(SurveyData $data): Collection
    {
        $variables = collect();

        foreach ($data->scales as $scale) {
            $variables["s:{$scale->id}"] = [
                'label' => "Skor total {$scale->name}",
                'group' => "scale:{$scale->id}",
                'of' => fn (Response $response) => $data->scaleTotal($response, $scale),
            ];

            // Kategori skala sebagai variabel ordinal (1 = kategori terendah), seperti uji
            // Spearman antar kategori yang lazim di skripsi.
            if ($scale->categories) {
                $variables["c:{$scale->id}"] = [
                    'label' => "Kategori {$scale->name}",
                    'group' => "scale:{$scale->id}",
                    'of' => fn (Response $response) => ($index = $scale->categoryIndex($data->scaleTotal($response, $scale))) === null ? null : (float) $index + 1,
                ];
            }
        }

        foreach ($data->questions as $question) {
            if ($question->type === Question::TYPE_TEXT || $question->multiple) {
                continue;
            }

            $scored = $question->isChoice() && ! $question->options->contains(fn ($option) => $option->score === null);
            $orderOf = $question->options->pluck('id')->flip();

            $variables["q:{$question->id}"] = [
                // Tidak ikut saran otomatis: butir skala, dan soal ber-"Lainnya" tanpa skor, yang
                // hampir pasti kategori tanpa jenjang (mis. pekerjaan) sehingga urutan opsinya tidak bermakna.
                'item' => $question->scale_id !== null || ($question->has_other && ! $scored),
                'label' => "{$question->position}. {$question->text}".($question->isChoice() && ! $scored ? ' (urutan opsi)' : ''),
                'of' => function (Response $response) use ($data, $question, $scored, $orderOf) {
                    if (! $question->isChoice() || $scored) {
                        return $data->itemScore($response, $question);
                    }

                    $optionId = $data->answers($response, $question)->first()?->option_id;

                    return $optionId === null ? null : (float) $orderOf[$optionId] + 1;
                },
            ];
        }

        return $variables;
    }

    /**
     * Ringkasan di bagian atas tab: hubungan terkuat secara keseluruhan, variabel yang paling
     * berhubungan dengan tiap skala (bermakna atau tidak, supaya jelas kalau memang tidak ada),
     * dan pasangan kategorik terkuat yang memenuhi syarat chi-square.
     *
     * @param  array<string, mixed>  $correlations
     * @param  array<string, mixed>  $crosstabs
     * @return array<int, array<string, mixed>>
     */
    public function recommendations(SurveyData $data, array $correlations, array $crosstabs): array
    {
        $describe = fn (array $pair, string $title) => [
            'title' => $title,
            'kind' => 'correlation',
            'first' => $pair['first'],
            'second' => $pair['second'],
            'x' => $pair['x'],
            'y' => $pair['y'],
            'stat' => 'rs = '.number_format($pair['rho'], 3, ',', '.'),
            'p' => $pair['p'],
            'significant' => $pair['p'] < 0.05,
            'strength' => self::strength(abs($pair['rho'])),
            'direction' => $pair['rho'] > 0 ? 'positif' : 'negatif',
        ];

        $items = [];

        if ($top = $correlations['found'][0] ?? null) {
            $items[] = $describe($top, 'Hubungan terkuat di survei ini');
        }

        foreach ($data->scales as $scale) {
            $key = "s:{$scale->id}";
            $best = collect($correlations['all'])->first(fn (array $pair) => $pair['first'] === $key || $pair['second'] === $key);

            if ($best && ! ($top && $best['first'] === $top['first'] && $best['second'] === $top['second'])) {
                $items[] = $describe($best, "Paling berhubungan dengan {$scale->name}");
            }
        }

        $categorical = collect($crosstabs['found'])->where('valid', true)->sortByDesc('v')->first();

        if ($categorical) {
            $items[] = [
                'title' => 'Hubungan antar kategori terkuat',
                'kind' => 'crosstab',
                'first' => $categorical['first'],
                'second' => $categorical['second'],
                'x' => $categorical['x'],
                'y' => $categorical['y'],
                'stat' => "Cramér's V = ".number_format($categorical['v'], 3, ',', '.'),
                'p' => $categorical['p'],
                'significant' => true,
                'strength' => self::strength($categorical['v']),
                'direction' => null,
            ];
        }

        return $items;
    }

    /**
     * Uji satu hipotesis: Spearman atau chi-square antara dua variabel, lalu keputusan
     * H0 ditolak bila p ≤ alpha. Kalau kedua variabel kategorik, tabel silangnya ikut
     * disertakan untuk penyajian.
     *
     * @param  Collection<string, array<string, mixed>>  $rankVariables
     * @param  Collection<string, array<string, mixed>>  $categoricalVariables
     * @return array<string, mixed>
     */
    public function hypothesis(SurveyData $data, Hypothesis $hypothesis, Collection $rankVariables, Collection $categoricalVariables): array
    {
        $correlational = in_array($hypothesis->test, [Hypothesis::TEST_SPEARMAN, Hypothesis::TEST_PEARSON], true);

        // Kunci variabel berbeda antara uji korelasi dan tabel silang: kategori skala bernama
        // "c:" di korelasi dan "s:" di tabel silang, sedangkan "s:" di korelasi adalah skor total
        // (tidak punya tabel silang) dan "m:" (opsi centang) tidak punya urutan untuk korelasi.
        [$rankX, $rankY, $tableX, $tableY] = $correlational
            ? [$hypothesis->x, $hypothesis->y, self::tableKey($hypothesis->x), self::tableKey($hypothesis->y)]
            : [self::rankKey($hypothesis->x), self::rankKey($hypothesis->y), $hypothesis->x, $hypothesis->y];

        $variables = $correlational ? $rankVariables : $categoricalVariables;
        $crosstab = $tableX && $tableY ? $this->crosstab($data, $categoricalVariables, $tableX, $tableY) : null;
        $correlation = $rankX && $rankY ? $this->correlation($data, $rankVariables, $rankX, $rankY) : null;

        $result = [
            'hypothesis' => $hypothesis,
            'x' => $variables->get($hypothesis->x)['label'] ?? null,
            'y' => $variables->get($hypothesis->y)['label'] ?? null,
            'crosstab' => $crosstab,
            'test' => null,
            'primary' => null,
            'others' => [],
        ];

        if ($result['x'] === null || $result['y'] === null) {
            return $result + ['missing' => true];
        }

        // Ketiga uji dihitung pada pasangan variabel yang sama; keputusan hipotesis tetap
        // memakai uji yang dipilih, dua lainnya ditampilkan sebagai pembanding.
        $tests = [
            Hypothesis::TEST_SPEARMAN => $correlation['test'] ?? null,
            Hypothesis::TEST_PEARSON => $correlation['pearson'] ?? null,
            Hypothesis::TEST_CHI_SQUARE => $crosstab['test'] ?? null,
        ];

        $result['test'] = $tests[$hypothesis->test] ?? null;
        $result['primary'] = self::describeTest($hypothesis->test, $result['test']);
        $result['others'] = collect($tests)
            ->except($hypothesis->test)
            ->map(fn (?array $raw, string $type) => self::describeTest($type, $raw))
            ->filter()
            ->values()
            ->all();
        $result['excluded'] = $correlational ? ($correlation['excluded'] ?? 0) : ($crosstab['excluded'] ?? 0);
        $result['strength'] = $result['primary']['strength'] ?? null;
        $result['rejected'] = $result['primary']['rejected'] ?? false;

        return $result + ['missing' => false];
    }

    /**
     * Bentuk seragam untuk menampilkan hasil satu uji, apa pun jenisnya.
     *
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    public static function describeTest(string $type, ?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        [$name, $symbol, $value, $size] = match ($type) {
            Hypothesis::TEST_SPEARMAN => ['Korelasi Spearman rank', 'rs', $raw['rho'], abs($raw['rho'])],
            Hypothesis::TEST_PEARSON => ['Korelasi Pearson', 'r', $raw['r'], abs($raw['r'])],
            default => ['Chi-square', 'χ²', $raw['chi2'], $raw['v']],
        };

        $chiSquare = $type === Hypothesis::TEST_CHI_SQUARE;

        return [
            'type' => $type,
            'name' => $name,
            'symbol' => $symbol,
            'value' => $value,
            'p' => $raw['p'],
            'n' => $raw['n'],
            'df' => $chiSquare ? $raw['df'] : null,
            'direction' => $chiSquare ? null : ($value > 0 ? 'positif' : 'negatif'),
            'strength' => self::strength($size),
            'rejected' => $raw['p'] <= Hypothesis::ALPHA,
            // Syarat chi-square: paling banyak 20% sel berfrekuensi harapan < 5, dan tidak ada yang < 1.
            'valid' => ! $chiSquare || ($raw['lowExpected'] / $raw['cells'] <= 0.2 && $raw['minExpected'] >= 1),
            'lowExpected' => $chiSquare ? $raw['lowExpected'] : null,
            'cells' => $chiSquare ? $raw['cells'] : null,
        ];
    }

    private static function tableKey(string $key): ?string
    {
        return match (true) {
            str_starts_with($key, 'c:') => 's:'.substr($key, 2),
            str_starts_with($key, 's:') => null,
            default => $key,
        };
    }

    private static function rankKey(string $key): ?string
    {
        return match (true) {
            str_starts_with($key, 's:') => 'c:'.substr($key, 2),
            str_starts_with($key, 'm:') => null,
            default => $key,
        };
    }

    public static function strength(float $size): string
    {
        return match (true) {
            $size < 0.20 => 'sangat lemah',
            $size < 0.40 => 'lemah',
            $size < 0.60 => 'sedang',
            $size < 0.80 => 'kuat',
            default => 'sangat kuat',
        };
    }

    /**
     * Variabel yang layak dijelajahi otomatis: butir-butir di dalam skala dilewati, karena
     * yang dianalisis adalah skor total skalanya, dan butir satu skala memang saling berkorelasi.
     *
     * @param  Collection<string, array<string, mixed>>  $variables
     * @return array<string, array<int, mixed>> nilai tiap variabel untuk semua responden, berurutan
     */
    public function candidateValues(SurveyData $data, Collection $variables): array
    {
        // Kategori skala ("c:") juga dilewati: ia turunan dari skor totalnya, dan menguji keduanya
        // hanya menambah cara untuk "menemukan" hubungan yang sama sampai ada yang bermakna.
        return $variables
            ->reject(fn (array $variable, string $key) => ($variable['item'] ?? false) || str_starts_with($key, 'c:'))
            ->take(self::MAX_SUGGESTION_VARIABLES)
            ->map(fn (array $variable) => $data->responses->map($variable['of'])->all())
            ->all();
    }

    /**
     * Semua pasangan variabel diuji Spearman; yang bermakna (p < 0,05) dikembalikan, terkuat dulu.
     *
     * @param  Collection<string, array<string, mixed>>  $variables
     * @return array{pairs: int, found: array<int, array<string, mixed>>, all: array<int, array<string, mixed>>}
     */
    public function suggestCorrelations(SurveyData $data, Collection $variables): array
    {
        $values = $this->candidateValues($data, $variables);
        $keys = array_keys($values);
        $all = [];

        foreach ($keys as $i => $first) {
            foreach (array_slice($keys, $i + 1) as $second) {
                // Skor total dan kategori skala yang sama pasti saling berkaitan; tidak perlu disarankan.
                if (isset($variables[$first]['group']) && ($variables[$first]['group'] === ($variables[$second]['group'] ?? null))) {
                    continue;
                }

                $x = [];
                $y = [];

                foreach ($values[$first] as $case => $a) {
                    $b = $values[$second][$case];

                    if ($a !== null && $b !== null) {
                        $x[] = $a;
                        $y[] = $b;
                    }
                }

                if ($test = Stats::spearman($x, $y)) {
                    $all[] = ['first' => $first, 'second' => $second, 'x' => $variables[$first]['label'], 'y' => $variables[$second]['label']] + $test;
                }
            }
        }

        usort($all, fn ($a, $b) => abs($b['rho']) <=> abs($a['rho']));
        $found = array_values(array_filter($all, fn (array $pair) => $pair['p'] < 0.05));

        return ['pairs' => count($all), 'found' => array_slice($found, 0, self::MAX_SUGGESTIONS), 'all' => $all];
    }

    /**
     * Semua pasangan variabel kategorik diuji chi-square; yang bermakna dikembalikan, p terkecil dulu.
     *
     * @param  Collection<string, array<string, mixed>>  $variables
     * @return array{pairs: int, found: array<int, array<string, mixed>>}
     */
    public function suggestCrosstabs(SurveyData $data, Collection $variables): array
    {
        $values = $this->candidateValues($data, $variables);
        $keys = array_keys($values);
        $found = [];
        $pairs = 0;

        foreach ($keys as $i => $first) {
            foreach (array_slice($keys, $i + 1) as $second) {
                // Skor total dan kategori skala yang sama pasti saling berkaitan; tidak perlu disarankan.
                if (isset($variables[$first]['group']) && ($variables[$first]['group'] === ($variables[$second]['group'] ?? null))) {
                    continue;
                }

                $table = array_fill(0, count($variables[$first]['categories']), array_fill(0, count($variables[$second]['categories']), 0));

                foreach ($values[$first] as $case => $r) {
                    $c = $values[$second][$case];

                    if ($r !== null && $c !== null) {
                        $table[$r][$c]++;
                    }
                }

                $test = Stats::chiSquare($table);
                $pairs += $test ? 1 : 0;

                if ($test && $test['p'] < 0.05) {
                    $found[] = [
                        'first' => $first,
                        'second' => $second,
                        'x' => $variables[$first]['label'],
                        'y' => $variables[$second]['label'],
                        // Syarat chi-square: paling banyak 20% sel berfrekuensi harapan < 5, dan tidak ada yang < 1.
                        'valid' => $test['lowExpected'] / $test['cells'] <= 0.2 && $test['minExpected'] >= 1,
                    ] + $test;
                }
            }
        }

        usort($found, fn ($a, $b) => [$b['valid'], $a['p']] <=> [$a['valid'], $b['p']]);

        return ['pairs' => $pairs, 'found' => array_slice($found, 0, self::MAX_SUGGESTIONS)];
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $variables
     * @return array<string, mixed>|null
     */
    public function correlation(SurveyData $data, Collection $variables, string $x, string $y): ?array
    {
        $first = $variables->get($x);
        $second = $variables->get($y);

        if (! $first || ! $second || $x === $y) {
            return null;
        }

        $left = [];
        $right = [];

        foreach ($data->responses as $response) {
            $a = $first['of']($response);
            $b = $second['of']($response);

            if ($a !== null && $b !== null) {
                $left[] = $a;
                $right[] = $b;
            }
        }

        return [
            'x' => $first['label'],
            'y' => $second['label'],
            'excluded' => $data->responses->count() - count($left),
            'test' => Stats::spearman($left, $right),
            'pearson' => Stats::pearson($left, $right),
        ];
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $variables
     * @return array<string, mixed>|null
     */
    public function crosstab(SurveyData $data, Collection $variables, string $rowKey, string $columnKey): ?array
    {
        $row = $variables->get($rowKey);
        $column = $variables->get($columnKey);

        if (! $row || ! $column || $rowKey === $columnKey) {
            return null;
        }

        $table = array_fill(0, count($row['categories']), array_fill(0, count($column['categories']), 0));
        $excluded = 0;

        foreach ($data->responses as $response) {
            $r = $row['of']($response);
            $c = $column['of']($response);

            if ($r === null || $c === null) {
                $excluded++;

                continue;
            }

            $table[$r][$c]++;
        }

        return [
            'row' => $row,
            'column' => $column,
            'table' => $table,
            'rowTotals' => array_map('array_sum', $table),
            'columnTotals' => array_map(fn ($c) => array_sum(array_column($table, $c)), array_keys($column['categories'])),
            'excluded' => $excluded,
            'test' => Stats::chiSquare($table),
        ];
    }
}
