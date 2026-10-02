<?php

namespace App\Livewire;

use App\Models\Answer;
use App\Models\Survey;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;

class SurveyIndex extends Component
{
    #[Validate('required|string|max:255', message: 'Nama survei wajib diisi, maksimal 255 karakter.')]
    public string $name = '';

    public function create()
    {
        $this->validate();

        $survey = Survey::create(['name' => trim($this->name)]);

        return $this->redirectRoute('surveys.questions', $survey);
    }

    public function rename(int $surveyId, string $name): void
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 255) {
            $this->addError("rename.{$surveyId}", 'Nama survei wajib diisi, maksimal 255 karakter.');

            return;
        }

        $this->owned($surveyId)->update(['name' => $name]);
        $this->resetErrorBag("rename.{$surveyId}");
    }

    public function delete(int $surveyId): void
    {
        $survey = $this->owned($surveyId);

        DB::transaction(function () use ($survey) {
            Answer::whereIn('response_id', $survey->responses()->select('id'))->delete();
            $survey->delete();
        });
    }

    /**
     * Mengganti nama dan menghapus hanya untuk pemilik.
     */
    private function owned(int $surveyId): Survey
    {
        return Survey::where('user_id', auth()->id())->findOrFail($surveyId);
    }

    public function render()
    {
        return view('livewire.survey-index', [
            'surveys' => Survey::visibleTo(auth()->user())
                ->with(['owner', 'members' => fn ($members) => $members->where('users.id', auth()->id())])
                ->withCount(['questions', 'respondents', 'responses'])
                ->latest()
                ->get(),
        ])->title('Survei');
    }
}
