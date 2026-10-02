<?php

namespace App\Livewire;

use App\Livewire\Concerns\GuardsSurvey;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Tim survei: pemilik menambahkan akun lain supaya bisa menginput bersama. Peran
 * "entry" hanya bisa membuka layar Input; "manager" bisa membuka semua tab selain Tim.
 */
class TeamManager extends Component
{
    use GuardsSurvey;

    public const ABILITY = 'own';

    public Survey $survey;

    public string $email = '';

    public string $role = Survey::ROLE_ENTRY;

    public function add(): void
    {
        $this->resetErrorBag();
        $email = mb_strtolower(trim($this->email));

        if (! in_array($this->role, [Survey::ROLE_ENTRY, Survey::ROLE_MANAGER], true)) {
            throw ValidationException::withMessages(['role' => 'Pilih peran yang tersedia.']);
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'Belum ada akun dengan email itu. Minta orangnya membuat akun dulu lewat halaman Masuk, lalu tambahkan lagi di sini.',
            ]);
        }

        if ($user->id === $this->survey->user_id) {
            throw ValidationException::withMessages(['email' => 'Itu akun pemilik survei ini.']);
        }

        $this->survey->members()->syncWithoutDetaching([$user->id => ['role' => $this->role]]);
        $this->reset('email');
    }

    public function changeRole(int $userId, string $role): void
    {
        if (in_array($role, [Survey::ROLE_ENTRY, Survey::ROLE_MANAGER], true)) {
            $this->survey->members()->updateExistingPivot($userId, ['role' => $role]);
        }
    }

    public function remove(int $userId): void
    {
        $this->survey->members()->detach($userId);
    }

    public function render()
    {
        return view('livewire.team-manager', [
            'owner' => $this->survey->owner,
            'members' => $this->survey->members()->orderBy('name')->get(),
            'entered' => $this->survey->responses()->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id'),
        ])->title('Tim · '.$this->survey->name);
    }
}
