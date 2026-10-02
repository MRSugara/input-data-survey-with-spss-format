<?php

namespace App\Livewire\Concerns;

/**
 * Memeriksa hak akses survei pada setiap permintaan Livewire, termasuk pemanggilan aksi
 * sesudah halaman dimuat, jadi tidak bergantung pada middleware rute saja.
 *
 * Komponen pemakainya punya properti $survey dan konstanta ABILITY.
 */
trait GuardsSurvey
{
    public function bootedGuardsSurvey(): void
    {
        $user = auth()->user();

        abort_unless($this->survey->roleFor($user) !== null, 404);
        abort_unless($this->survey->allows($user, static::ABILITY), 403);
    }
}
