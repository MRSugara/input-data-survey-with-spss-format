<?php

namespace Tests\Feature;

use App\Livewire\DataEntry;
use App\Livewire\QuestionEditor;
use App\Livewire\RespondentManager;
use App\Livewire\Results;
use App\Livewire\SurveyIndex;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Survey;
use App\Models\User;
use App\Spss\SpssExporter;
use App\Support\DatabaseBackup;
use Database\Seeders\TbSurveySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use SPSS\Sav\Reader;
use SPSS\Sav\Record\Info\LongVariableNames;
use SPSS\Sav\Record\Info\MachineFloatingPoint;
use Tests\TestCase;

class SurveyFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function survey(): Survey
    {
        $survey = Survey::create(['name' => 'Survei Uji']);

        $gender = $survey->questions()->create(['position' => 1, 'text' => 'Jenis kelamin', 'has_other' => false]);
        $gender->options()->createMany([
            ['position' => 1, 'label' => 'Laki-laki'],
            ['position' => 2, 'label' => 'Perempuan'],
        ]);

        $job = $survey->questions()->create(['position' => 2, 'text' => 'Pekerjaan', 'has_other' => true]);
        $job->options()->createMany([
            ['position' => 1, 'label' => 'PNS'],
            ['position' => 2, 'label' => 'Swasta'],
            ['position' => 3, 'label' => 'Petani'],
        ]);

        return $survey;
    }

    public function test_pages_render(): void
    {
        $survey = $this->survey();
        $survey->respondents()->create(['name' => 'Budi Santoso']);

        $this->get(route('surveys.index'))->assertOk()->assertSee('Survei Uji');

        foreach (['questions', 'respondents', 'entry', 'results'] as $page) {
            $this->get(route('surveys.'.$page, $survey))->assertOk();
        }
    }

    public function test_survey_can_be_created(): void
    {
        Livewire::test(SurveyIndex::class)
            ->set('name', 'Survei Kepuasan')
            ->call('create')
            ->assertRedirect(route('surveys.questions', Survey::first()));
    }

    public function test_database_backup_is_consistent_and_rotates(): void
    {
        $source = sys_get_temp_dir().'/uji-cadangan-'.uniqid().'.sqlite';
        $directory = sys_get_temp_dir().'/uji-cadangan-'.uniqid();
        touch($source);

        config(['database.connections.cadangan' => ['driver' => 'sqlite', 'database' => $source, 'foreign_key_constraints' => true]]);
        config(['backup.path' => $directory, 'backup.keep' => 2, 'backup.interval' => 60]);
        DB::setDefaultConnection('cadangan');

        try {
            DB::statement('create table catatan (isi text)');
            DB::table('catatan')->insert(['isi' => 'satu']);

            $first = DatabaseBackup::run();
            $this->assertFileExists($first);
            $this->assertSame('satu', (new \PDO('sqlite:'.$first))->query('select isi from catatan')->fetchColumn());

            // Belum sejam dan data tidak berubah: dilewati, kecuali dipaksa.
            $this->assertNull(DatabaseBackup::run());

            $this->travel(2)->seconds();
            $this->assertNotNull(DatabaseBackup::run(force: true));
            $this->travel(2)->seconds();
            $this->assertNotNull(DatabaseBackup::run(force: true));

            // Hanya dua cadangan terbaru yang disimpan.
            $this->assertCount(2, glob($directory.'/database-*.sqlite'));
            $this->assertFileDoesNotExist($first);
        } finally {
            DB::setDefaultConnection('sqlite');
            DB::purge('cadangan');
            array_map('unlink', [...glob($directory.'/*'), $source]);
            @rmdir($directory);
        }
    }

    public function test_survey_can_be_renamed(): void
    {
        $survey = Survey::create(['name' => 'Lama']);

        Livewire::test(SurveyIndex::class)->call('rename', $survey->id, '  Kuesioner Baru ')->assertHasNoErrors()->assertSee('Kuesioner Baru');
        $this->assertSame('Kuesioner Baru', $survey->fresh()->name);

        Livewire::test(SurveyIndex::class)->call('rename', $survey->id, ' ')->assertHasErrors("rename.{$survey->id}");
        $this->assertSame('Kuesioner Baru', $survey->fresh()->name);
    }

    public function test_question_with_varying_options_and_other(): void
    {
        $survey = Survey::create(['name' => 'S']);

        Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->set('text', 'Sumber informasi')
            ->set('optionsText', "a. Teman\nb. Media sosial\nLainnya")
            ->call('save')
            ->assertHasNoErrors();

        $question = $survey->questions()->with('options')->first();

        $this->assertTrue($question->has_other);
        $this->assertSame(['Teman', 'Media sosial'], $question->options->pluck('label')->all());
    }

    public function test_bulk_import_of_questions(): void
    {
        $survey = Survey::create(['name' => 'S']);

        Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->set('bulkText', "1. Pekerjaan\nPNS\nSwasta\nLainnya\n\n2. Jenis kelamin\nLaki-laki\nPerempuan")
            ->call('importBulk')
            ->assertHasNoErrors();

        $questions = $survey->questions()->withCount('options')->get();

        $this->assertSame(['Pekerjaan', 'Jenis kelamin'], $questions->pluck('text')->all());
        $this->assertSame([2, 2], $questions->pluck('options_count')->all());
        $this->assertSame([true, false], $questions->pluck('has_other')->all());
    }

    public function test_used_option_cannot_be_removed(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();

        Livewire::test(DataEntry::class, ['survey' => $survey])->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'option', 'option' => $gender->options[1]->id],
            ['q' => $job->id, 'type' => 'blank'],
        ]);

        Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->call('edit', $gender->id)
            ->set('optionsText', 'Laki-laki')
            ->call('save')
            ->assertHasErrors('optionsText');

        $this->assertSame(2, $gender->options()->count());
    }

    public function test_editing_options_keeps_existing_answers_on_the_same_choice(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();
        $swasta = $job->options[1];

        Livewire::test(DataEntry::class, ['survey' => $survey])->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'blank'],
            ['q' => $job->id, 'type' => 'option', 'option' => $swasta->id],
        ]);

        $edit = fn (string $options) => Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->call('edit', $job->id)
            ->set('optionsText', $options)
            ->call('save')
            ->assertHasNoErrors();

        $chosen = fn () => Answer::where('question_id', $job->id)->first()->option->label;

        // Tambah di akhir, sisip di tengah, dan urutkan ulang: jawaban lama tetap "Swasta".
        $edit("PNS\nSwasta\nPetani\nNelayan");
        $this->assertSame('Swasta', $chosen());

        $edit("PNS\nTNI/Polri\nSwasta\nPetani\nNelayan");
        $this->assertSame('Swasta', $chosen());
        $this->assertSame(3, $swasta->fresh()->position);

        $edit("Nelayan\nPetani\nSwasta\nTNI/Polri\nPNS");
        $this->assertSame('Swasta', $chosen());

        // Perbaikan tulisan tetap memakai baris yang sama.
        $edit("Nelayan\nPetani\nKaryawan swasta\nTNI/Polri\nPNS");
        $this->assertSame('Karyawan swasta', $chosen());
        $this->assertSame($swasta->id, Answer::where('question_id', $job->id)->value('option_id'));
        $this->assertSame(5, $job->options()->count());
    }

    public function test_respondents_import_with_and_without_code(): void
    {
        $survey = Survey::create(['name' => 'S']);

        Livewire::test(RespondentManager::class, ['survey' => $survey])
            ->set('bulkText', "Budi Santoso\n001\tSiti Aminah\n\nBudi Santoso")
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(2, $survey->respondents()->count());
        $this->assertSame('001', $survey->respondents()->where('name', 'Siti Aminah')->value('code'));
    }

    public function test_answers_are_saved_loaded_and_overwritten(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();

        $component = Livewire::test(DataEntry::class, ['survey' => $survey]);

        $component->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'option', 'option' => $gender->options[0]->id],
            ['q' => $job->id, 'type' => 'other', 'text' => ' Wiraswasta '],
        ])->assertHasNoErrors();

        $this->assertDatabaseHas('answers', ['question_id' => $job->id, 'is_other' => true, 'other_text' => 'Wiraswasta']);

        $component->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'blank'],
            ['q' => $job->id, 'type' => 'option', 'option' => $job->options[2]->id],
        ])->assertHasNoErrors();

        $this->assertSame(1, $survey->responses()->count());
        $this->assertSame(2, Answer::count());
        $this->assertDatabaseHas('answers', ['question_id' => $gender->id, 'option_id' => null, 'is_other' => false]);
        $this->assertDatabaseHas('answers', ['question_id' => $job->id, 'option_id' => $job->options[2]->id, 'other_text' => null]);
    }

    public function test_invalid_answers_are_rejected(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();

        $component = Livewire::test(DataEntry::class, ['survey' => $survey]);

        // Opsi milik soal lain.
        $component->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'option', 'option' => $job->options[0]->id],
            ['q' => $job->id, 'type' => 'blank'],
        ])->assertHasErrors('answers');

        // "Lainnya" pada soal yang tidak punya Lainnya.
        $component->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'other', 'text' => 'x'],
            ['q' => $job->id, 'type' => 'blank'],
        ])->assertHasErrors('answers');

        // Ada soal yang tidak dijawab.
        $component->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'blank'],
        ])->assertHasErrors('answers');

        $this->assertSame(0, $survey->responses()->count());
    }

    public function test_multiple_answer_question(): void
    {
        $survey = Survey::create(['name' => 'S']);
        $respondent = $survey->respondents()->create(['name' => 'Budi']);

        Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->set('section', 'I. Identitas')
            ->set('text', 'Sumber informasi')
            ->set('optionsText', "Buku\nInternet\nPetugas\nLainnya")
            ->set('multiple', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('section', 'I. Identitas');

        $question = $survey->questions()->with('options')->first();
        $this->assertTrue($question->multiple);
        $this->assertSame('I. Identitas', $question->section);

        $component = Livewire::test(DataEntry::class, ['survey' => $survey]);

        // Jawaban tunggal ditolak di soal multi-jawaban, begitu juga multi tanpa pilihan.
        $component->call('save', $respondent->id, [
            ['q' => $question->id, 'type' => 'option', 'option' => $question->options[0]->id],
        ])->assertHasErrors('answers');
        $component->call('save', $respondent->id, [
            ['q' => $question->id, 'type' => 'multi', 'options' => [], 'other' => false],
        ])->assertHasErrors('answers');

        $payload = [[
            'q' => $question->id,
            'type' => 'multi',
            'options' => [$question->options[0]->id, $question->options[2]->id],
            'other' => true,
            'text' => 'Tetangga',
        ]];

        $component->call('save', $respondent->id, $payload)->assertHasNoErrors();
        $component->call('save', $respondent->id, $payload)->assertHasNoErrors();

        $this->assertSame(3, Answer::count());

        $loaded = $component->instance()->load($respondent->id);

        $this->assertSame('multi', $loaded[0]['type']);
        $this->assertEqualsCanonicalizing([$question->options[0]->id, $question->options[2]->id], $loaded[0]['options']);
        $this->assertTrue($loaded[0]['other']);
        $this->assertSame('Tetangga', $loaded[0]['text']);

        // Persentase dihitung per responden, bukan per centang.
        Livewire::test(Results::class, ['survey' => $survey])
            ->assertViewHas('summary', fn ($summary) => $summary[0]['answered'] === 1 && $summary[0]['other'] === 1);

        $this->get(route('surveys.export', $survey))->assertOk();

        Livewire::test(QuestionEditor::class, ['survey' => $survey])
            ->call('edit', $question->id)
            ->set('multiple', false)
            ->call('save')
            ->assertHasErrors('multiple');
    }

    public function test_results_and_export(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi', 'code' => '007']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();

        Livewire::test(DataEntry::class, ['survey' => $survey])->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'option', 'option' => $gender->options[0]->id],
            ['q' => $job->id, 'type' => 'other', 'text' => 'Wiraswasta'],
        ]);

        Livewire::test(Results::class, ['survey' => $survey])
            ->assertSee('Wiraswasta')
            ->assertViewHas('summary', fn ($summary) => $summary[0]['options'][0]['total'] === 1 && $summary[1]['other'] === 1);

        $response = $this->get(route('surveys.export', $survey))->assertOk();

        $this->assertStringEndsWith('.xlsx', $response->getFile()->getPathname());
        $this->assertGreaterThan(0, $response->getFile()->getSize());
    }

    public function test_spss_export_codes_answers_generically(): void
    {
        $survey = $this->survey();
        [$gender, $job] = $survey->questions()->with('options')->get()->all();
        $multi = $survey->questions()->create(['position' => 3, 'text' => 'Sumber', 'has_other' => true, 'multiple' => true]);
        $multi->options()->createMany([['position' => 1, 'label' => 'Buku'], ['position' => 2, 'label' => 'Internet']]);
        $multi->load('options');

        $entry = Livewire::test(DataEntry::class, ['survey' => $survey]);
        $save = fn (string $name, array $answers) => $entry->call('save', $survey->respondents()->create(['name' => $name])->id, $answers);

        $save('Ani', [
            ['q' => $gender->id, 'type' => 'option', 'option' => $gender->options[1]->id],
            ['q' => $job->id, 'type' => 'other', 'text' => 'Sopir'],
            ['q' => $multi->id, 'type' => 'multi', 'options' => [$multi->options[1]->id], 'other' => true, 'text' => 'Radio'],
        ]);
        $save('Budi', [
            ['q' => $gender->id, 'type' => 'blank'],
            ['q' => $job->id, 'type' => 'option', 'option' => $job->options[0]->id],
            ['q' => $multi->id, 'type' => 'blank'],
        ]);

        $response = $this->get(route('surveys.spss', [$survey, 'sav']))->assertOk();
        $this->assertStringEndsWith('.sav', $response->getFile()->getPathname());

        $sav = Reader::fromFile($response->getFile()->getPathname())->read();
        $longNames = $sav->info[LongVariableNames::SUBTYPE]->data;
        $names = array_map(fn ($variable) => $longNames[$variable->name] ?? $variable->name, $sav->variables);
        $rows = array_map(fn ($row) => array_combine($names, $row), $sav->data);
        $missing = $sav->info[MachineFloatingPoint::SUBTYPE]->sysmis;

        $this->assertSame(['no', 'no_rm', 'nama', 'q1', 'q2', 'q2_lain', 'q2_rinci', 'q3_1', 'q3_2', 'q3_lain', 'q3_lain_isian'], $names);
        $this->assertNotEquals(0.0, $missing);

        [$ani, $budi] = $rows;
        $this->assertEquals([2, 4, 'Sopir', 4, 0, 1, 1, 'Radio'], [$ani['q1'], $ani['q2'], trim($ani['q2_lain']), $ani['q2_rinci'], $ani['q3_1'], $ani['q3_2'], $ani['q3_lain'], trim($ani['q3_lain_isian'])]);
        $this->assertEquals([$missing, 1, 1, $missing, $missing], [$budi['q1'], $budi['q2'], $budi['q2_rinci'], $budi['q3_1'], $budi['q3_lain']]);
    }

    public function test_spss_export_scores_the_tb_questionnaire(): void
    {
        $this->seed(TbSurveySeeder::class);
        $survey = Survey::first();
        $questions = $survey->questions()->with('options')->get()->keyBy('position');
        $respondent = $survey->respondents()->create(['name' => 'Sari', 'code' => '001']);

        // Pilihan ke-n (mulai 1) untuk tiap soal; soal 8 dan 9 multi-jawaban.
        $picks = [1 => 2, 2 => 2, 3 => 4, 4 => 1, 5 => 2, 6 => 2, 7 => 1]
            + array_fill(10, 16, 2)                                   // semua "Setuju"
            + [26 => 2, 27 => 2, 28 => 1, 29 => 2, 30 => 1, 31 => 2, 32 => 2, 33 => 2];

        $answers = collect($picks)->map(fn ($pick, $position) => [
            'q' => $questions[$position]->id, 'type' => 'option', 'option' => $questions[$position]->options[$pick - 1]->id,
        ])->values()->all();
        $answers[] = ['q' => $questions[8]->id, 'type' => 'multi', 'options' => [$questions[8]->options[3]->id], 'other' => false];
        $answers[] = ['q' => $questions[9]->id, 'type' => 'option', 'option' => $questions[9]->options[1]->id];

        Livewire::test(DataEntry::class, ['survey' => $survey])->call('save', $respondent->id, $answers)->assertHasNoErrors();

        $row = collect((new SpssExporter)->variables($survey))->mapWithKeys(fn ($variable) => [$variable['name'] => $variable['data'][0]]);

        // Health literacy mengikuti Bab IV: jawaban asli tetap berkode 4-1, skornya 1/0, total 0-16.
        $this->assertSame(3, $row['hl1']);                 // Setuju = 3, bukan urutan tombol (2)
        $this->assertEquals(1, $row['hl1_skor']);          // Setuju dihitung "mudah" = 1
        $this->assertEquals(16, $row['hl_total']);
        $this->assertSame(3, $row['hl_kategori']);         // 13-16 = tinggi
        // Usia mengikuti Bab IV lewat labelnya: pilihan ke-2 di kuesioner ini adalah 60-74 = 2,
        // dan "<20" (kalau ada) = 0.
        $variables = collect((new SpssExporter)->variables($survey))->keyBy('name');
        $this->assertSame(2, $row['usia']);
        $this->assertSame('U1 Usia dewasa (20-59 tahun)', $variables['usia']['values'][1]);
        $this->assertSame(0, array_key_first($variables['usia']['values']));

        // SITB tunggal: hanya "Petugas kesehatan" yang dicentang -> kode 4.
        $this->assertSame(4, $row['sitb']);
        $this->assertSame('SITB4 Petugas kesehatan', $variables['sitb']['values'][4]);

        // Bab IV: semua data berskala ordinal (penanda skala ukur di SPSS).
        $this->assertSame(['ordinal'], $variables->where('type', 'number')->except('no')->pluck('measure')->unique()->values()->all());

        // Riwayat putus obat mengikuti kode Bab IV (RPO1 = Ya, RPO2 = Tidak); opsi centang tetap 1/0.
        $this->assertSame([2, 2], [$row['riwayat_putus'], $row['obat']]);
        $this->assertSame('Rifampisin, Isoniazid', $variables['obat']['values'][2]);
        $this->assertSame([1 => 'RPO1 Ya', 2 => 'RPO2 Tidak'], $variables['riwayat_putus']['values']);
        $this->assertSame('PK4 Lain-lain', $variables['pekerjaan']['values'][4]);

        // Isian "Lainnya" pekerjaan tidak lagi berupa teks; yang ada kode angkanya di pekerjaan_rinci.
        $this->assertArrayNotHasKey('pekerjaan_lain', $variables->all());
        $this->assertSame('number', $variables['pekerjaan_rinci']['type']);
        $this->assertSame(['nama', 'no_rm'], $variables->where('type', 'string')->keys()->sort()->values()->all());

        // Sumber informasi hanya sebagai SITB, tanpa variabel 0/1 per sumber.
        $this->assertSame([], array_values(array_filter(array_keys($row->all()), fn ($name) => str_starts_with($name, 'info_'))));
        $this->assertSame([0, 0, 1, 0, 1, 0, 0, 2], [$row['mmas1'], $row['mmas2'], $row['mmas3'], $row['mmas4'], $row['mmas5'], $row['mmas6'], $row['mmas7'], $row['mmas8']]);
        $this->assertEquals(0, $row['mmas3_skor']);        // Ya pada butir 3 = tidak patuh
        $this->assertEquals(1, $row['mmas5_skor']);        // Ya pada butir 5 = patuh
        $this->assertEquals(0.75, $row['mmas8_skor']);
        $this->assertEquals(6.75, $row['mmas_total']);
        $this->assertSame(2, $row['mmas_kategori']);

        $this->get(route('surveys.spss', [$survey, 'sav']))->assertOk();
        $this->get(route('surveys.spss', [$survey, 'csv']))->assertNotFound();

        // Versi Excel: lembar Data berkode angka dan lembar Buku kode.
        $xlsx = $this->get(route('surveys.spss', [$survey, 'xlsx']))->assertOk()->getFile()->getPathname();
        $this->assertStringEndsWith('.xlsx', $xlsx);

        $reader = new XlsxReader;
        $reader->open($xlsx);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $sheetRow) {
                $sheets[$sheet->getName()][] = $sheetRow->toArray();
            }
        }

        $reader->close();

        $this->assertSame(['Data', 'Buku kode'], array_keys($sheets));
        $data = array_combine($sheets['Data'][0], $sheets['Data'][1]);
        $this->assertEquals([3, 16, 3, 6.75, 'Sari'], [$data['hl1'], $data['hl_total'], $data['hl_kategori'], $data['mmas_total'], $data['nama']]);

        $codebook = collect($sheets['Buku kode'])->keyBy(0);
        $this->assertSame('0 = Tidak; 1 = Ya', $codebook['mmas1'][3]);
        $this->assertSame('ordinal', $codebook['hl1'][2]);
    }

    public function test_deleting_survey_and_question_removes_answers(): void
    {
        $survey = $this->survey();
        $respondent = $survey->respondents()->create(['name' => 'Budi']);
        [$gender, $job] = $survey->questions()->with('options')->get()->all();

        Livewire::test(DataEntry::class, ['survey' => $survey])->call('save', $respondent->id, [
            ['q' => $gender->id, 'type' => 'option', 'option' => $gender->options[0]->id],
            ['q' => $job->id, 'type' => 'option', 'option' => $job->options[0]->id],
        ]);

        Livewire::test(QuestionEditor::class, ['survey' => $survey])->call('delete', $gender->id);

        $this->assertSame(1, Question::count());
        $this->assertSame(1, Answer::count());
        $this->assertSame(1, $job->fresh()->position);

        Livewire::test(SurveyIndex::class)->call('delete', $survey->id);

        $this->assertSame(0, Survey::count());
        $this->assertSame(0, Answer::count());
    }
}
