<?php

namespace App\Livewire;

use App\Analysis\Analyzer;
use App\Analysis\SurveyData;
use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Question;
use App\Models\Scale;
use App\Models\Survey;
use Livewire\Attributes\Url;
use Livewire\Component;

class Results extends Component
{
    use GuardsSurvey;

    public const ABILITY = 'manage';

    public Survey $survey;

    /** Variabel baris dan kolom tabel silang: "q:<id soal>" atau "s:<id skala>". */
    #[Url(as: 'baris')]
    public string $rowVar = '';

    #[Url(as: 'kolom')]
    public string $colVar = '';

    /** Dua variabel korelasi Spearman: "s:<id skala>" (skor total) atau "q:<id soal>". */
    #[Url(as: 'x')]
    public string $corX = '';

    #[Url(as: 'y')]
    public string $corY = '';

    public function render()
    {
        $data = new SurveyData($this->survey);
        $analyzer = new Analyzer;
        $variables = $analyzer->crosstabVariables($data);
        $rankVariables = $analyzer->rankVariables($data);
        $crosstabSuggestions = $analyzer->suggestCrosstabs($data, $variables);
        $correlationSuggestions = $analyzer->suggestCorrelations($data, $rankVariables);

        return view('livewire.results', [
            'recommendations' => $analyzer->recommendations($data, $correlationSuggestions, $crosstabSuggestions),
            'summary' => $data->questions->map(fn (Question $question) => $analyzer->questionSummary($data, $question)),
            'scales' => $data->scales->map(fn (Scale $scale) => $analyzer->scaleSummary($data, $scale)),
            'variables' => $variables,
            'crosstab' => $analyzer->crosstab($data, $variables, $this->rowVar, $this->colVar),
            'rankVariables' => $rankVariables,
            'correlation' => $analyzer->correlation($data, $rankVariables, $this->corX, $this->corY),
            'crosstabSuggestions' => $crosstabSuggestions,
            'correlationSuggestions' => $correlationSuggestions,
            'responses' => $data->responses->count(),
            'respondents' => $this->survey->respondents()->count(),
        ])->title('Hasil · '.$this->survey->name);
    }

    /**
     * Dipanggil dari tombol saran: isi kedua pilihan sekaligus.
     */
    public function pick(string $kind, string $first, string $second): void
    {
        if ($kind === 'correlation') {
            [$this->corX, $this->corY] = [$first, $second];
        } else {
            [$this->rowVar, $this->colVar] = [$first, $second];
        }
    }
}
