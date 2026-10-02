<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Pembuatan akun pertama. Hanya bisa dibuka selama belum ada akun sama sekali; setelah
 * itu semua halaman meminta login.
 */
class Setup extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount()
    {
        if (User::count() > 0) {
            return $this->redirectRoute('login');
        }
    }

    public function create()
    {
        abort_if(User::count() > 0, 403);

        $this->validate(
            [
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255',
                'password' => 'required|string|min:8|confirmed',
            ],
            [
                'name' => 'Isi nama Anda.',
                'email' => 'Isi alamat email yang benar.',
                'password.min' => 'Kata sandi minimal 8 karakter.',
                'password.confirmed' => 'Ulangi kata sandi dengan sama persis.',
                'password' => 'Isi kata sandi.',
            ],
        );

        $user = User::create(['name' => trim($this->name), 'email' => mb_strtolower(trim($this->email)), 'password' => $this->password]);

        Auth::login($user, remember: true);
        session()->regenerate();

        return $this->redirectRoute('surveys.index');
    }

    public function render()
    {
        return view('livewire.auth.setup')->title('Buat akun');
    }
}
