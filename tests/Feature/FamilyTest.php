<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    public function test_cria_familia_e_vira_administrador(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/familia', ['name' => 'Família Souza'])->assertRedirect('/');

        $family = Family::firstWhere('name', 'Família Souza');
        $this->assertSame($user->id, $family->owner_id);
        $this->assertTrue($family->hasMember($user));
        $this->assertSame($family->id, $user->fresh()->current_family_id);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', $family->invite_code);
    }

    public function test_entra_na_familia_pelo_codigo(): void
    {
        $family = Family::factory()->create();
        $convidado = User::factory()->create();

        $this->actingAs($convidado)
            ->post('/familia/entrar', ['code' => strtolower($family->invite_code)])
            ->assertRedirect('/');

        $this->assertTrue($family->hasMember($convidado));
        $this->assertSame($family->id, $convidado->fresh()->current_family_id);
    }

    public function test_codigo_invalido_mostra_erro(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/familia/nova')
            ->post('/familia/entrar', ['code' => 'NAOEXISTE'])
            ->assertRedirect('/familia/nova')
            ->assertSessionHasErrors('code');
    }

    public function test_link_de_convite_leva_ao_login_e_depois_ao_convite(): void
    {
        $family = Family::factory()->create();
        $link = '/convite/'.$family->invite_code;

        $this->get($link)->assertRedirect('/entrar');

        $convidado = User::factory()->create(['password' => 'senha1234']);
        $this->post('/entrar', ['email' => $convidado->email, 'password' => 'senha1234'])->assertRedirect($link);

        $this->get($link)->assertOk()->assertSee($family->name);
        $this->post($link)->assertRedirect('/');
        $this->assertTrue($family->hasMember($convidado));
    }

    public function test_novo_codigo_invalida_o_anterior(): void
    {
        $family = Family::factory()->create();
        $antigo = $family->invite_code;

        $this->actingAs($family->owner)->post('/familia/convite/novo')->assertSessionHas('status');

        $this->assertNotSame($antigo, $family->fresh()->invite_code);
        $this->actingAs(User::factory()->create())
            ->post('/familia/entrar', ['code' => $antigo])
            ->assertSessionHasErrors('code');
    }

    public function test_so_o_administrador_altera_e_remove_membros(): void
    {
        $family = Family::factory()->create();
        $membro = User::factory()->create();
        $family->addMember($membro);
        $membro->switchFamily($family);

        $this->actingAs($membro)->patch('/familia', ['name' => 'Hackeada'])->assertForbidden();
        $this->actingAs($membro)->post('/familia/convite/novo')->assertForbidden();
        $this->actingAs($membro)->delete('/familia/membros/'.$family->owner_id)->assertForbidden();

        $this->actingAs($family->owner)->delete('/familia/membros/'.$membro->id)->assertSessionHas('status');
        $this->assertFalse($family->hasMember($membro));
        $this->assertNull($membro->fresh()->current_family_id);
    }

    public function test_orcamento_aceita_formato_brasileiro(): void
    {
        $family = Family::factory()->create();

        $this->actingAs($family->owner)
            ->patch('/familia', ['name' => 'Casa', 'monthly_budget' => 'R$ 1.500,90'])
            ->assertSessionHas('status');

        $this->assertSame('1500.90', $family->fresh()->monthly_budget);
        $this->actingAs($family->owner)->get('/')->assertSee('R$ 1.500,90');
    }

    public function test_nao_troca_para_familia_alheia(): void
    {
        $minha = Family::factory()->create();
        $alheia = Family::factory()->create();

        $this->actingAs($minha->owner)->post('/familia/trocar/'.$alheia->id)->assertForbidden();
        $this->assertSame($minha->id, $minha->owner->fresh()->current_family_id);
    }

    public function test_membro_pode_sair_mas_dono_nao(): void
    {
        $family = Family::factory()->create();
        $membro = User::factory()->create();
        $family->addMember($membro);
        $membro->switchFamily($family);

        $this->actingAs($family->owner)->post('/familia/sair')->assertSessionHasErrors('family');
        $this->actingAs($membro)->post('/familia/sair')->assertRedirect('/');
        $this->assertFalse($family->hasMember($membro));
    }

    public function test_membro_removido_perde_acesso_imediatamente(): void
    {
        $family = Family::factory()->create();
        $membro = User::factory()->create();
        $family->addMember($membro);
        $membro->switchFamily($family);

        // Remoção direta (ex.: por outro caminho) sem limpar current_family_id.
        $family->members()->detach($membro->id);

        $this->actingAs($membro->fresh())->get('/')->assertRedirect('/familia/nova');
    }
}
