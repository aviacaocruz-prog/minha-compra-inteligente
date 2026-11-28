<?php

namespace Tests\Feature;

use App\Models\Family;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_e_telas_principais_abrem(): void
    {
        $family = Family::factory()->create(['name' => 'Família Teste']);
        $this->actingAs($family->owner);

        foreach (['/' => 'Olá', '/despensa' => 'Despensa', '/compras' => 'Compras', '/ofertas' => 'Ofertas', '/perfil' => 'Perfil'] as $url => $texto) {
            $this->get($url)
                ->assertOk()
                ->assertSee($texto)
                ->assertSee('Família Teste')
                ->assertSee('manifest.webmanifest', false);
        }
    }

    public function test_painel_nao_inventa_valores(): void
    {
        $family = Family::factory()->create();

        $this->actingAs($family->owner)->get('/')
            ->assertSee('R$ 0,00')
            ->assertSee('Nenhuma compra registrada ainda.')
            ->assertSee('Definir orçamento mensal');
    }

    public function test_perfil_mostra_convite(): void
    {
        $family = Family::factory()->create();

        $this->actingAs($family->owner)->get('/perfil')
            ->assertSee($family->invite_code)
            ->assertSee(route('convite.ver', $family->invite_code));
    }

    public function test_pagina_offline_e_arquivos_do_pwa(): void
    {
        $this->get('/offline')->assertOk()->assertSee('sem internet');

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('pt-BR', $manifest['lang']);
        foreach ($manifest['icons'] as $icone) {
            $this->assertFileExists(public_path(ltrim($icone['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
    }

    public function test_alterar_senha_exige_senha_atual(): void
    {
        $family = Family::factory()->create();
        $family->owner->update(['password' => 'senha1234']);

        $this->actingAs($family->owner)->put('/perfil/senha', [
            'current_password' => 'errada',
            'password' => 'nova12345',
            'password_confirmation' => 'nova12345',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($family->owner)->put('/perfil/senha', [
            'current_password' => 'senha1234',
            'password' => 'nova12345',
            'password_confirmation' => 'nova12345',
        ])->assertSessionHas('status');
    }

    public function test_excluir_conta_apaga_familias_administradas(): void
    {
        $family = Family::factory()->create();
        $family->owner->update(['password' => 'senha1234']);

        $this->actingAs($family->owner)->delete('/perfil', ['password' => 'senha1234'])->assertRedirect('/entrar');

        $this->assertGuest();
        $this->assertModelMissing($family);
    }
}
