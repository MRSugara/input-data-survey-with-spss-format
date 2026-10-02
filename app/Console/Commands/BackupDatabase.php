<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('backup:database {--force : Buat cadangan walau belum waktunya atau data tidak berubah}')]
#[Description('Cadangkan database ke folder di luar proyek')]
class BackupDatabase extends Command
{
    public function handle(): int
    {
        $path = DatabaseBackup::run($this->option('force'));

        $this->info($path ? "Cadangan dibuat: {$path}" : 'Dilewati: cadangan terakhir masih baru atau data tidak berubah.');

        return self::SUCCESS;
    }
}
