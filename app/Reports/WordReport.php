<?php

namespace App\Reports;

use App\Analysis\Analyzer;
use App\Analysis\Stats;
use App\Analysis\SurveyData;
use App\Models\Hypothesis;
use App\Models\Question;
use App\Models\Scale;
use App\Models\Survey;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;

/**
 * Laporan Word berisi tabel-tabel hasil yang lazim masuk Bab 4: karakteristik responden,
 * gambaran skor skala, uji validitas dan reliabilitas, korelasi Spearman, dan tabel silang
 * dengan chi-square. Semua angka diambil dari Analyzer, sama dengan yang tampil di tab Hasil.
 */
class WordReport
{
    private const FULL_WIDTH = 9000;

    private int $tableNumber = 0;

    private Section $section;

    public function write(Survey $survey, string $path): void
    {
        $data = new SurveyData($survey);
        $analyzer = new Analyzer;

        // Tanpa ini teks seperti "<20" atau "p < 0,001" ditulis mentah dan merusak berkas Word.
        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(11);
        $word->getSettings()->setThemeFontLang(new Language('id-ID'));
        $this->section = $word->addSection(['marginTop' => 1440, 'marginBottom' => 1440, 'marginLeft' => 1700, 'marginRight' => 1440]);

        $this->section->addText('Hasil Analisis', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        $this->section->addText($survey->name, ['bold' => true, 'size' => 12], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        $this->section->addText(
            $data->responses->count().' responden · dibuat '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            ['size' => 10, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 240],
        );

        // Urutan mengikuti rencana analisis yang lazim di Bab IV: univariat (distribusi frekuensi
        // dan persentase), lalu bivariat (uji hipotesis). Yang di luar rencana itu dipisah di akhir.
        $scales = $data->scales->map(fn (Scale $scale) => $analyzer->scaleSummary($data, $scale));
        $hasHypotheses = $data->survey->hypotheses()->exists();

        $this->heading('A. Analisis univariat');
        $this->characteristics($data, $analyzer);
        $scales->each(fn (array $summary) => $this->scaleCategories($summary));

        if ($hasHypotheses) {
            $this->heading('B. Analisis bivariat');
            $this->hypotheses($data, $analyzer);
        }

        if ($scales->isNotEmpty()) {
            $this->heading(($hasHypotheses ? 'C' : 'B').'. Analisis tambahan');
            $this->section->addText(
                'Tabel berikut tidak termasuk rencana analisis utama; gunakan sebagai pelengkap atau bahan pembahasan.',
                ['size' => 10, 'italic' => true, 'color' => '555555'],
                ['spaceAfter' => 60],
            );
            $this->scaleDescriptives($scales);
            $scales->each(fn (array $summary) => $this->validity($summary));
            $this->correlations($data, $analyzer);
            $this->crosstabs($data, $analyzer);
        }

        $this->notes();

        IOFactory::createWriter($word, 'Word2007')->save($path);
    }

    private function characteristics(SurveyData $data, Analyzer $analyzer): void
    {
        $questions = $data->questions->filter(fn (Question $question) => $question->scale_id === null && $question->type !== Question::TYPE_TEXT);

        if ($questions->isEmpty()) {
            return;
        }

        $total = max(1, $data->responses->count());
        $table = $this->table('Karakteristik responden (n = '.$data->responses->count().')', ['Karakteristik' => 5400, 'n' => 1800, '%' => 1800]);

        foreach ($questions as $question) {
            $summary = $analyzer->questionSummary($data, $question);

            if ($question->type === Question::TYPE_NUMBER) {
                $stats = $summary['stats'];
                $this->row($table, [
                    [$question->text, ['bold' => true]],
                    (string) $stats['n'],
                    $stats['n'] ? 'rata-rata '.$this->fixed($stats['mean']).' ± '.$this->fixed($stats['sd']).' ('.$this->number($stats['min']).'–'.$this->number($stats['max']).')' : '–',
                ]);

                continue;
            }

            $this->row($table, [[$question->text.($question->multiple ? ' (boleh lebih dari satu)' : ''), ['bold' => true]], '', '']);

            foreach ($summary['options'] as $option) {
                $this->row($table, ['    '.$option['label'], (string) $option['total'], $this->fixed($option['total'] / $total * 100, 1)]);
            }

            if ($question->has_other) {
                $this->row($table, ['    Lainnya', (string) $summary['other'], $this->fixed($summary['other'] / $total * 100, 1)]);
            }

            if ($summary['blank'] > 0) {
                $this->row($table, ['    Tidak menjawab', (string) $summary['blank'], $this->fixed($summary['blank'] / $total * 100, 1)]);
            }
        }
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $scales
     */
    private function scaleDescriptives($scales): void
    {
        $table = $this->table('Gambaran skor skala', ['Skala' => 3000, 'n' => 800, 'Rata-rata' => 1200, 'SD' => 1000, 'Median' => 1000, 'Min' => 1000, 'Maks' => 1000]);

        foreach ($scales as $summary) {
            $stats = $summary['stats'];
            $this->row($table, [
                $summary['scale']->name,
                (string) $stats['n'],
                $this->fixed($stats['mean']),
                $this->fixed($stats['sd']),
                $this->number($stats['median']),
                $this->number($stats['min']),
                $this->number($stats['max']),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function scaleCategories(array $summary): void
    {
        if ($summary['categories']->isEmpty() || $summary['stats']['n'] === 0) {
            return;
        }

        $table = $this->table("Distribusi kategori {$summary['scale']->name}", ['Kategori' => 5400, 'n' => 1800, '%' => 1800]);

        foreach ($summary['categories'] as $category) {
            $this->row($table, [
                $category['label'].' (skor ≥ '.$this->number($category['min']).')',
                (string) $category['total'],
                $this->fixed($category['total'] / $summary['stats']['n'] * 100, 1),
            ]);
        }

        $this->row($table, [['Total', ['bold' => true]], (string) $summary['stats']['n'], '100,0']);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function validity(array $summary): void
    {
        if ($summary['rTable'] === null) {
            return;
        }

        $table = $this->table(
            "Uji validitas dan reliabilitas {$summary['scale']->name} (n = {$summary['stats']['n']})",
            ['Butir' => 4600, 'r hitung' => 1300, 'r tabel' => 1300, 'Keterangan' => 1800],
        );

        foreach ($summary['validity'] as $row) {
            $this->row($table, [
                $row['question']->text,
                $this->fixed($row['r'], 3),
                $this->fixed($summary['rTable'], 3),
                $row['valid'] ? 'Valid' : 'Tidak valid',
            ]);
        }

        $alpha = $summary['alpha'];
        $this->note(
            "Cronbach's alpha = ".$this->fixed($alpha, 3).($alpha === null ? '' : ($alpha >= 0.7 ? ' (reliabel, ≥ 0,70).' : ' (di bawah 0,70).'))
            .' Butir valid bila r hitung > r tabel pada taraf 5% (dua sisi).',
        );
    }

    private function correlations(SurveyData $data, Analyzer $analyzer): void
    {
        $all = $analyzer->suggestCorrelations($data, $analyzer->rankVariables($data))['all'];

        foreach ($data->scales as $scale) {
            $key = "s:{$scale->id}";
            $pairs = collect($all)->filter(fn (array $pair) => $pair['first'] === $key || $pair['second'] === $key);

            if ($pairs->isEmpty()) {
                continue;
            }

            $table = $this->table("Korelasi Spearman dengan skor {$scale->name}", ['Variabel' => 4600, 'rs' => 1100, 'p' => 1100, 'n' => 700, 'Keterangan' => 1500]);

            foreach ($pairs as $pair) {
                $this->row($table, [
                    $pair['first'] === $key ? $pair['y'] : $pair['x'],
                    $this->fixed($pair['rho'], 3),
                    $this->pValue($pair['p']),
                    (string) $pair['n'],
                    $pair['p'] < 0.05 ? 'Bermakna' : 'Tidak bermakna',
                ]);
            }

            $this->note('Soal bertanda "urutan opsi" dihitung menurut urutan pilihannya; hanya berarti bila pilihannya berjenjang.');
        }
    }

    private function crosstabs(SurveyData $data, Analyzer $analyzer): void
    {
        $variables = $analyzer->crosstabVariables($data);
        $characteristics = $variables->filter(fn (array $variable, string $key) => str_starts_with($key, 'q:') && ! ($variable['item'] ?? false));
        $outcomes = $variables->filter(fn (array $variable, string $key) => str_starts_with($key, 's:'));

        $shown = [];

        foreach ($outcomes as $outcomeKey => $outcome) {
            foreach ($characteristics->keys()->merge($outcomes->keys()->reject(fn ($key) => $key === $outcomeKey)) as $rowKey) {
                // Dua skala cukup disilangkan sekali, tidak bolak-balik.
                $pair = collect([$rowKey, $outcomeKey])->sort()->implode('|');

                if (isset($shown[$pair])) {
                    continue;
                }

                $shown[$pair] = true;
                $crosstab = $analyzer->crosstab($data, $variables, $rowKey, $outcomeKey);

                if (! $crosstab || array_sum($crosstab['rowTotals']) === 0) {
                    continue;
                }

                $width = (int) floor(5200 / (count($outcome['categories']) + 1));
                $columns = [$this->shortLabel($crosstab['row']['label']) => self::FULL_WIDTH - $width * (count($outcome['categories']) + 1)];

                foreach ($outcome['categories'] as $category) {
                    $columns[$category.' n (%)'] = $width;
                }

                $table = $this->table($this->shortLabel($crosstab['row']['label'])." menurut {$outcome['label']}", $columns + ['Total' => $width]);

                foreach ($crosstab['row']['categories'] as $r => $category) {
                    if ($crosstab['rowTotals'][$r] === 0) {
                        continue;
                    }

                    $this->row($table, [
                        $category,
                        ...array_map(fn (int $count) => $count.' ('.$this->fixed($count / $crosstab['rowTotals'][$r] * 100, 1).')', $crosstab['table'][$r]),
                        (string) $crosstab['rowTotals'][$r],
                    ]);
                }

                $this->row($table, [['Total', ['bold' => true]], ...array_map('strval', $crosstab['columnTotals']), (string) array_sum($crosstab['rowTotals'])]);

                if ($test = $crosstab['test']) {
                    $violated = $test['lowExpected'] / $test['cells'] > 0.2 || $test['minExpected'] < 1;
                    $this->note(
                        'Chi-square = '.$this->fixed($test['chi2'], 3).'; df = '.$test['df'].'; p = '.$this->pValue($test['p']).'. Persentase menurut baris.'
                        .($violated ? " Catatan: {$test['lowExpected']} dari {$test['cells']} sel berfrekuensi harapan < 5, sehingga syarat chi-square tidak terpenuhi; gabungkan kategori atau gunakan Fisher's Exact Test." : ''),
                    );
                } else {
                    $this->note('Chi-square tidak dapat dihitung karena salah satu variabel hanya punya satu kategori terisi.');
                }
            }
        }
    }

    /**
     * Analisis bivariat sesuai hipotesis yang ditetapkan di tab Hasil: tabel silang (kalau
     * kedua variabel kategorik), hasil uji, dan keputusan H0/H1.
     */
    private function hypotheses(SurveyData $data, Analyzer $analyzer): void
    {
        $rank = $analyzer->rankVariables($data);
        $categorical = $analyzer->crosstabVariables($data);

        foreach ($data->survey->hypotheses()->get() as $i => $hypothesis) {
            $result = $analyzer->hypothesis($data, $hypothesis, $rank, $categorical);

            if ($result['missing'] || ! $result['test']) {
                continue;
            }

            $test = $result['test'];
            $crosstab = $result['crosstab'];

            if ($crosstab) {
                $categories = $crosstab['column']['categories'];
                $width = (int) floor(5200 / (count($categories) + 1));
                $columns = [$this->shortLabel($crosstab['row']['label']) => self::FULL_WIDTH - $width * (count($categories) + 1)];

                foreach ($categories as $category) {
                    $columns[$category.' n (%)'] = $width;
                }

                $table = $this->table('Hubungan '.$this->shortLabel($crosstab['row']['label']).' dengan '.$this->shortLabel($crosstab['column']['label']), $columns + ['Total n (%)' => $width]);
                $total = max(1, array_sum($crosstab['rowTotals']));

                foreach ($crosstab['row']['categories'] as $r => $category) {
                    $this->row($table, [
                        $category,
                        ...array_map(fn (int $count) => $count.' ('.$this->fixed($count / $total * 100, 1).')', $crosstab['table'][$r]),
                        $crosstab['rowTotals'][$r].' ('.$this->fixed($crosstab['rowTotals'][$r] / $total * 100, 1).')',
                    ]);
                }

                $this->row($table, [
                    ['Total', ['bold' => true]],
                    ...array_map(fn (int $count) => $count.' ('.$this->fixed($count / $total * 100, 1).')', $crosstab['columnTotals']),
                    $total.' (100,0)',
                ]);
            } else {
                $table = $this->table($hypothesis->statement, ['Variabel' => 6000, 'n' => 3000]);
                $this->row($table, [$result['x'].' × '.$result['y'], (string) $test['n']]);
            }

            $primary = $result['primary'];
            $describe = fn (array $item) => $item['name'].': '.$item['symbol'].' = '.$this->fixed($item['value'], 3)
                .($item['df'] ? '; df = '.$item['df'] : '').'; p = '.$this->pValue($item['p']);

            $decision = $result['rejected']
                ? 'p ≤ 0,05 sehingga H0 ditolak dan H1 diterima: '.mb_strtolower(mb_substr($hypothesis->statement, 0, 1)).mb_substr($hypothesis->statement, 1)
                    .' (kekuatan '.$result['strength'].($primary['direction'] ? ', arah '.$primary['direction'] : '').').'
                : 'p > 0,05 sehingga H0 diterima: tidak terdapat hubungan yang signifikan antara '.$this->plain($result['x']).' dengan '.$this->plain($result['y']).'.';

            $this->note('H'.($i + 1).': '.$hypothesis->statement.'. Uji '.mb_strtolower(mb_substr($describe($primary), 0, 1)).mb_substr($describe($primary), 1)
                .'; n = '.$test['n'].'. '.$decision.' Persentase terhadap total responden.');

            // Hasil uji lain pada pasangan variabel yang sama, sebagai pembanding.
            if ($result['others']) {
                $this->note('Uji pembanding: '.collect($result['others'])->map(fn (array $item) => $describe($item)
                    .' ('.($item['rejected'] ? 'bermakna' : 'tidak bermakna')
                    .($item['valid'] ? '' : "; syarat chi-square tidak terpenuhi, {$item['lowExpected']} dari {$item['cells']} sel berfrekuensi harapan < 5").')')->implode('; ').'.');
            }

            $this->spssOutput($data, $hypothesis, $result, $rank);
        }
    }

    /**
     * Tabel keluaran bergaya SPSS untuk satu hipotesis: Correlations (Pearson), Nonparametric
     * Correlations (Spearman's rho), Crosstabulation, dan Chi-Square Tests. Label dan format
     * angkanya mengikuti SPSS supaya mudah dicocokkan dengan Output Viewer.
     *
     * @param  array<string, mixed>  $result
     * @param  Collection<string, array<string, mixed>>  $rank
     */
    private function spssOutput(SurveyData $data, Hypothesis $hypothesis, array $result, $rank): void
    {
        $correlational = $hypothesis->test !== Hypothesis::TEST_CHI_SQUARE;
        $x = $correlational ? $hypothesis->x : Analyzer::rankKey($hypothesis->x);
        $y = $correlational ? $hypothesis->y : Analyzer::rankKey($hypothesis->y);
        $pairs = [];

        // Untuk dua kategori skala, skor totalnya ikut dikorelasikan (seperti hl_total dengan mmas_total).
        if ($x && $y && str_starts_with($x, 'c:') && str_starts_with($y, 'c:')) {
            $pairs[] = ['s:'.substr($x, 2), 's:'.substr($y, 2)];
        }

        if ($x && $y) {
            $pairs[] = [$x, $y];
        }

        foreach ($pairs as $pair) {
            $variables = array_map(fn (string $key) => $rank->get($key), $pair);

            if (in_array(null, $variables, true)) {
                continue;
            }

            $labels = array_map(fn (array $variable) => $this->shortLabel($variable['label']), $variables);
            $series = array_map(fn (array $variable) => $data->responses->map($variable['of'])->all(), $variables);

            $this->correlationMatrix('Correlations', 'Pearson Correlation', $labels, $series, fn ($a, $b) => ($test = Stats::pearson($a, $b)) ? [$test['r'], $test['p']] : null);
            $this->correlationMatrix("Nonparametric Correlations (Spearman's rho)", 'Correlation Coefficient', $labels, $series, fn ($a, $b) => ($test = Stats::spearman($a, $b)) ? [$test['rho'], $test['p']] : null);
        }

        if ($result['crosstab'] && $result['crosstab']['test']) {
            $this->crosstabulation($result['crosstab']);
            $this->chiSquareTests($result['crosstab']['test']);
        }
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<int, array<int, float|null>>  $series
     */
    private function correlationMatrix(string $title, string $statistic, array $labels, array $series, callable $test): void
    {
        $width = (int) floor(4400 / count($labels));
        $columns = [' ' => self::FULL_WIDTH - 2000 - $width * count($labels), '  ' => 2000];

        foreach ($labels as $label) {
            $columns[$label] = $width;
        }

        $table = $this->table($title.': '.implode(' dan ', $labels), $columns);
        $flags = [];

        foreach ($labels as $i => $label) {
            $coefficients = [];
            $significance = [];
            $counts = [];

            foreach ($labels as $j => $other) {
                // Pasangan lengkap saja (pairwise), seperti /MISSING=PAIRWISE di SPSS.
                $a = [];
                $b = [];

                foreach ($series[$i] as $case => $value) {
                    if ($value !== null && $series[$j][$case] !== null) {
                        $a[] = $value;
                        $b[] = $series[$j][$case];
                    }
                }

                $counts[] = (string) count($a);

                if ($i === $j) {
                    $coefficients[] = $statistic === 'Pearson Correlation' ? '1' : '1.000';
                    $significance[] = '';

                    continue;
                }

                $outcome = $test($a, $b);
                $flag = $outcome === null ? '' : ($outcome[1] < 0.01 ? '**' : ($outcome[1] < 0.05 ? '*' : ''));
                $flags[$flag] = true;
                $coefficients[] = $outcome === null ? '.' : $this->spss($outcome[0]).$flag;
                $significance[] = $outcome === null ? '.' : $this->spssSig($outcome[1]);
            }

            $this->row($table, [[$label, ['bold' => true]], $statistic, ...$coefficients]);
            $this->row($table, ['', 'Sig. (2-tailed)', ...$significance]);
            $this->row($table, ['', 'N', ...$counts]);
        }

        if (isset($flags['**'])) {
            $this->note('**. Correlation is significant at the 0.01 level (2-tailed).');
        }

        if (isset($flags['*'])) {
            $this->note('*. Correlation is significant at the 0.05 level (2-tailed).');
        }
    }

    /**
     * @param  array<string, mixed>  $crosstab
     */
    private function crosstabulation(array $crosstab): void
    {
        $rowLabel = $this->shortLabel($crosstab['row']['label']);
        $columnLabel = $this->shortLabel($crosstab['column']['label']);
        $total = array_sum($crosstab['rowTotals']);

        // Kategori tanpa responden tidak ditampilkan, sama seperti SPSS.
        $rows = array_keys(array_filter($crosstab['rowTotals']));
        $columnKeys = array_keys(array_filter($crosstab['columnTotals']));
        $width = (int) floor(4200 / (count($columnKeys) + 1));
        $columns = [$rowLabel => self::FULL_WIDTH - 2100 - $width * (count($columnKeys) + 1), ' ' => 2100];

        foreach ($columnKeys as $c) {
            $columns[$crosstab['column']['categories'][$c]] = $width;
        }

        $table = $this->table("{$rowLabel} * {$columnLabel} Crosstabulation", $columns + ['Total' => $width]);
        $percent = fn (float $part, float $whole) => $whole > 0 ? number_format($part / $whole * 100, 1, '.', '').'%' : '0.0%';

        $block = function (string $label, array $counts, int $rowTotal) use ($table, $crosstab, $columnKeys, $total, $percent, $rowLabel, $columnLabel) {
            $this->row($table, [[$label, ['bold' => true]], 'Count', ...array_map('strval', $counts), (string) $rowTotal]);
            $this->row($table, ['', 'Expected Count', ...array_map(fn ($c) => number_format($rowTotal * $crosstab['columnTotals'][$c] / $total, 1, '.', ''), $columnKeys), number_format($rowTotal, 1, '.', '')]);
            $this->row($table, ['', "% within {$rowLabel}", ...array_map(fn ($count) => $percent($count, $rowTotal), $counts), '100.0%']);
            $this->row($table, ['', "% within {$columnLabel}", ...array_map(fn ($count, $c) => $percent($count, $crosstab['columnTotals'][$c]), $counts, $columnKeys), $percent($rowTotal, $total)]);
        };

        foreach ($rows as $r) {
            $block($crosstab['row']['categories'][$r], array_map(fn ($c) => $crosstab['table'][$r][$c], $columnKeys), $crosstab['rowTotals'][$r]);
        }

        $block('Total', array_map(fn ($c) => $crosstab['columnTotals'][$c], $columnKeys), $total);
    }

    /**
     * @param  array<string, mixed>  $test
     */
    private function chiSquareTests(array $test): void
    {
        $table = $this->table('Chi-Square Tests', [' ' => 3600, 'Value' => 1500, 'df' => 900, 'Asymptotic Significance (2-sided)' => 3000]);

        $this->row($table, ['Pearson Chi-Square', number_format($test['chi2'], 3, '.', '').'a', (string) $test['df'], $this->spssSig($test['p'])]);
        $this->row($table, ['Likelihood Ratio', number_format($test['likelihood'], 3, '.', ''), (string) $test['df'], $this->spssSig($test['likelihoodP'])]);

        if ($test['linear'] !== null) {
            $this->row($table, ['Linear-by-Linear Association', number_format($test['linear'], 3, '.', ''), '1', $this->spssSig($test['linearP'])]);
        }

        $this->row($table, ['N of Valid Cases', (string) $test['n'], '', '']);
        $this->note('a. '.$test['lowExpected'].' cells ('.number_format($test['lowExpected'] / $test['cells'] * 100, 1, '.', '').'%) have expected count less than 5. The minimum expected count is '.number_format($test['minExpected'], 2, '.', '').'.');
    }

    /**
     * Angka gaya SPSS: tiga desimal, titik desimal, tanpa nol di depan (.532, -.335).
     */
    private function spss(float $value): string
    {
        return preg_replace('/^(-?)0\./', '$1.', number_format($value, 3, '.', ''));
    }

    private function spssSig(float $p): string
    {
        return $p < 0.001 ? '<.001' : $this->spss($p);
    }

    private function plain(string $label): string
    {
        return mb_strtolower(preg_replace('/^(\d+\.\s*|Kategori\s+|Skor total\s+)/u', '', $label));
    }

    private function notes(): void
    {
        $this->section->addText('Catatan metode', ['bold' => true], ['spaceBefore' => 240, 'spaceAfter' => 60]);

        foreach ([
            'Simpangan baku (SD) dihitung dengan pembagi n − 1.',
            'Uji chi-square adalah Pearson tanpa koreksi kontinuitas.',
            'Korelasi Spearman memakai peringkat rata-rata untuk nilai kembar; nilai p dua sisi.',
            'Semua angka dihitung dari data terkini saat laporan dibuat. Periksa kembali dengan SPSS sebelum dipakai di naskah akhir.',
        ] as $line) {
            $this->section->addListItem($line, 0, ['size' => 10]);
        }
    }

    /**
     * Tabel bernomor dengan judul di atasnya dan baris kepala yang ditebalkan.
     *
     * @param  array<string, int>  $columns  judul kolom => lebar (twip)
     */
    private function table(string $caption, array $columns)
    {
        $this->section->addText('Tabel '.++$this->tableNumber.'. '.$caption, ['bold' => true], ['spaceBefore' => 240, 'spaceAfter' => 80, 'keepNext' => true]);

        $table = $this->section->addTable(['borderSize' => 4, 'borderColor' => '000000', 'cellMargin' => 70, 'width' => self::FULL_WIDTH, 'unit' => 'dxa']);
        $table->addRow(null, ['tblHeader' => true]);

        $first = true;

        foreach ($columns as $title => $width) {
            $table->addCell($width, ['bgColor' => 'EDEDED', 'valign' => 'center'])
                ->addText((string) $title, ['bold' => true, 'size' => 10], ['alignment' => $first ? Jc::START : Jc::CENTER, 'spaceAfter' => 0]);
            $first = false;
        }

        return $table;
    }

    /**
     * @param  array<int, string|array{0: string, 1: array<string, mixed>}>  $cells
     */
    private function row($table, array $cells): void
    {
        $table->addRow();

        foreach ($cells as $i => $cell) {
            [$text, $font] = is_array($cell) ? $cell : [$cell, []];
            $table->addCell()->addText($text, $font + ['size' => 10], ['alignment' => $i === 0 ? Jc::START : Jc::CENTER, 'spaceAfter' => 0]);
        }
    }

    private function heading(string $text): void
    {
        $this->section->addText($text, ['bold' => true, 'size' => 12], ['spaceBefore' => 360, 'spaceAfter' => 60, 'keepNext' => true]);
    }

    private function note(string $text): void
    {
        $this->section->addText($text, ['size' => 9, 'italic' => true], ['spaceBefore' => 60, 'spaceAfter' => 0]);
    }

    private function shortLabel(string $label): string
    {
        return preg_replace('/^\d+\.\s*/', '', $label);
    }

    private function fixed(?float $value, int $decimals = 2): string
    {
        return $value === null ? '–' : number_format($value, $decimals, ',', '.');
    }

    private function number(?float $value): string
    {
        return $value === null ? '–' : rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    private function pValue(float $p): string
    {
        return $p < 0.001 ? '< 0,001' : $this->fixed($p, 3);
    }
}
