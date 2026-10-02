<?php

namespace App\Support;

class QuestionParser
{
    /**
     * Pecah teks tempelan menjadi daftar soal. Tiap soal dipisah satu baris kosong:
     * baris pertama adalah pertanyaan, baris berikutnya adalah opsinya.
     *
     * @return array<int, array{text: string, options: array<int, string>, has_other: bool, scores: array<int, float|null>}>
     */
    public static function parseQuestions(string $raw): array
    {
        $blocks = preg_split('/\R\s*\R/u', trim(str_replace("\r\n", "\n", $raw)));
        $questions = [];

        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));

            if ($lines === []) {
                continue;
            }

            $text = preg_replace('/^\d+[.)]\s+/u', '', array_shift($lines));
            [$options, $hasOther, $scores] = self::parseOptions(implode("\n", $lines));

            $questions[] = ['text' => $text, 'options' => $options, 'has_other' => $hasOther, 'scores' => $scores];
        }

        return $questions;
    }

    /**
     * Satu opsi per baris. Penanda di depan ("a.", "1)", "-", "•") dibuang, dan baris
     * "Lainnya" tidak dijadikan opsi melainkan menyalakan jawaban Lainnya. Skor opsi
     * ditulis di belakang garis tegak: "Sangat setuju | 4".
     *
     * @return array{0: array<int, string>, 1: bool, 2: array<int, float|null>}
     */
    public static function parseOptions(string $raw): array
    {
        $options = [];
        $scores = [];
        $hasOther = false;

        foreach (preg_split('/\R/u', $raw) as $line) {
            $label = trim(preg_replace('/^\s*(?:[-•*]\s*|(?:[a-zA-Z]|\d{1,2})[.)]\s+)/u', '', $line));
            $score = null;

            if (preg_match('/^(.*?)\s*\|\s*(-?\d+(?:[.,]\d+)?)\s*$/u', $label, $match)) {
                $label = trim($match[1]);
                $score = (float) str_replace(',', '.', $match[2]);
            }

            if ($label === '') {
                continue;
            }

            if (self::isOther($label)) {
                $hasOther = true;

                continue;
            }

            $options[] = $label;
            $scores[] = $score;
        }

        return [$options, $hasOther, $scores];
    }

    private static function isOther(string $label): bool
    {
        return (bool) preg_match('/^(yang\s+)?lain(nya|-lain)?(\s*,?\s*sebutkan)?[\s:._…]*$/iu', $label);
    }
}
