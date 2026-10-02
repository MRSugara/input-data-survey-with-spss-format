<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SpssExportController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Setup;
use App\Livewire\DataEntry;
use App\Livewire\QuestionEditor;
use App\Livewire\RespondentManager;
use App\Livewire\Results;
use App\Livewire\ScaleManager;
use App\Livewire\SurveyIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::livewire('masuk', Login::class)->name('login');
    Route::livewire('buat-akun', Setup::class)->name('setup');
});

Route::post('keluar', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

// Semua halaman survei berisi data responden, jadi hanya untuk yang sudah login.
Route::livewire('/', SurveyIndex::class)->middleware('auth')->name('surveys.index');

Route::prefix('survei/{survey}')->name('surveys.')->middleware('auth')->group(function () {
    Route::livewire('soal', QuestionEditor::class)->name('questions');
    Route::livewire('skala', ScaleManager::class)->name('scales');
    Route::livewire('responden', RespondentManager::class)->name('respondents');
    Route::livewire('input', DataEntry::class)->name('entry');
    Route::livewire('hasil', Results::class)->name('results');
    Route::get('ekspor', ExportController::class)->name('export');
    Route::get('laporan', ReportController::class)->name('report');
    Route::get('spss/{format}', SpssExportController::class)->whereIn('format', ['sav', 'xlsx'])->name('spss');
});
