<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function mount()
    {
        // Belum ada akun sama sekali: arahkan ke pembuatan akun pertama.
        if (User::count() === 0) {
            return $this->redirectRoute('register');
        }
    }

    public function login()
    {
        $this->validate(
            ['email' => 'required|email', 'password' => 'required'],
            ['email' => 'Isi alamat email yang benar.', 'password' => 'Isi kata sandi.'],
        );

        $key = 'masuk:'.mb_strtolower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], remember: true)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return $this->redirectIntended(route('surveys.index'));
    }

    public function render()
    {
        return view('livewire.auth.login')->title('Masuk');
    }
}
