<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Reports\WordReport;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __invoke(Survey $survey, WordReport $report): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'laporan').'.docx';

        $report->write($survey, $path);

        return response()
            ->download($path, Str::slug($survey->name).'-laporan-'.now()->format('Ymd-His').'.docx')
            ->deleteFileAfterSend();
    }
}
