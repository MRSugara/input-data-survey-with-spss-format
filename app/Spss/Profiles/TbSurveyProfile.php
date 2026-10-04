<?php

namespace App\Spss\Profiles;

use App\Models\Question;
use Illuminate\Support\Collection;

/**
 * Pengodean khusus kuesioner "Health Literacy dan Kepatuhan Minum Obat TB" (33 soal):
 * nama variabel yang bermakna dan kode jawaban yang lazim di SPSS. Skor butir, skor total,
 * dan kategori diambil dari skala di tab Skala (mengikuti Bab IV skripsi), bukan dari sini.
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
}
