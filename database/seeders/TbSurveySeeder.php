<?php

namespace Database\Seeders;

use App\Models\Survey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Kuesioner dari soal.md: identitas, health literacy, dan kepatuhan minum obat TB.
 */
class TbSurveySeeder extends Seeder
{
    private const NAME = 'Kuesioner Health Literacy dan Kepatuhan Minum Obat TB';

    /**
     * Skor, skala, kategori, dan hipotesis sesuai Bab IV skripsi:
     * - Health literacy (HLS-EU-Q16): Sangat setuju/Setuju = 1, Tidak setuju/Sangat tidak setuju = 0,
     *   total 0-16, rendah 0-8, sedang 9-12, tinggi 13-16.
     * - Kepatuhan (MMAS-8): butir 1-4, 6, 7 "Tidak" = 1; butir 5 "Ya" = 1; butir 8 berjenjang 1 sampai 0;
     *   total 0-8, rendah < 6, sedang 6 sampai < 8, tinggi 8.
     * - H1: hubungan kategori health literacy dengan kategori kepatuhan, uji Spearman rank.
     */
    public static function applyThesisScoring(Survey $survey): void
    {
        $questions = $survey->questions()->with('options')->get()->keyBy('position');
        $score = function (int $position, array $scores) use ($questions) {
            foreach ($questions[$position]->options as $i => $option) {
                $option->update(['score' => $scores[$i]]);
            }
        };

        foreach (range(10, 25) as $position) {
            $score($position, [1, 1, 0, 0]);
        }

        foreach ([26, 27, 28, 29, 31, 32] as $position) {
            $score($position, [0, 1]);
        }

        $score(30, [1, 0]);
        $score(33, [1, 0.75, 0.5, 0.25, 0]);

        $healthLiteracy = $survey->scales()->updateOrCreate(['variable' => 'hl'], [
            'position' => 1,
            'name' => 'Health Literacy',
            'categories' => [['label' => 'Rendah', 'min' => 0], ['label' => 'Sedang', 'min' => 9], ['label' => 'Tinggi', 'min' => 13]],
        ]);
        $adherence = $survey->scales()->updateOrCreate(['variable' => 'mmas'], [
            'position' => 2,
            'name' => 'Kepatuhan Minum Obat (MMAS-8)',
            'categories' => [['label' => 'Rendah', 'min' => 0], ['label' => 'Sedang', 'min' => 6], ['label' => 'Tinggi', 'min' => 8]],
        ]);

        $survey->questions()->whereBetween('position', [10, 25])->update(['scale_id' => $healthLiteracy->id]);
        $survey->questions()->whereBetween('position', [26, 33])->update(['scale_id' => $adherence->id]);

        $survey->hypotheses()->firstOrCreate(
            ['x' => "c:{$healthLiteracy->id}", 'y' => "c:{$adherence->id}"],
            [
                'position' => 1,
                'statement' => 'Terdapat hubungan health literacy dengan kepatuhan minum obat pada pasien TB paru di Puskesmas Kedungkandang',
                'test' => 'spearman',
            ],
        );
    }

    public function run(): void
    {
        if (Survey::where('name', self::NAME)->exists()) {
            $this->command?->warn('Survei sudah ada, dilewati.');

            return;
        }

        $likert = ['Sangat setuju', 'Setuju', 'Tidak setuju', 'Sangat tidak setuju'];
        $yesNo = ['Ya', 'Tidak'];

        // [pertanyaan, opsi, ada Lainnya, boleh lebih dari satu]
        $sections = [
            'I. Identitas' => [
                ['Usia', ['20-59', '60-74', '75-89', '>90']],
                ['Jenis Kelamin', ['Laki-laki', 'Perempuan']],
                ['Pendidikan Terakhir', ['Tidak sekolah', 'SD', 'SMP', 'SMA', 'Perguruan Tinggi']],
                ['Pekerjaan', ['Tidak bekerja/IRT', 'Petani/pedagang', 'PNS'], true],
                ['Lama Menjalani Pengobatan TB', ['<2 bulan', '2-6 bulan', '>6 bulan']],
                ['Riwayat Tusuk Obat atau mengulang pengobatan', $yesNo],
                ['Pendapatan', ['Kurang dari UMR Kota Malang', 'Lebih dari UMR Kota Malang']],
                ['Sumber Informasi TB', ['Buku/media cetak', 'Internet/sosmed', 'Jurnal artikel ilmiah', 'Petugas kesehatan'], true, true],
                ['Obat yang dikonsumsi Sesuai Jadwal', ['Rifampisin, Isoniazid, Pirazinamid, Etambutol', 'Rifampisin, Isoniazid']],
            ],
            'II. Kuesioner Health Literacy' => array_map(fn (string $text) => [$text, $likert], [
                'Saya mudah mencari informasi tentang TB',
                'Saya mudah menemukan informasi tentang cara minum obat TB dengan benar',
                'Saya mudah memperoleh informasi mengenai efek samping obat TB',
                'Saya mudah mencari informasi tentang pencegahan penularan TB',
                'Saya memahami penjelasan tenaga kesehatan mengenai penyakit TB',
                'Saya memahami aturan minum obat TB yang diberikan tenaga kesehatan',
                'Saya memahami informasi pada kemasan atau label obat TB',
                'Saya memahami pentingnya minum obat TB secara teratur',
                'Saya mampu menilai apakah informasi kesehatan tentang TB dapat dipercaya',
                'Saya mampu membedakan informasi TB yang benar dan salah',
                'Saya mampu menentukan informasi penting terkait pengobatan TB',
                'Saya memahami dampak apabila obat TB tidak diminum secara rutin',
                'Saya mengikuti anjuran tenaga kesehatan mengenai pengobatan TB',
                'Saya menerapkan informasi kesehatan untuk menjaga kesehatan selama pengobatan TB',
                'Saya mampu mengatur jadwal minum obat tiap hari',
                'Saya menggunakan informasi kesehatan untuk mencegah penularan TB kepada orang lain',
            ]),
            'III. Kuesioner Kepatuhan Minum Obat' => [
                ['Apakah anda pernah lupa untuk minum obat', $yesNo],
                ['Apakah terkadang melewatkan minum obat karena alasan selain lupa selama 2 minggu terakhir dimana ada hari hari tidak minum obat', $yesNo],
                ['Pernahkah mengurangi atau berhenti minum obat tanpa memberitahu dokter karena terasa lebih buruk saat meminumnya', $yesNo],
                ['Ketika bepergian atau meninggalkan rumah apakah terkadang lupa membawa obat', $yesNo],
                ['Apakah anda minum semua obat anda kemarin', $yesNo],
                ['Ketika anda merasa gejala gejala terkendali apakah anda terkadang tidak minum obat', $yesNo],
                ['Apakah merasa terganggu untuk menjalani pengobatan', $yesNo],
                ['Seberapa sering mengalami kesulitan mengingat untuk meminum semua obat', ['Tidak pernah', 'Sesekali', 'Kadang kadang', 'Biasanya', 'Sepanjang waktu']],
            ],
        ];

        DB::transaction(function () use ($sections) {
            $survey = Survey::create(['name' => self::NAME]);
            $position = 0;

            foreach ($sections as $section => $questions) {
                foreach ($questions as $item) {
                    $question = $survey->questions()->create([
                        'position' => ++$position,
                        'section' => $section,
                        'text' => $item[0],
                        'has_other' => $item[2] ?? false,
                        'multiple' => $item[3] ?? false,
                    ]);

                    foreach ($item[1] as $i => $label) {
                        $question->options()->create(['position' => $i + 1, 'label' => $label]);
                    }
                }
            }

            self::applyThesisScoring($survey);
        });
    }
}
