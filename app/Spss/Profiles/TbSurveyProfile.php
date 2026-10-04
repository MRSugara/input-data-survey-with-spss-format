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

    /** Label nilai sesuai daftar Coding di Bab IV (revisi), dengan kode yang sama. */
    private const VALUES = [
        'jk' => [1 => 'JK1 Laki-laki', 2 => 'JK2 Perempuan'],
        'pendidikan' => [1 => 'PT1 Tidak sekolah', 2 => 'PT2 SD', 3 => 'PT3 SMP', 4 => 'PT4 SMA/SMK', 5 => 'PT5 Perguruan tinggi'],
        'pekerjaan' => [1 => 'PK1 Tidak bekerja/IRT', 2 => 'PK2 Petani/pedagang', 3 => 'PK3 PNS', 4 => 'PK4 Lain-lain'],
        'lama_obat' => [1 => 'LP1 < 2 bulan', 2 => 'LP2 2-6 bulan', 3 => 'LP3 > 6 bulan'],
        'riwayat_putus' => [1 => 'RPO1 Ya', 2 => 'RPO2 Tidak'],
        'pendapatan' => [1 => 'UMR1 < UMR Kota Malang', 2 => 'UMR2 > UMR Kota Malang'],
        'sitb' => [1 => 'SITB1 Buku/media cetak (poster)', 2 => 'SITB2 Internet/sosial media', 3 => 'SITB3 Jurnal artikel ilmiah', 4 => 'SITB4 Petugas kesehatan', 5 => 'SITB5 Lainnya'],
    ];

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
            && $byPosition->get(8)?->multiple && $byPosition->get(9) !== null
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
                'single' => [
                    'name' => 'sitb',
                    'label' => 'Sumber informasi TB (SITB; bila lebih dari satu, pilihan pertama)',
                    'only' => true,
                    'values' => self::VALUES['sitb'],
                ],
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
                    1 => 'U1 Usia dewasa (20-59 tahun)',
                    2 => 'U2 Usia pra-lansia (60-74 tahun)',
                    3 => 'U3 Usia lansia (75-89 tahun; di naskah tertulis U4)',
                    4 => 'U4 Usia sangat tua (>= 90 tahun; di naskah tertulis U5)',
                ],
                'measure' => 'ordinal',
            ],
            // Revisi Bab IV: O1 Rifampisin, O2 Isoniazid, O3 Pirazinamid, O4 Etambutol. Responden
            // umumnya mengonsumsi beberapa obat sekaligus, jadi tiap kode menjadi satu variabel
            // (1 = dikonsumsi sesuai jadwal, 0 = tidak).
            // Soal 9 sekarang satu pilihan: 1 = Rifampisin, Isoniazid, Pirazinamid, Etambutol;
            // 2 = Rifampisin, Isoniazid. Versi lama (centang per obat) tetap dikenali.
            $position === 9 => $question->multiple
                ? ['name' => 'obat', 'label' => self::LABELS[9], 'optionNames' => ['o1', 'o2', 'o3', 'o4']]
                : ['name' => 'obat', 'label' => self::LABELS[9], 'measure' => 'nominal'],
            // Isian "Lainnya" pekerjaan hanya sebagai kode angka (pekerjaan_rinci), tanpa kolom teks,
            // supaya semua kolom bisa dihitung.
            $position === 4 => ['name' => 'pekerjaan', 'label' => self::LABELS[4], 'otherText' => false, 'values' => self::VALUES['pekerjaan']],
            default => [
                'name' => self::NAMES[$position],
                'label' => self::LABELS[$position],
                'measure' => in_array($position, self::ORDINAL, true) ? 'ordinal' : 'nominal',
                ...(isset(self::VALUES[self::NAMES[$position]]) ? ['values' => self::VALUES[self::NAMES[$position]]] : []),
            ],
        };
    }
}
