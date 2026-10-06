<?php

namespace App\Livewire;

use App\Analysis\Analyzer;
use App\Analysis\SurveyData;
use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Hypothesis;
use App\Models\Question;
use App\Models\Scale;
use App\Models\Survey;
use Illuminate\Validation\ValidationException;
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

    public string $hypothesisStatement = '';

    public string $hypothesisTest = Hypothesis::TEST_SPEARMAN;

    public string $hypothesisX = '';

    public string $hypothesisY = '';

    public function addHypothesis(): void
    {
        $this->resetErrorBag();

        $data = new SurveyData($this->survey);
        $analyzer = new Analyzer;
        $variables = $this->hypothesisTest === Hypothesis::TEST_CHI_SQUARE
            ? $analyzer->crosstabVariables($data)
            : $analyzer->rankVariables($data);

        if (! in_array($this->hypothesisTest, [Hypothesis::TEST_SPEARMAN, Hypothesis::TEST_PEARSON, Hypothesis::TEST_CHI_SQUARE], true)) {
            throw ValidationException::withMessages(['hypothesisTest' => 'Pilih uji yang tersedia.']);
        }

        if (! $variables->has($this->hypothesisX) || ! $variables->has($this->hypothesisY) || $this->hypothesisX === $this->hypothesisY) {
            throw ValidationException::withMessages(['hypothesisX' => 'Pilih dua variabel yang berbeda.']);
        }

        $statement = trim($this->hypothesisStatement) !== ''
            ? trim($this->hypothesisStatement)
            : 'Terdapat hubungan '.$this->plain($variables[$this->hypothesisX]['label']).' dengan '.$this->plain($variables[$this->hypothesisY]['label']);

        $this->survey->hypotheses()->create([
            'position' => (int) $this->survey->hypotheses()->max('position') + 1,
            'statement' => mb_substr($statement, 0, 1000),
            'test' => $this->hypothesisTest,
            'x' => $this->hypothesisX,
            'y' => $this->hypothesisY,
        ]);

        $this->reset('hypothesisStatement', 'hypothesisX', 'hypothesisY');
    }

    public function deleteHypothesis(int $hypothesisId): void
    {
        $this->survey->hypotheses()->whereKey($hypothesisId)->delete();
    }

    /**
     * "Kategori Health Literacy" -> "health literacy", untuk kalimat hipotesis bawaan.
     */
    private function plain(string $label): string
    {
        return mb_strtolower(preg_replace('/^(\d+\.\s*|Kategori\s+|Skor total\s+)/u', '', $label));
    }

    public function render()
    {
        $data = new SurveyData($this->survey);
        $analyzer = new Analyzer;
        $variables = $analyzer->crosstabVariables($data);
        $rankVariables = $analyzer->rankVariables($data);
        $crosstabSuggestions = $analyzer->suggestCrosstabs($data, $variables);
        $correlationSuggestions = $analyzer->suggestCorrelations($data, $rankVariables);

        $hypothesisVariables = $this->hypothesisTest === Hypothesis::TEST_CHI_SQUARE ? $variables : $rankVariables;

        return view('livewire.results', [
            'hypotheses' => $this->survey->hypotheses()->get()->map(fn (Hypothesis $hypothesis) => $analyzer->hypothesis($data, $hypothesis, $rankVariables, $variables)),
            'hypothesisVariables' => $hypothesisVariables,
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
