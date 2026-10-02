<?php

namespace App\Livewire\Auth;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Pendaftaran akun. Tiap akun hanya melihat survei miliknya dan yang dibagikan kepadanya.
 */
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function create()
    {
        $this->email = mb_strtolower(trim($this->email));

        $this->validate(
            [
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => 'required|string|min:8|confirmed',
            ],
            [
                'name' => 'Isi nama Anda.',
                'email.unique' => 'Email ini sudah punya akun. Silakan masuk.',
                'email' => 'Isi alamat email yang benar.',
                'password.min' => 'Kata sandi minimal 8 karakter.',
                'password.confirmed' => 'Ulangi kata sandi dengan sama persis.',
                'password' => 'Isi kata sandi.',
            ],
        );

        $user = DB::transaction(function () {
            $first = User::count() === 0;
            $user = User::create(['name' => trim($this->name), 'email' => $this->email, 'password' => $this->password]);

            // Survei yang dibuat sebelum ada akun menjadi milik akun pertama.
            if ($first) {
                Survey::whereNull('user_id')->update(['user_id' => $user->id]);
            }

            return $user;
        });

        Auth::login($user, remember: true);
        session()->regenerate();

        return $this->redirectRoute('surveys.index');
    }

    public function render()
    {
        return view('livewire.auth.register', ['first' => User::count() === 0])->title('Buat akun');
    }
}
