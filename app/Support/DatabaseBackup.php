<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Cadangan database SQLite ke folder di luar proyek. Salinannya dibuat dengan VACUUM INTO,
 * jadi konsisten walau ada yang sedang menginput.
 */
class DatabaseBackup
{
    /**
     * Buat cadangan. Tanpa $force, dilewati kalau cadangan terakhir masih lebih baru dari
     * jarak minimum, atau kalau database tidak berubah sejak cadangan terakhir.
     *
     * @return string|null lokasi berkas cadangan, atau null kalau dilewati
     */
    public static function run(bool $force = false): ?string
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if ($connection->getDriverName() !== 'sqlite' || $database === ':memory:' || ! is_file($database)) {
            return null;
        }

        $directory = config('backup.path');
        File::ensureDirectoryExists($directory);

        $existing = collect(File::glob($directory.'/database-*.sqlite'))->sort()->values();
        $latest = $existing->last();

        if (! $force && $latest) {
            $fresh = filemtime($latest) > now()->subMinutes(config('backup.interval'))->getTimestamp();
            $unchanged = filemtime($latest) >= self::lastModified($database);

            if ($fresh || $unchanged) {
                return null;
            }
        }

        $target = $directory.'/database-'.now()->timezone('Asia/Jakarta')->format('Ymd-His').'.sqlite';
        $connection->statement("VACUUM INTO '".str_replace("'", "''", $target)."'");

        collect(File::glob($directory.'/database-*.sqlite'))
            ->sort()
            ->values()
            ->slice(0, -max(1, config('backup.keep')))
            ->each(fn (string $file) => File::delete($file));

        return $target;
    }

    /**
     * Waktu perubahan terakhir, termasuk berkas WAL kalau ada.
     */
    private static function lastModified(string $database): int
    {
        return max(filemtime($database), is_file($database.'-wal') ? filemtime($database.'-wal') : 0);
    }
}
