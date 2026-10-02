<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Folder cadangan database
    |--------------------------------------------------------------------------
    |
    | Sengaja di luar folder proyek, supaya cadangan tidak ikut hilang kalau
    | folder proyek terhapus atau database dibuat ulang.
    |
    */

    'path' => env('BACKUP_PATH', ($_SERVER['HOME'] ?? getenv('HOME') ?: storage_path()).'/Backup-InputDataCepat'),

    // Jarak minimum antar cadangan otomatis, dalam menit.
    'interval' => (int) env('BACKUP_INTERVAL', 60),

    // Jumlah berkas cadangan yang disimpan; yang paling lama dihapus.
    'keep' => (int) env('BACKUP_KEEP', 100),

];
