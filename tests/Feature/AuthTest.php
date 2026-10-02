<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Setup;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_survey_page_requires_login(): void
    {
        $survey = Survey::create(['name' => 'S']);

        $this->get(route('surveys.index'))->assertRedirect(route('login'));

        foreach (['questions', 'scales', 'respondents', 'entry', 'results', 'export', 'report'] as $page) {
            $this->get(route('surveys.'.$page, $survey))->assertRedirect(route('login'));
        }

        $this->get(route('surveys.spss', [$survey, 'sav']))->assertRedirect(route('login'));
    }

    public function test_first_account_is_created_once_then_setup_closes(): void
    {
        // Tanpa akun, halaman masuk mengarah ke pembuatan akun pertama.
        $this->get(route('login'))->assertRedirect(route('setup'));

        Livewire::test(Setup::class)
            ->set('name', 'Sela')->set('email', 'Sela@Example.com')->set('password', 'pendek')->set('password_confirmation', 'pendek')
            ->call('create')->assertHasErrors('password');
        $this->assertSame(0, User::count());

        Livewire::test(Setup::class)
            ->set('name', 'Sela')->set('email', 'Sela@Example.com')->set('password', 'rahasia-panjang')->set('password_confirmation', 'rahasia-panjang')
            ->call('create')->assertHasNoErrors()->assertRedirect(route('surveys.index'));

        $this->assertAuthenticated();
        $this->assertSame('sela@example.com', User::first()->email);
        $this->assertNotSame('rahasia-panjang', User::first()->password);

        // Sudah ada akun: pembuatan akun tertutup, baik lewat halaman maupun lewat aksi langsung.
        auth()->logout();
        $this->get(route('setup'))->assertRedirect(route('login'));
        Livewire::test(Setup::class)->assertRedirect(route('login'));
        $this->assertSame(1, User::count());
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'sela@example.com', 'password' => 'rahasia-panjang']);

        Livewire::test(Login::class)->set('email', 'sela@example.com')->set('password', 'salah')->call('login')->assertHasErrors('email');
        $this->assertGuest();

        Livewire::test(Login::class)->set('email', 'sela@example.com')->set('password', 'rahasia-panjang')->call('login')
            ->assertHasNoErrors()->assertRedirect(route('surveys.index'));
        $this->assertAuthenticatedAs($user);

        $this->get(route('surveys.index'))->assertOk()->assertSee('Keluar');
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_repeated_wrong_passwords_are_throttled(): void
    {
        User::factory()->create(['email' => 'sela@example.com', 'password' => 'rahasia-panjang']);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)->set('email', 'sela@example.com')->set('password', 'salah')->call('login');
        }

        Livewire::test(Login::class)->set('email', 'sela@example.com')->set('password', 'rahasia-panjang')->call('login')
            ->assertHasErrors('email')->assertSee('Terlalu banyak percobaan');
        $this->assertGuest();
    }
}
