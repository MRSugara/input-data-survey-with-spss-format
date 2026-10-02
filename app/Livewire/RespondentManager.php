<?php

namespace App\Livewire;

use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Answer;
use App\Models\Respondent;
use App\Models\RespondentField;
use App\Models\Survey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class RespondentManager extends Component
{
    use GuardsSurvey, WithPagination;

    public const ABILITY = 'manage';

    /** Judul kolom yang dikenali sebagai nama, kode, dan nomor urut saat menempel tabel berjudul. */
    private const NAME_HEADERS = ['nama', 'nama pasien', 'nama responden', 'nama lengkap', 'name'];

    private const CODE_HEADERS = ['kode', 'no rm', 'norm', 'nomor rm', 'no rekam medis', 'nomor rekam medis', 'id', 'nim', 'nik', 'nip'];

    private const NUMBER_HEADERS = ['no', 'nomor', 'no urut'];

    public Survey $survey;

    public string $bulkText = '';

    #[Url]
    public string $search = '';

    public ?string $notice = null;

    public string $newField = '';

    public ?int $editingId = null;

    public string $editCode = '';

    public string $editName = '';

    /** @var array<int, string> isi kolom tambahan responden yang sedang diubah, per id kolom */
    public array $editExtra = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Tempelan dari Excel, satu responden per baris.
     *
     * Kalau baris pertama adalah judul kolom (ada kolom "Nama"), tiap kolom dipetakan lewat
     * judulnya: kolom yang belum dikenal otomatis menjadi kolom tambahan baru, dan responden
     * yang sudah ada dilengkapi alih-alih diduplikasi. Tanpa judul, urutannya: nama saja,
     * atau kode lalu nama, lalu kolom tambahan menurut urutannya.
     */
    public function import(): void
    {
        $this->resetErrorBag();

        $lines = array_values(array_filter(
            array_map(fn ($line) => array_map('trim', explode("\t", $line)), preg_split('/\R/u', $this->bulkText)),
            fn (array $cells) => implode('', $cells) !== '',
        ));

        if ($lines === []) {
            throw ValidationException::withMessages(['bulkText' => 'Belum ada nama yang bisa dibaca.']);
        }

        $result = DB::transaction(function () use ($lines) {
            $created = [];
            $columns = $this->columnsFromHeader($lines[0], $created);

            if ($columns) {
                array_shift($lines);
            }

            return $this->upsert($lines, $columns) + ['fields' => $created];
        });

        if ($result['added'] + $result['updated'] + $result['unchanged'] === 0) {
            throw ValidationException::withMessages(['bulkText' => 'Belum ada nama yang bisa dibaca.']);
        }

        $this->bulkText = '';
        $this->notice = collect([
            $result['added'] ? "{$result['added']} responden ditambahkan" : null,
            $result['updated'] ? "{$result['updated']} responden dilengkapi" : null,
            $result['unchanged'] ? "{$result['unchanged']} sudah ada dan tidak berubah" : null,
            $result['fields'] ? 'kolom baru: '.implode(', ', $result['fields']) : null,
        ])->filter()->implode(', ').'.';
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<int, string>  $created  nama kolom tambahan yang baru dibuat
     * @return array<int, string|null>|null peran tiap kolom, atau null kalau baris ini bukan judul
     */
    private function columnsFromHeader(array $cells, array &$created): ?array
    {
        $normalized = array_map(fn ($cell) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($cell))), $cells);

        if (array_intersect($normalized, self::NAME_HEADERS) === []) {
            return null;
        }

        $fields = $this->survey->respondentFields()->get()->keyBy(fn (RespondentField $field) => mb_strtolower($field->name));
        $columns = [];

        foreach ($normalized as $i => $header) {
            $columns[] = match (true) {
                $header === '' || in_array($header, self::NUMBER_HEADERS, true) => null,
                in_array($header, self::NAME_HEADERS, true) && ! in_array('name', $columns, true) => 'name',
                in_array($header, self::CODE_HEADERS, true) && ! in_array('code', $columns, true) => 'code',
                default => 'field:'.($fields[mb_strtolower($cells[$i])] ??= $this->createField($cells[$i], $created))->id,
            };
        }

        return $columns;
    }

    /**
     * @param  array<int, string>  $created
     */
    private function createField(string $name, array &$created): RespondentField
    {
        $created[] = $name;

        return $this->survey->respondentFields()->create([
            'name' => $name,
            'position' => (int) $this->survey->respondentFields()->max('position') + 1,
        ]);
    }

    /**
     * @param  array<int, array<int, string>>  $lines
     * @param  array<int, string|null>|null  $header  peran tiap kolom dari baris judul, kalau ada
     * @return array{added: int, updated: int, unchanged: int}
     */
    private function upsert(array $lines, ?array $header): array
    {
        $existing = $this->survey->respondents()->get()->groupBy(fn (Respondent $r) => mb_strtolower($r->name));
        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0];
        $fieldRoles = $this->survey->respondentFields()->pluck('id')->map(fn ($id) => "field:{$id}")->all();

        foreach ($lines as $cells) {
            $code = null;
            $name = '';
            $extra = [];

            // Tanpa judul, tiap baris dibaca sendiri: satu sel = nama, lebih = kode, nama, kolom tambahan.
            $columns = $header ?? (count($cells) > 1 ? ['code', 'name', ...$fieldRoles] : ['name']);

            foreach ($columns as $i => $role) {
                $value = $cells[$i] ?? '';

                match (true) {
                    $role === 'name' => $name = $value,
                    $role === 'code' => $code = $value === '' ? null : $value,
                    $role !== null && $value !== '' => $extra[substr($role, 6)] = $value,
                    default => null,
                };
            }

            if ($name === '') {
                continue;
            }

            // Dicocokkan lewat nama; kode ikut dibandingkan hanya kalau baris ini membawa kode.
            $match = $existing->get(mb_strtolower($name), collect())
                ->first(fn (Respondent $r) => $code === null || (string) $r->code === $code);

            if (! $match) {
                $respondent = $this->survey->respondents()->create(['code' => $code, 'name' => $name, 'extra' => $extra ?: null]);
                $existing[mb_strtolower($name)] = $existing->get(mb_strtolower($name), collect())->push($respondent);
                $counts['added']++;

                continue;
            }

            $merged = $extra + ($match->extra ?? []);

            if ($merged == ($match->extra ?? [])) {
                $counts['unchanged']++;
            } else {
                $match->update(['extra' => $merged]);
                $counts['updated']++;
            }
        }

        return $counts;
    }

    public function addField(): void
    {
        $this->resetErrorBag();
        $name = trim($this->newField);

        if ($name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['newField' => 'Isi nama kolom, maksimal 255 karakter.']);
        }

        if ($this->survey->respondentFields()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['newField' => 'Kolom dengan nama itu sudah ada.']);
        }

        $created = [];
        $this->createField($name, $created);
        $this->newField = '';
    }

    public function renameField(int $fieldId, string $name): void
    {
        $name = trim($name);

        if ($name !== '' && mb_strlen($name) <= 255) {
            $this->survey->respondentFields()->findOrFail($fieldId)->update(['name' => $name]);
        }
    }

    public function deleteField(int $fieldId): void
    {
        $field = $this->survey->respondentFields()->findOrFail($fieldId);

        DB::transaction(function () use ($field) {
            $this->survey->respondents()->whereNotNull('extra')->get()->each(function (Respondent $respondent) use ($field) {
                $extra = $respondent->extra;
                unset($extra[$field->id]);
                $respondent->update(['extra' => $extra ?: null]);
            });

            $field->delete();
        });

        unset($this->editExtra[$fieldId]);
    }

    public function edit(int $respondentId): void
    {
        $respondent = $this->survey->respondents()->findOrFail($respondentId);

        $this->resetErrorBag();
        $this->editingId = $respondent->id;
        $this->editCode = (string) $respondent->code;
        $this->editName = $respondent->name;
        $this->editExtra = $this->survey->respondentFields()->pluck('id')
            ->mapWithKeys(fn ($id) => [$id => (string) ($respondent->extra[$id] ?? '')])
            ->all();
    }

    public function saveRespondent(): void
    {
        $respondent = $this->survey->respondents()->findOrFail($this->editingId);
        $name = trim($this->editName);

        if ($name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['editName' => 'Nama wajib diisi, maksimal 255 karakter.']);
        }

        $fieldIds = $this->survey->respondentFields()->pluck('id');
        $extra = collect($this->editExtra)
            ->only($fieldIds)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->all();

        $respondent->update([
            'code' => trim($this->editCode) === '' ? null : trim($this->editCode),
            'name' => $name,
            'extra' => $extra ?: null,
        ]);

        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editCode', 'editName', 'editExtra');
        $this->resetErrorBag();
    }

    public function delete(int $respondentId): void
    {
        $respondent = $this->survey->respondents()->findOrFail($respondentId);

        DB::transaction(function () use ($respondent) {
            Answer::whereIn('response_id', $respondent->response()->select('id'))->delete();
            $respondent->delete();
        });
    }

    public function clearResponse(int $respondentId): void
    {
        $respondent = $this->survey->respondents()->findOrFail($respondentId);

        DB::transaction(function () use ($respondent) {
            Answer::whereIn('response_id', $respondent->response()->select('id'))->delete();
            $respondent->response()->delete();
        });
    }

    public function render()
    {
        $respondents = $this->survey->respondents()
            ->with('response.enteredBy')
            ->when($this->search !== '', function ($query) {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('extra', 'like', $term));
            })
            ->paginate(50);

        return view('livewire.respondent-manager', [
            'respondents' => $respondents,
            'fields' => $this->fields(),
            'total' => $this->survey->respondents()->count(),
            'done' => $this->survey->responses()->count(),
        ])->title('Responden · '.$this->survey->name);
    }

    /**
     * @return Collection<int, RespondentField>
     */
    private function fields(): Collection
    {
        return $this->survey->respondentFields()->get();
    }
}
