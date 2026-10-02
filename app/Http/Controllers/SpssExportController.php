<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Spss\SpssExporter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpssExportController extends Controller
{
    public function __invoke(Survey $survey, string $format, SpssExporter $exporter): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'spss').'.'.$format;

        $format === 'xlsx' ? $exporter->writeXlsx($survey, $path) : $exporter->write($survey, $path);

        return response()
            ->download($path, Str::slug($survey->name).'-spss-'.now()->format('Ymd-His').'.'.$format)
            ->deleteFileAfterSend();
    }
}
