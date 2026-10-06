<?php

namespace Tests\Feature;

use App\Analysis\Stats;
use App\Livewire\DataEntry;
use App\Livewire\QuestionEditor;
use App\Livewire\RespondentManager;
use App\Livewire\Results;
use App\Livewire\ScaleManager;
use App\Models\Answer;
use App\Models\Survey;
use App\Models\User;
use App\Spss\SpssExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_statistics_match_known_values(): void
    {
        $this->assertEqualsWithDelta(2.138, Stats::sd([2, 4, 4, 4, 5, 5, 7, 9]), 0.001);
        $this->assertSame(4.5, Stats::median([2, 4, 4, 4, 5, 5, 7, 9]));

        // Nilai kritis yang umum dipakai: chi-square 3,841 pada df 1 adalah p = 0,05.
        $this->assertEqualsWithDelta(0.05, Stats::chiSquareP(3.841, 1), 0.0001);
        $this->assertEqualsWithDelta(0.01857, Stats::chiSquareP(10, 3), 0.0001);
        $this->assertEqualsWithDelta(exp(-0.25), Stats::chiSquareP(0.5, 2), 0.000001);
        $this->assertEqualsWithDelta(0.0, Stats::chiSquareP(200, 4), 0.000001);

        $test = Stats::chiSquare([[10, 20], [30, 40]]);
        $this->assertEqualsWithDelta(0.7937, $test['chi2'], 0.0001);
        $this->assertSame(1, $test['df']);
        $this->assertEqualsWithDelta(0.373, $test['p'], 0.001);
        $this->assertEqualsWithDelta(12.0, $test['minExpected'], 0.0001);
        $this->assertEqualsWithDelta(sqrt(0.7937 / 100), $test['v'], 0.0001);

        // Likelihood ratio dan linear-by-linear, pembanding dari scipy dan (n - 1) r².
        $this->assertEqualsWithDelta(0.8043, $test['likelihood'], 0.0001);
        $this->assertEqualsWithDelta(0.3698, $test['likelihoodP'], 0.0001);
        $this->assertEqualsWithDelta(0.7857, $test['linear'], 0.0001);
        $this->assertEqualsWithDelta(0.3754, $test['linearP'], 0.0001);

        // Kolom yang seluruhnya nol tidak ikut dihitung.
        $this->assertSame(1, Stats::chiSquare([[10, 0, 20], [30, 0, 40]])['df']);
        $this->assertNull(Stats::chiSquare([[10, 0], [30, 0]]));

        // Spearman dengan nilai kembar; pembanding dihitung dengan scipy.stats.spearmanr.
        $spearman = Stats::spearman([1, 2, 2, 4, 5, 6, 7, 7], [2, 1, 4, 3, 7, 5, 8, 6]);
        $this->assertEqualsWithDelta(0.831386, $spearman['rho'], 0.000001);
        $this->assertEqualsWithDelta(0.010520, $spearman['p'], 0.000001);
        $this->assertSame([1.0, 2.5, 2.5, 4.0], Stats::ranks([10, 20, 20, 30]));
        $this->assertSame(-1.0, Stats::spearman([1, 2, 3, 4], [8, 6, 4, 2])['rho']);
        $this->assertNull(Stats::spearman([1, 2, 3], [5, 5, 5]));
        $this->assertEqualsWithDelta(0.05, Stats::tTestP(2.228, 10), 0.0001);

        // r tabel yang lazim dipakai: n = 30 -> 0,361; n = 67 -> 0,240 (taraf 5%, dua sisi).
        $this->assertEqualsWithDelta(0.361, Stats::rCritical(30), 0.0005);
        $this->assertEqualsWithDelta(0.2404, Stats::rCritical(67), 0.0005);
        $pearson = Stats::pearson([1, 2, 3, 4, 5], [2, 1, 4, 3, 5]);
        $this->assertEqualsWithDelta(0.8, $pearson['r'], 0.000001);
        $this->assertEqualsWithDelta(0.10409, $pearson['p'], 0.00001);

        $this->assertEqualsWithDelta(1.0, Stats::cronbachAlpha([[1, 2, 3], [2, 3, 4], [3, 4, 5]]), 0.000001);
        $this->assertEqualsWithDelta(0.8889, Stats::cronbachAlpha([[1, 1], [2, 3], [3, 2], [4, 4]]), 0.0001);
        $this->assertNull(Stats::cronbachAlpha([[1, 2]]));
    }

    public function test_respondent_columns_are_flexible(): void
    {
        $survey = Survey::create(['name' => 'S']);
        $existing = $survey->respondents()->create(['code' => '357322', 'name' => 'SUBAIRI']);

        $manager = Livewire::test(RespondentManager::class, ['survey' => $survey])
            ->set('bulkText', "NO.\tNAMA PASIEN\tNO. RM\tKomplikasi\tUmur\n1\tSUBAIRI\t357322\tHT\t52\n2\tWAGINAH\t374108\t\t61,5")
            ->call('import')
            ->assertHasNoErrors();

        $fields = $survey->respondentFields()->get();
        $this->assertSame(['Komplikasi', 'Umur'], $fields->pluck('name')->all());
        [$complication, $age] = $fields->all();

        // Yang sudah ada dilengkapi, bukan digandakan; kolom nomor urut diabaikan.
        $this->assertSame(2, $survey->respondents()->count());
        $this->assertSame([$complication->id => 'HT', $age->id => '52'], $existing->fresh()->extra);
        $this->assertSame('374108', $survey->respondents()->where('name', 'WAGINAH')->value('code'));

        // Kolom yang muncul belakangan cukup ditempel lagi dengan judulnya.
        $manager->set('bulkText', "Nama\tAlamat\nWAGINAH\tLowokwaru")->call('import')->assertHasNoErrors();
        $address = $survey->respondentFields()->where('name', 'Alamat')->first();
        $waginah = $survey->respondents()->where('name', 'WAGINAH')->first();
        $this->assertSame('Lowokwaru', $waginah->extra[$address->id]);
        $this->assertSame(2, $survey->respondents()->count());

        $manager->call('edit', $existing->id)
            ->set('editName', 'SUBAIRI M.')
            ->set("editExtra.{$complication->id}", 'HT, DM')
            ->call('saveRespondent')
            ->assertHasNoErrors();
        $this->assertSame('SUBAIRI M.', $existing->fresh()->name);
        $this->assertSame('HT, DM', $existing->fresh()->extra[$complication->id]);

        $manager->set('search', 'Lowokwaru')->assertSee('WAGINAH')->assertDontSee('SUBAIRI M.');

        // Opsi soal multi-jawaban bisa masuk tabel silang sebagai variabel Ya/Tidak.
        $multi = $survey->questions()->create(['position' => 2, 'text' => 'Sumber info', 'multiple' => true]);
        $multi->options()->createMany([['position' => 1, 'label' => 'Buku'], ['position' => 2, 'label' => 'Internet']]);

        // Kolom tambahan ikut diunduh; yang isinya angka semua menjadi variabel numerik.
        $question = $survey->questions()->create(['position' => 1, 'text' => 'Setuju?']);
        $question->options()->createMany([['position' => 1, 'label' => 'Ya'], ['position' => 2, 'label' => 'Tidak']]);
        $entry = Livewire::test(DataEntry::class, ['survey' => $survey]);

        foreach ($survey->respondents()->get() as $i => $respondent) {
            $entry->call('save', $respondent->id, [
                ['q' => $question->id, 'type' => 'option', 'option' => $question->options()->orderBy('position')->get()[$i]->id],
                ['q' => $multi->id, 'type' => 'multi', 'options' => [$multi->options()->orderBy('position')->get()[$i]->id], 'other' => false],
            ])->assertHasNoErrors();
        }

        $book = $multi->options()->orderBy('position')->first();
        Livewire::test(Results::class, ['survey' => $survey])
            ->set('rowVar', "q:{$question->id}")
            ->set('colVar', "m:{$multi->id}:{$book->id}")
            ->assertViewHas('crosstab', fn ($crosstab) => $crosstab['column']['label'] === '2. Sumber info: Buku' && $crosstab['table'] === [[1, 0], [0, 1]]);

        $variables = collect((new SpssExporter)->variables($survey))->keyBy('name');
        $this->assertSame(['HT, DM', ''], $variables['komplikasi']['data']);
        $this->assertSame('number', $variables['umur']['type']);
        $this->assertSame([52.0, 61.5], $variables['umur']['data']);
        $this->get(route('surveys.export', $survey))->assertOk();

        $manager->call('deleteField', $complication->id);
        $this->assertArrayNotHasKey($complication->id, $existing->fresh()->extra);
    }

    public function test_number_and_text_questions(): void
    {
        $survey = Survey::create(['name' => 'S']);

        $editor = Livewire::test(QuestionEditor::class, ['survey' => $survey]);
        $editor->set('text', 'Berat badan')->set('type', 'number')->set('variable', 'bb')->call('save')->assertHasNoErrors();
        $editor->set('text', 'Keluhan utama')->set('type', 'text')->call('save')->assertHasNoErrors();
        $editor->set('text', 'Bad')->set('variable', '1salah')->call('save')->assertHasErrors('variable');

        [$weight, $complaint] = $survey->questions()->get()->all();
        $this->assertSame(['number', 'text'], [$weight->type, $complaint->type]);

        $entry = Livewire::test(DataEntry::class, ['survey' => $survey]);
        $people = collect(['Ani', 'Budi', 'Cici'])->map(fn ($name) => $survey->respondents()->create(['name' => $name]));

        $entry->call('save', $people[0]->id, [
            ['q' => $weight->id, 'type' => 'value', 'text' => '52,5'],
            ['q' => $complaint->id, 'type' => 'value', 'text' => 'Batuk'],
        ])->assertHasNoErrors();
        $entry->call('save', $people[1]->id, [
            ['q' => $weight->id, 'type' => 'value', 'text' => '60'],
            ['q' => $complaint->id, 'type' => 'blank'],
        ])->assertHasNoErrors();
        $entry->call('save', $people[2]->id, [
            ['q' => $weight->id, 'type' => 'value', 'text' => 'lima puluh'],
            ['q' => $complaint->id, 'type' => 'value', 'text' => 'Batuk'],
        ])->assertHasErrors('answers');

        $this->assertSame('52.5', Answer::where('question_id', $weight->id)->orderBy('id')->value('value'));
        $this->assertSame(
            [['q' => $weight->id, 'type' => 'value', 'text' => '52.5'], ['q' => $complaint->id, 'type' => 'value', 'text' => 'Batuk']],
            $entry->instance()->load($people[0]->id),
        );

        Livewire::test(Results::class, ['survey' => $survey])->assertViewHas('summary', function ($summary) {
            return $summary[0]['stats']['n'] === 2
                && abs($summary[0]['stats']['mean'] - 56.25) < 0.0001
                && $summary[1]['texts']->all() === ['Batuk' => 1]
                && $summary[1]['blank'] === 1;
        });

        $variables = collect((new SpssExporter)->variables($survey))->keyBy('name');
        $this->assertSame([52.5, 60.0], $variables['bb']['data']);
        $this->assertSame(2, $variables['bb']['decimals']);
        $this->assertSame(['Batuk', ''], $variables['q2']['data']);
        $this->get(route('surveys.export', $survey))->assertOk();
        $this->get(route('surveys.spss', [$survey, 'sav']))->assertOk();

        // Jenis tidak bisa diganti setelah ada jawaban.
        $editor->call('edit', $weight->id)->set('type', 'choice')->set('optionsText', "A\nB")->call('save')->assertHasErrors('type');
    }

    public function test_scales_scores_categories_and_crosstab(): void
    {
        $survey = Survey::create(['name' => 'Survei <uji> & lainnya']);
        $editor = Livewire::test(QuestionEditor::class, ['survey' => $survey]);

        $editor->set('text', 'Jenis kelamin')->set('optionsText', "Laki-laki\nPerempuan")->call('save');
        // Butir 1 dan 2 searah, butir 3 dibalik lewat skor per opsi.
        $editor->set('text', 'Butir 1')->set('optionsText', "Setuju\nRagu\nTidak")->call('save');
        $editor->set('text', 'Butir 2')->set('optionsText', "Setuju\nRagu\nTidak")->call('save');
        $editor->set('text', 'Butir 3')->set('optionsText', "Setuju | 0\nRagu | 1\nTidak | 2")->call('save')->assertHasNoErrors();

        [$gender, $one, $two, $three] = $survey->questions()->with('options')->get()->all();
        $this->assertSame([0.0, 1.0, 2.0], $three->options->pluck('score')->all());

        $scales = Livewire::test(ScaleManager::class, ['survey' => $survey]);
        $scales->set('name', 'Sikap')->set('questionsText', '2-4')->set('scoresText', '3 2')->call('save')->assertHasErrors('scoresText');
        $scales->set('questionsText', '2-9')->set('scoresText', '')->call('save')->assertHasErrors('questionsText');

        // Skor sekaligus hanya untuk butir 1-2; butir 3 sudah punya skor sendiri.
        $scales->set('name', 'Sikap')->set('variable', 'sikap')->set('questionsText', '2-3')->set('scoresText', '3, 2, 1')
            ->set('categoriesText', "Baik | 7\nKurang | 0")
            ->call('save')->assertHasNoErrors();
        $scale = $survey->scales()->first();
        $scales->call('edit', $scale->id)->assertSet('questionsText', '2-3')->set('questionsText', '2-4')->call('save')->assertHasNoErrors();

        $this->assertSame([3.0, 2.0, 1.0], $one->options()->pluck('score')->all());
        $this->assertSame([0.0, 1.0, 2.0], $three->options()->pluck('score')->all());
        $this->assertSame(['Kurang', 'Baik'], array_column($scale->fresh()->categories, 'label'));
        $this->assertSame(3, $survey->questions()->where('scale_id', $scale->id)->count());

        // [jenis kelamin, butir 1, butir 2, butir 3] sebagai nomor opsi
        $cases = [[1, 1, 1, 3], [1, 1, 2, 3], [1, 2, 2, 2], [2, 3, 3, 1], [2, 3, 2, 1], [2, 3, 3, 2]];
        $entry = Livewire::test(DataEntry::class, ['survey' => $survey]);
        $questions = [$gender, $one, $two, $three];

        foreach ($cases as $i => $picks) {
            $entry->call('save', $survey->respondents()->create(['name' => "R{$i}"])->id, array_map(fn ($question, $pick) => [
                'q' => $question->id, 'type' => 'option', 'option' => $question->options[$pick - 1]->id,
            ], $questions, $picks))->assertHasNoErrors();
        }

        // Skor total: 8, 7, 5, 2, 3, 3 -> Baik (>= 7): 2, Kurang: 4. Skor 0 tetap dihitung, bukan dianggap kosong.
        $variables = collect((new SpssExporter)->variables($survey))->keyBy('name');
        $this->assertSame([8.0, 7.0, 5.0, 2.0, 3.0, 3.0], $variables['sikap_total']['data']);
        $this->assertSame([2, 2, 1, 1, 1, 1], $variables['sikap_kategori']['data']);
        $this->assertSame([1 => 'Kurang', 2 => 'Baik'], $variables['sikap_kategori']['values']);
        $this->assertSame([2.0, 2.0, 1.0, 0.0, 0.0, 1.0], $variables['q4_skor']['data']);
        $this->assertStringContainsString('(2-8)', $variables['sikap_total']['label']);

        $results = Livewire::test(Results::class, ['survey' => $survey])
            ->assertViewHas('scales', function ($scales) {
                $scale = $scales[0];

                return $scale['stats']['n'] === 6
                    && abs($scale['stats']['mean'] - 28 / 6) < 0.0001
                    && $scale['alpha'] > 0.9
                    && $scale['categories']->pluck('total')->all() === [4, 2]
                    && count($scale['validity']) === 3
                    && abs($scale['rTable'] - 0.8114) < 0.0005
                    && collect($scale['validity'])->every(fn ($row) => $row['r'] > 0.5 && $row['alphaWithout'] !== null);
            })
            ->assertSee('Uji validitas butir')
            ->assertSee("Cronbach's alpha", false);

        $results->set('rowVar', "q:{$gender->id}")->set('colVar', "s:{$scale->id}")
            ->assertViewHas('crosstab', function ($crosstab) {
                return $crosstab['table'] === [[1, 2], [3, 0]]
                    && $crosstab['test']['df'] === 1
                    && abs($crosstab['test']['chi2'] - 3.0) < 0.0001
                    && $crosstab['test']['lowExpected'] === 4;
            })
            ->assertSee('Chi-square (Pearson)');

        // Jenis kelamin (urutan opsi) terhadap skor total: laki-laki 8, 7, 5; perempuan 2, 3, 3.
        $results->set('corX', "q:{$gender->id}")->set('corY', "s:{$scale->id}")
            ->assertViewHas('correlation', fn ($correlation) => $correlation['test']['n'] === 6
                && abs($correlation['test']['rho'] - (-0.891133)) < 0.00001
                && abs($correlation['test']['p'] - 0.017133) < 0.00001
                && str_contains($correlation['x'], '(urutan opsi)'))
            ->assertSee('Korelasi Spearman');

        // Saran otomatis: butir di dalam skala dilewati, jadi yang diuji hanya jenis kelamin x skor/kategori skala.
        // Saran otomatis memakai skor total skala saja, bukan kategorinya, jadi yang diuji hanya total x jenis kelamin.
        $results->assertViewHas('correlationSuggestions', fn ($suggestions) => $suggestions['pairs'] === 1
                && count($suggestions['found']) === 1
                && $suggestions['found'][0]['first'] === "s:{$scale->id}"
                && $suggestions['found'][0]['second'] === "q:{$gender->id}")
            ->assertViewHas('crosstabSuggestions', fn ($suggestions) => $suggestions['pairs'] === 1 && $suggestions['found'] === [])
            ->assertSee('Saran pasangan yang berhubungan');

        // Rekomendasi: yang terkuat secara keseluruhan sekaligus yang terkuat untuk skala "Sikap", jadi tampil sekali.
        $results->assertViewHas('recommendations', fn ($items) => count($items) === 1
                && $items[0]['title'] === 'Hubungan terkuat di survei ini'
                && $items[0]['significant'] === true
                && $items[0]['strength'] === 'sangat kuat'
                && $items[0]['direction'] === 'negatif')
            ->assertSee('Rekomendasi hubungan terkuat');

        $results->set('corX', '')->call('pick', 'correlation', "s:{$scale->id}", "q:{$gender->id}")
            ->assertSet('corX', "s:{$scale->id}")
            ->assertSet('corY', "q:{$gender->id}")
            ->assertViewHas('correlation', fn ($correlation) => abs($correlation['test']['rho'] - (-0.891133)) < 0.00001);

        // Kategori otomatis dari data: totalnya 8, 7, 5, 2, 3, 3 -> median 4, rata-rata 4,67, SD 2,42.
        $scales->call('edit', $scale->id)->call('fillCategories', 'median')->assertSet('categoriesText', "Rendah | 2\nTinggi | 4");
        $scales->call('fillCategories', 'sd')->assertSet('categoriesText', "Rendah | 2\nSedang | 2,24\nTinggi | 7,09")->call('cancelEdit');

        // Hipotesis: kategori skala bisa dipakai di Spearman, dan keputusannya mengikuti p <= 0,05.
        $results->set('hypothesisX', "q:{$gender->id}")->set('hypothesisY', "q:{$gender->id}")->call('addHypothesis')->assertHasErrors('hypothesisX');
        $results->set('hypothesisTest', 'spearman')->set('hypothesisX', "c:{$scale->id}")->set('hypothesisY', "s:{$scale->id}")->call('addHypothesis')->assertHasNoErrors();
        $results->set('hypothesisTest', 'chi_square')->set('hypothesisX', "q:{$gender->id}")->set('hypothesisY', "s:{$scale->id}")
            ->set('hypothesisStatement', 'Terdapat hubungan jenis kelamin dengan sikap')->call('addHypothesis')->assertHasNoErrors();

        // Tanpa bunyi hipotesis, kalimatnya disusun dari nama variabel.
        $this->assertSame('Terdapat hubungan sikap dengan sikap', $survey->hypotheses()->first()->statement);
        $results->assertViewHas('hypotheses', function ($hypotheses) {
            [$first, $second] = $hypotheses->all();

            // Kategori dengan skor total skala yang sama: sangat berkaitan, H0 ditolak.
            // Jenis kelamin x kategori sikap: chi-square 3,0 (p = 0,083), H0 diterima.
            return $first['test']['n'] === 6 && $first['rejected'] === true && $first['test']['rho'] > 0.8
                && $second['rejected'] === false && abs($second['test']['chi2'] - 3.0) < 0.0001
                && $second['crosstab']['table'] === [[1, 2], [3, 0]];
        })->assertSee('H0 diterima')->assertSee('H0 ditolak, H1 diterima');

        // Tiap hipotesis juga membawa hasil dua uji lainnya sebagai pembanding.
        $results->assertViewHas('hypotheses', function ($hypotheses) {
            [$first, $second] = $hypotheses->all();
            $others = fn (array $item) => collect($item['others'])->keyBy('type');

            // Spearman (kategori x skor total): pembandingnya Pearson; tabel silang tidak ada karena skor total bukan kategori.
            // Chi-square (jenis kelamin x kategori): pembandingnya Spearman dan Pearson atas kode yang sama.
            return $first['primary']['symbol'] === 'rs' && $others($first)->keys()->all() === ['pearson']
                && $first['crosstab'] === null
                && $second['primary']['symbol'] === 'χ²' && $second['primary']['df'] === 1 && $second['primary']['valid'] === false
                && $others($second)->keys()->sort()->values()->all() === ['pearson', 'spearman']
                && abs($others($second)['spearman']['value'] - (-0.7071)) < 0.001
                && abs($others($second)['pearson']['value'] - (-0.7071)) < 0.001;
        })->assertSee('Uji lain pada variabel yang sama');

        // Pearson juga bisa dipilih sebagai uji utama.
        $results->set('hypothesisTest', 'pearson')->set('hypothesisX', "s:{$scale->id}")->set('hypothesisY', "q:{$gender->id}")
            ->set('hypothesisStatement', 'Uji Pearson')->call('addHypothesis')->assertHasNoErrors()
            ->assertViewHas('hypotheses', fn ($hypotheses) => $hypotheses->last()['primary']['symbol'] === 'r'
                && abs($hypotheses->last()['primary']['value'] - (-0.9045)) < 0.001
                && $hypotheses->last()['rejected'] === true);
        $results->call('deleteHypothesis', $survey->hypotheses()->reorder()->latest('id')->first()->id);

        $hypothesis = $survey->hypotheses()->reorder()->latest('id')->first();
        $results->call('deleteHypothesis', $hypothesis->id);
        $this->assertSame(1, $survey->hypotheses()->count());
        $results->set('hypothesisTest', 'chi_square')->set('hypothesisX', "q:{$gender->id}")->set('hypothesisY', "s:{$scale->id}")
            ->set('hypothesisStatement', 'Terdapat hubungan jenis kelamin dengan sikap')->call('addHypothesis')->assertHasNoErrors();

        // Laporan Word memuat tabel-tabel yang sama.
        $docx = $this->get(route('surveys.report', $survey))->assertOk()->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($docx));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        // Label seperti "<20" harus ter-escape; berkas yang XML-nya rusak tidak bisa dibuka Word.
        $this->assertNotFalse(simplexml_load_string($xml));
        $text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)));

        foreach (['Correlations: Kategori Sikap dan Skor total Sikap', "Nonparametric Correlations (Spearman's rho)", 'Pearson Correlation', 'Sig. (2-tailed)', 'Crosstabulation', 'Expected Count', 'Chi-Square Tests', 'Likelihood Ratio', 'Linear-by-Linear Association', 'have expected count less than 5', 'H2: Terdapat hubungan jenis kelamin dengan sikap', 'p > 0,05 sehingga H0 diterima', 'Uji pembanding: Korelasi Spearman rank: rs = -0,707', 'Survei <uji> & lainnya', 'Tabel 1. Karakteristik responden (n = 6)', 'Gambaran skor skala', 'Distribusi kategori Sikap', 'Uji validitas dan reliabilitas Sikap', 'Korelasi Spearman dengan skor Sikap', 'Jenis kelamin menurut Kategori Sikap', 'Chi-square = 3,000; df = 1'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $this->get(route('surveys.scales', $survey))->assertOk()->assertSee('Sikap');
        $this->get(route('surveys.spss', [$survey, 'xlsx']))->assertOk();

        $scales->call('delete', $scale->id);
        $this->assertSame(0, $survey->questions()->whereNotNull('scale_id')->count());
    }
}
