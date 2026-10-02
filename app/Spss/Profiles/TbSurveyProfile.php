<?php

namespace App\Spss\Profiles;

use App\Models\Question;
use Illuminate\Support\Collection;

/**
 * Pengodean khusus kuesioner "Health Literacy dan Kepatuhan Minum Obat TB" (33 soal):
 * nama variabel yang bermakna, skor health literacy yang dibalik supaya makin tinggi
 * makin baik, dan skor kepatuhan MMAS-8.
 */
class TbSurveyProfile
{
    private const NAMES = [
        1 => 'usia', 2 => 'jk', 3 => 'pendidikan', 4 => 'pekerjaan', 5 => 'lama_obat',
        6 => 'riwayat_putus', 7 => 'pendapatan', 8 => 'info', 9 => 'obat',
    ];

    private const LABELS = [
        1 => 'Usia (tahun)', 2 => 'Jenis kelamin', 3 => 'Pendidikan terakhir', 4 => 'Pekerjaan',
        5 => 'Lama menjalani pengobatan TB', 6 => 'Riwayat putus obat atau mengulang pengobatan',
        7 => 'Pendapatan', 8 => 'Sumber informasi TB', 9 => 'Obat dikonsumsi sesuai jadwal',
    ];

    private const ORDINAL = [1, 3, 5];

    /**
     * Profil hanya dipakai kalau susunan soalnya masih seperti kuesioner aslinya.
     *
     * @param  Collection<int, Question>  $questions
     */
    public static function matches(Collection $questions): bool
    {
        $byPosition = $questions->keyBy('position');
        $optionCount = fn (int $position) => $byPosition->get($position)?->options->count();

        return $questions->count() === 33
            && $byPosition->get(8)?->multiple && $byPosition->get(9)?->multiple
            && collect(range(10, 25))->every(fn ($p) => $optionCount($p) === 4 && ! $byPosition[$p]->multiple)
            && collect(range(26, 32))->every(fn ($p) => $optionCount($p) === 2 && ! $byPosition[$p]->multiple)
            && $optionCount(33) === 5
            && $optionCount(6) === 2;
    }

    /**
     * @return array<string, mixed>
     */
    public function question(Question $question): array
    {
        $position = $question->position;

        return match (true) {
            // Health literacy: Sangat setuju = 4 ... Sangat tidak setuju = 1
            $position >= 10 && $position <= 25 => [
                'name' => 'hl'.($position - 9),
                'label' => 'HL'.($position - 9).'. '.$question->text,
                'codes' => [4, 3, 2, 1],
                'measure' => 'ordinal',
            ],
            // Kepatuhan butir 1-7: Ya = 1, Tidak = 0
            $position >= 26 && $position <= 32 => [
                'name' => 'mmas'.($position - 25),
                'label' => 'MMAS'.($position - 25).'. '.$question->text,
                'codes' => [1, 0],
            ],
            $position === 33 => ['name' => 'mmas8', 'label' => 'MMAS8. '.$question->text, 'measure' => 'ordinal'],
            $position === 6 => ['name' => 'riwayat_putus', 'label' => self::LABELS[6], 'codes' => [1, 0]],
            $position === 8 => ['name' => 'info', 'label' => self::LABELS[8], 'options' => ['buku', 'internet', 'jurnal', 'petugas']],
            $position === 9 => ['name' => 'obat', 'label' => self::LABELS[9], 'options' => ['rifampisin', 'isoniazid', 'pirazinamid', 'etambutol']],
            default => [
                'name' => self::NAMES[$position],
                'label' => self::LABELS[$position],
                'measure' => in_array($position, self::ORDINAL, true) ? 'ordinal' : 'nominal',
            ],
        };
    }

    /**
     * Sisipkan skor total sesudah butir-butirnya.
     *
     * @param  array<int, array<string, mixed>>  $variables
     * @return array<int, array<string, mixed>>
     */
    public function withScores(array $variables): array
    {
        $byName = collect($variables)->keyBy('name');
        $cases = count($byName['nama']['data']);
        $column = fn (string $name) => $byName[$name]['data'];

        // Total hanya dihitung kalau semua butirnya terisi.
        $total = fn (array $columns) => array_map(function (int $i) use ($columns) {
            $values = array_column($columns, $i);

            return in_array(null, $values, true) || count($values) < count($columns) ? null : array_sum($values);
        }, $cases ? range(0, $cases - 1) : []);

        $hlTotal = [
            'name' => 'hl_total',
            'label' => 'Skor total health literacy (16-64)',
            'type' => 'number',
            'measure' => 'scale',
            'data' => $total(array_map(fn ($i) => $column('hl'.$i), range(1, 16))),
        ];

        // MMAS-8: butir 5 ("minum semua obat kemarin") satu-satunya yang Ya = patuh;
        // butir 8 dinilai 1 (tidak pernah) sampai 0 (sepanjang waktu) berselang 0,25.
        $scores = [];

        foreach (range(1, 8) as $i) {
            $data = array_map(fn ($value) => match (true) {
                $value === null => null,
                $i === 8 => (5 - $value) / 4,
                $i === 5 => $value,
                default => 1 - $value,
            }, $column('mmas'.$i));

            $scores[] = [
                'name' => "mmas{$i}_skor",
                'label' => $i === 8 ? 'Skor MMAS butir 8 (0-1)' : "Skor MMAS butir {$i} (1 = patuh)",
                'type' => 'number',
                'decimals' => $i === 8 ? 2 : 0,
                'measure' => 'scale',
                'data' => $data,
            ];
        }

        $mmasTotal = $total(array_column($scores, 'data'));

        $scores[] = ['name' => 'mmas_total', 'label' => 'Skor total kepatuhan MMAS-8 (0-8)', 'type' => 'number', 'decimals' => 2, 'measure' => 'scale', 'data' => $mmasTotal];
        $scores[] = [
            'name' => 'mmas_kategori',
            'label' => 'Kategori kepatuhan MMAS-8',
            'type' => 'number',
            'measure' => 'ordinal',
            'values' => [1 => 'Rendah (<6)', 2 => 'Sedang (6 sampai <8)', 3 => 'Tinggi (8)'],
            'data' => array_map(fn ($value) => match (true) {
                $value === null => null,
                $value >= 8 => 3,
                $value >= 6 => 2,
                default => 1,
            }, $mmasTotal),
        ];

        $result = [];

        foreach ($variables as $variable) {
            $result[] = $variable;

            if ($variable['name'] === 'hl16') {
                $result[] = $hlTotal;
            }
        }

        return [...$result, ...$scores];
    }
}
