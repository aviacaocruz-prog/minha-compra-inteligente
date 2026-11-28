<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_telas_de_entrada_e_cadastro_abrem(): void
    {
        $this->get('/entrar')->assertOk()->assertSee('Entrar');
        $this->get('/cadastrar')->assertOk()->assertSee('Criar conta');
        $this->get('/esqueci-senha')->assertOk();
    }

    public function test_visitante_e_mandado_para_o_login(): void
    {
        $this->get('/')->assertRedirect('/entrar');
        $this->get('/despensa')->assertRedirect('/entrar');
    }

    public function test_cadastro_cria_conta_e_pede_familia(): void
    {
        $this->post('/cadastrar', [
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
            'password' => 'senha1234',
            'password_confirmation' => 'senha1234',
            'terms' => '1',
        ])->assertRedirect('/');

        $this->assertAuthenticated();
        $this->get('/')->assertRedirect('/familia/nova');
    }

    public function test_cadastro_exige_senha_forte_e_termos(): void
    {
        $this->post('/cadastrar', [
            'name' => 'Maria',
            'email' => 'maria@example.com',
            'password' => 'abc',
            'password_confirmation' => 'abc',
        ])->assertSessionHasErrors(['password', 'terms']);

        $this->assertGuest();
    }

    public function test_login_e_logout(): void
    {
        $user = User::factory()->create(['password' => 'senha1234']);

        $this->post('/entrar', ['email' => $user->email, 'password' => 'senha1234'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/sair')->assertRedirect('/entrar');
        $this->assertGuest();
    }

    public function test_login_bloqueia_apos_varias_tentativas(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/entrar', ['email' => $user->email, 'password' => 'errada'])
                ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        }

        // Mesmo com a senha certa, a conta fica bloqueada por um tempo.
        $this->post('/entrar', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Muitas tentativas', session('errors')->getBag('default')->first('email'));
        $this->assertGuest();
    }

    public function test_recuperacao_de_senha(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/esqueci-senha', ['email' => $user->email])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->post('/redefinir-senha', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'novasenha99',
                'password_confirmation' => 'novasenha99',
            ])->assertRedirect('/entrar');

            return true;
        });

        $this->post('/entrar', ['email' => $user->email, 'password' => 'novasenha99'])->assertRedirect('/');
    }

    public function test_recuperacao_nao_revela_se_email_existe(): void
    {
        $this->post('/esqueci-senha', ['email' => 'ninguem@example.com'])
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();
    }
}
