<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SpssExportController;
use App\Livewire\DataEntry;
use App\Livewire\QuestionEditor;
use App\Livewire\RespondentManager;
use App\Livewire\Results;
use App\Livewire\ScaleManager;
use App\Livewire\SurveyIndex;
use Illuminate\Support\Facades\Route;

Route::livewire('/', SurveyIndex::class)->name('surveys.index');

Route::prefix('survei/{survey}')->name('surveys.')->group(function () {
    Route::livewire('soal', QuestionEditor::class)->name('questions');
    Route::livewire('skala', ScaleManager::class)->name('scales');
    Route::livewire('responden', RespondentManager::class)->name('respondents');
    Route::livewire('input', DataEntry::class)->name('entry');
    Route::livewire('hasil', Results::class)->name('results');
    Route::get('ekspor', ExportController::class)->name('export');
    Route::get('laporan', ReportController::class)->name('report');
    Route::get('spss/{format}', SpssExportController::class)->whereIn('format', ['sav', 'xlsx'])->name('spss');
});
