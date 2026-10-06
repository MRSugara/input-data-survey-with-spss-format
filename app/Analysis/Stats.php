<?php

namespace App\Analysis;

/**
 * Statistik dasar untuk tab Hasil. Rumusnya mengikuti keluaran SPSS: simpangan baku dan
 * varians memakai pembagi n - 1, chi-square adalah Pearson tanpa koreksi kontinuitas.
 */
class Stats
{
    /**
     * @param  array<int, float|int>  $values
     */
    public static function mean(array $values): ?float
    {
        return $values === [] ? null : array_sum($values) / count($values);
    }

    /**
     * @param  array<int, float|int>  $values
     */
    public static function variance(array $values): ?float
    {
        $n = count($values);

        if ($n < 2) {
            return null;
        }

        $mean = array_sum($values) / $n;

        return array_sum(array_map(fn ($value) => ($value - $mean) ** 2, $values)) / ($n - 1);
    }

    /**
     * @param  array<int, float|int>  $values
     */
    public static function sd(array $values): ?float
    {
        $variance = self::variance($values);

        return $variance === null ? null : sqrt($variance);
    }

    /**
     * @param  array<int, float|int>  $values
     */
    public static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? (float) $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * Cronbach's alpha. Tiap baris adalah satu responden, tiap kolom satu butir; hanya
     * responden yang semua butirnya terisi yang boleh dimasukkan.
     *
     * @param  array<int, array<int, float|int>>  $rows
     */
    public static function cronbachAlpha(array $rows): ?float
    {
        $items = count($rows[0] ?? []);

        if (count($rows) < 2 || $items < 2) {
            return null;
        }

        $totalVariance = self::variance(array_map('array_sum', $rows));

        if (! $totalVariance) {
            return null;
        }

        $itemVariances = 0.0;

        for ($i = 0; $i < $items; $i++) {
            $itemVariances += self::variance(array_column($rows, $i));
        }

        return ($items / ($items - 1)) * (1 - $itemVariances / $totalVariance);
    }

    /**
     * Uji chi-square Pearson untuk tabel silang. Baris atau kolom yang seluruhnya nol
     * dibuang dulu karena tidak punya frekuensi harapan.
     *
     * @param  array<int, array<int, int>>  $table
     * @return array{chi2: float, df: int, p: float, v: float, n: int, minExpected: float, lowExpected: int, cells: int}|null
     */
    public static function chiSquare(array $table): ?array
    {
        // Nomor kategori asli disimpan dulu: dipakai sebagai skor pada uji linear-by-linear.
        $rowCodes = array_keys(array_filter($table, fn (array $row) => array_sum($row) > 0));
        $table = array_values(array_filter($table, fn (array $row) => array_sum($row) > 0));

        if ($table === []) {
            return null;
        }

        $columns = array_values(array_filter(
            array_keys($table[0]),
            fn ($column) => array_sum(array_column($table, $column)) > 0,
        ));

        $rowTotals = array_map(fn (array $row) => array_sum(array_intersect_key($row, array_flip($columns))), $table);
        $columnTotals = array_map(fn ($column) => array_sum(array_column($table, $column)), $columns);
        $n = array_sum($rowTotals);
        $df = (count($table) - 1) * (count($columns) - 1);

        if ($df < 1 || $n === 0) {
            return null;
        }

        $chi2 = 0.0;
        $likelihood = 0.0;
        $minExpected = INF;
        $lowExpected = 0;
        $x = [];
        $y = [];

        foreach ($table as $r => $row) {
            foreach ($columns as $c => $column) {
                $observed = $row[$column];
                $expected = $rowTotals[$r] * $columnTotals[$c] / $n;
                $chi2 += ($observed - $expected) ** 2 / $expected;
                $likelihood += $observed > 0 ? 2 * $observed * log($observed / $expected) : 0;
                $minExpected = min($minExpected, $expected);
                $lowExpected += $expected < 5 ? 1 : 0;

                for ($i = 0; $i < $observed; $i++) {
                    $x[] = $rowCodes[$r] + 1;
                    $y[] = $column + 1;
                }
            }
        }

        // Linear-by-linear association (Mantel-Haenszel): (n - 1) r², df = 1, dengan r korelasi
        // Pearson antara nomor kategori baris dan kolom.
        $r = self::pearson($x, $y)['r'] ?? null;
        $linear = $r === null ? null : ($n - 1) * $r ** 2;

        return [
            'chi2' => $chi2,
            'df' => $df,
            'p' => self::chiSquareP($chi2, $df),
            // Cramér's V: kekuatan hubungan 0-1 yang bisa dibandingkan antar tabel berbeda ukuran.
            'v' => sqrt($chi2 / ($n * min(count($table) - 1, count($columns) - 1))),
            'n' => $n,
            'minExpected' => $minExpected,
            'lowExpected' => $lowExpected,
            'cells' => count($table) * count($columns),
            'likelihood' => $likelihood,
            'likelihoodP' => self::chiSquareP($likelihood, $df),
            'linear' => $linear,
            'linearP' => $linear === null ? null : self::chiSquareP($linear, 1),
        ];
    }

    /**
     * Korelasi Pearson dengan nilai p dua sisi (uji t, df = n - 2).
     *
     * @param  array<int, float|int>  $x
     * @param  array<int, float|int>  $y
     * @return array{r: float, p: float, n: int}|null
     */
    public static function pearson(array $x, array $y): ?array
    {
        $n = count($x);

        if ($n < 3 || $n !== count($y)) {
            return null;
        }

        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = $sxx = $syy = 0.0;

        foreach ($x as $i => $value) {
            $sxy += ($value - $mx) * ($y[$i] - $my);
            $sxx += ($value - $mx) ** 2;
            $syy += ($y[$i] - $my) ** 2;
        }

        if ($sxx == 0.0 || $syy == 0.0) {
            return null;
        }

        $r = max(-1.0, min(1.0, $sxy / sqrt($sxx * $syy)));
        $p = abs($r) >= 1.0 ? 0.0 : self::tTestP($r * sqrt(($n - 2) / (1 - $r ** 2)), $n - 2);

        return ['r' => $r, 'p' => $p, 'n' => $n];
    }

    /**
     * r tabel: nilai r terkecil yang bermakna pada taraf alpha dua sisi untuk n responden
     * (df = n - 2). Dicari dari t kritis lewat bagi dua, lalu r = t / sqrt(df + t²).
     */
    public static function rCritical(int $n, float $alpha = 0.05): ?float
    {
        $df = $n - 2;

        if ($df < 1) {
            return null;
        }

        [$low, $high] = [0.0, 1000.0];

        for ($i = 0; $i < 200; $i++) {
            $t = ($low + $high) / 2;
            self::tTestP($t, $df) > $alpha ? $low = $t : $high = $t;
        }

        return $t / sqrt($df + $t ** 2);
    }

    /**
     * Korelasi peringkat Spearman. Nilai kembar diberi peringkat rata-rata, lalu dihitung
     * korelasi Pearson atas peringkatnya; p dua sisi dari pendekatan t dengan df = n - 2,
     * sama seperti keluaran SPSS.
     *
     * @param  array<int, float|int>  $x
     * @param  array<int, float|int>  $y
     * @return array{rho: float, p: float, n: int}|null
     */
    public static function spearman(array $x, array $y): ?array
    {
        $n = count($x);

        if ($n < 3 || $n !== count($y)) {
            return null;
        }

        $rx = self::ranks($x);
        $ry = self::ranks($y);
        $mx = array_sum($rx) / $n;
        $my = array_sum($ry) / $n;
        $sxy = $sxx = $syy = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $sxy += ($rx[$i] - $mx) * ($ry[$i] - $my);
            $sxx += ($rx[$i] - $mx) ** 2;
            $syy += ($ry[$i] - $my) ** 2;
        }

        // Salah satu variabel tidak bervariasi: korelasi tidak terdefinisi.
        if ($sxx == 0.0 || $syy == 0.0) {
            return null;
        }

        $rho = max(-1.0, min(1.0, $sxy / sqrt($sxx * $syy)));

        if (abs($rho) >= 1.0) {
            return ['rho' => $rho, 'p' => 0.0, 'n' => $n];
        }

        $t = $rho * sqrt(($n - 2) / (1 - $rho ** 2));

        return ['rho' => $rho, 'p' => self::tTestP($t, $n - 2), 'n' => $n];
    }

    /**
     * Peringkat mulai 1; nilai yang sama mendapat rata-rata peringkatnya.
     *
     * @param  array<int, float|int>  $values
     * @return array<int, float>
     */
    public static function ranks(array $values): array
    {
        $values = array_values($values);
        $order = array_keys($values);
        usort($order, fn ($a, $b) => $values[$a] <=> $values[$b]);

        $ranks = [];
        $n = count($order);

        for ($i = 0; $i < $n; $i = $j) {
            $j = $i;

            while ($j < $n && $values[$order[$j]] == $values[$order[$i]]) {
                $j++;
            }

            // Posisi i..j-1 (mulai 0) setara peringkat i+1..j; rata-ratanya (i + 1 + j) / 2.
            for ($k = $i; $k < $j; $k++) {
                $ranks[$order[$k]] = (float) ($i + 1 + $j) / 2;
            }
        }

        ksort($ranks);

        return $ranks;
    }

    /**
     * Nilai p dua sisi untuk statistik t: I_{df / (df + t²)}(df / 2, 1 / 2).
     */
    public static function tTestP(float $t, int $df): float
    {
        return self::incompleteBeta($df / ($df + $t * $t), $df / 2, 0.5);
    }

    /**
     * Fungsi beta tak lengkap yang diregulasi, I_x(a, b), lewat pecahan berlanjut (Lentz).
     */
    private static function incompleteBeta(float $x, float $a, float $b): float
    {
        if ($x <= 0) {
            return 0.0;
        }

        if ($x >= 1) {
            return 1.0;
        }

        // Pecahan berlanjutnya cepat konvergen hanya untuk x kecil; sisanya pakai simetri.
        if ($x > ($a + 1) / ($a + $b + 2)) {
            return 1 - self::incompleteBeta(1 - $x, $b, $a);
        }

        $front = exp(self::logGamma($a + $b) - self::logGamma($a) - self::logGamma($b) + $a * log($x) + $b * log(1 - $x)) / $a;
        $tiny = 1e-300;
        $c = 1.0;
        $d = 1 - ($a + $b) * $x / ($a + 1);
        $d = abs($d) < $tiny ? $tiny : $d;
        $d = 1 / $d;
        $h = $d;

        for ($m = 1; $m < 1000; $m++) {
            foreach ([
                $m * ($b - $m) * $x / (($a + 2 * $m - 1) * ($a + 2 * $m)),
                -($a + $m) * ($a + $b + $m) * $x / (($a + 2 * $m) * ($a + 2 * $m + 1)),
            ] as $term) {
                $d = 1 + $term * $d;
                $d = abs($d) < $tiny ? $tiny : $d;
                $c = 1 + $term / $c;
                $c = abs($c) < $tiny ? $tiny : $c;
                $d = 1 / $d;
                $delta = $d * $c;
                $h *= $delta;
            }

            if (abs($delta - 1) < 1e-15) {
                break;
            }
        }

        return min(1.0, $front * $h);
    }

    /**
     * Peluang ekor kanan distribusi chi-square: Q(df/2, x/2).
     */
    public static function chiSquareP(float $chi2, int $df): float
    {
        if ($chi2 <= 0) {
            return 1.0;
        }

        return self::upperGamma($df / 2, $chi2 / 2);
    }

    /**
     * Fungsi gamma tak lengkap atas yang diregulasi, Q(a, x): deret untuk x kecil,
     * pecahan berlanjut (Lentz) untuk x besar.
     */
    private static function upperGamma(float $a, float $x): float
    {
        $logPrefix = -$x + $a * log($x) - self::logGamma($a);

        if ($x < $a + 1) {
            $term = 1 / $a;
            $sum = $term;

            for ($n = 1; $n < 1000; $n++) {
                $term *= $x / ($a + $n);
                $sum += $term;

                if (abs($term) < abs($sum) * 1e-15) {
                    break;
                }
            }

            return max(0.0, 1 - $sum * exp($logPrefix));
        }

        $tiny = 1e-300;
        $b = $x + 1 - $a;
        $c = 1 / $tiny;
        $d = 1 / $b;
        $h = $d;

        for ($i = 1; $i < 1000; $i++) {
            $an = -$i * ($i - $a);
            $b += 2;
            $d = $an * $d + $b;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = $b + $an / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $delta = $d * $c;
            $h *= $delta;

            if (abs($delta - 1) < 1e-15) {
                break;
            }
        }

        return min(1.0, exp($logPrefix) * $h);
    }

    /**
     * ln Γ(x), pendekatan Lanczos.
     */
    private static function logGamma(float $x): float
    {
        $coefficients = [76.18009172947146, -86.50532032941677, 24.01409824083091, -1.231739572450155, 0.1208650973866179e-2, -0.5395239384953e-5];
        $y = $x;
        $tmp = $x + 5.5;
        $tmp -= ($x + 0.5) * log($tmp);
        $series = 1.000000000190015;

        foreach ($coefficients as $coefficient) {
            $series += $coefficient / ++$y;
        }

        return -$tmp + log(2.5066282746310005 * $series / $x);
    }
}
