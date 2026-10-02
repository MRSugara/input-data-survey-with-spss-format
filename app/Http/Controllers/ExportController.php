<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Models\Survey;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    /**
     * Satu baris per responden yang sudah diinput. Soal yang punya jawaban Lainnya
     * mendapat kolom tambahan berisi teksnya, supaya kolom pilihan tetap bisa dihitung.
     * Soal multi-jawaban dipecah menjadi satu kolom 1/0 per opsi.
     */
    public function __invoke(Survey $survey): BinaryFileResponse
    {
        $questions = $survey->questions()->with('options')->get();
        $path = tempnam(sys_get_temp_dir(), 'ekspor').'.xlsx';

        $fields = $survey->respondentFields()->get();
        $header = ['No', 'Kode', 'Nama', ...$fields->pluck('name')];

        foreach ($questions as $question) {
            if (! $question->isChoice()) {
                $header[] = "{$question->position}. {$question->text}";

                continue;
            }

            if ($question->multiple) {
                foreach ($question->options as $option) {
                    $header[] = "{$question->position}. {$question->text}: {$option->label}";
                }

                if ($question->has_other) {
                    $header[] = "{$question->position}. {$question->text}: Lainnya";
                }
            } else {
                $header[] = "{$question->position}. {$question->text}";
            }

            if ($question->has_other) {
                $header[] = "{$question->position}. Lainnya (isian)";
            }
        }

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValuesWithStyle($header, (new Style)->withFontBold(true)));

        $number = 0;

        $survey->responses()
            ->with(['respondent', 'answers'])
            ->join('respondents', 'respondents.id', '=', 'responses.respondent_id')
            ->orderBy('respondents.name')
            ->select('responses.*')
            ->chunk(500, function ($responses) use ($questions, $fields, $writer, &$number) {
                foreach ($responses as $response) {
                    $answers = $response->answers->groupBy('question_id');
                    $row = [++$number, (string) $response->respondent->code, $response->respondent->name];

                    foreach ($fields as $field) {
                        $row[] = (string) ($response->respondent->extra[$field->id] ?? '');
                    }

                    foreach ($questions as $question) {
                        $given = $answers->get($question->id, collect());

                        if (! $question->isChoice()) {
                            $value = (string) $given->first()?->value;
                            $row[] = $question->type === Question::TYPE_NUMBER && is_numeric($value) ? $value + 0 : $value;

                            continue;
                        }
                        $other = $given->firstWhere('is_other', true);
                        $chosen = $given->pluck('option_id')->filter();
                        $blank = $chosen->isEmpty() && ! $other;

                        if ($question->multiple) {
                            foreach ($question->options as $option) {
                                $row[] = $blank ? '' : (int) $chosen->contains($option->id);
                            }

                            if ($question->has_other) {
                                $row[] = $blank ? '' : (int) (bool) $other;
                            }
                        } else {
                            $row[] = match (true) {
                                $blank => '',
                                (bool) $other => 'Lainnya',
                                default => (string) $question->options->firstWhere('id', $chosen->first())?->label,
                            };
                        }

                        if ($question->has_other) {
                            $row[] = (string) $other?->other_text;
                        }
                    }

                    $writer->addRow(Row::fromValues($row));
                }
            });

        $writer->close();

        return response()
            ->download($path, Str::slug($survey->name).'-'.now()->format('Ymd-His').'.xlsx')
            ->deleteFileAfterSend();
    }
}
