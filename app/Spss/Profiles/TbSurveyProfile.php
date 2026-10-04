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
     * Kode usia dicocokkan lewat label, bukan urutan opsi, karena opsi "<20" ditambahkan
     * belakangan dan tidak selalu ada.
     */
    private static function ageCode(string $label): ?int
    {
        $label = str_replace([' ', '≥', 'tahun'], ['', '>', ''], mb_strtolower($label));

        return match (true) {
            str_starts_with($label, '<20') => 0,
            str_starts_with($label, '20-59') => 1,
            str_starts_with($label, '60-74') => 2,
            str_starts_with($label, '75-89') => 3,
            str_starts_with($label, '>90'), str_starts_with($label, '>=90') => 4,
            default => null,
        };
    }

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
            $position === 8 => [
                'name' => 'info',
                'label' => self::LABELS[8],
                'options' => ['buku', 'internet', 'jurnal', 'petugas'],
                // Bab IV: SITB1-SITB5 sebagai satu variabel; responden yang mencentang lebih
                // dari satu sumber diberi sumber bernomor terkecil.
                'single' => ['name' => 'sitb', 'label' => 'Sumber informasi TB (SITB; bila lebih dari satu, pilihan pertama)', 'only' => true],
            ],
            // Bab IV: U1 = 20-59, U2 = 60-74, lalu 75-89 dan >= 90 (kode U4/U5 di naskah dianggap
            // salah ketik U3/U4). Kelompok < 20 tahun tidak ada di Bab IV, jadi diberi kode 0
            // supaya urutan ordinalnya tetap benar.
            $position === 1 => [
                'name' => 'usia',
                'label' => self::LABELS[1],
                'codes' => $question->options->map(fn ($option) => self::ageCode($option->label))->all(),
                'values' => [
                    0 => '< 20 tahun (tidak tercantum di Bab IV)',
                    1 => 'Usia dewasa (20-59 tahun)',
                    2 => 'Usia pra-lansia (60-74 tahun)',
                    3 => 'Usia lansia (75-89 tahun)',
                    4 => 'Usia sangat tua (>= 90 tahun)',
                ],
                'measure' => 'ordinal',
            ],
            $position === 9 => ['name' => 'obat', 'label' => self::LABELS[9], 'options' => ['rifampisin', 'isoniazid', 'pirazinamid', 'etambutol']],
            // Isian "Lainnya" pekerjaan hanya sebagai kode angka (pekerjaan_rinci), tanpa kolom teks,
            // supaya semua kolom bisa dihitung.
            $position === 4 => ['name' => 'pekerjaan', 'label' => self::LABELS[4], 'otherText' => false],
            default => [
                'name' => self::NAMES[$position],
                'label' => self::LABELS[$position],
                'measure' => in_array($position, self::ORDINAL, true) ? 'ordinal' : 'nominal',
            ],
        };
    }
}
