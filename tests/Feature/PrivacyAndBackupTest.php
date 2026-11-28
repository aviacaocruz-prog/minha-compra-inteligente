<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyAndBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_termos_e_privacidade_sao_publicos_e_usam_o_contato_configurado(): void
    {
        config(['app.responsavel' => 'Fulano Ltda', 'app.contato' => 'privacidade@exemplo.com.br']);

        $this->get('/termos')->assertOk()->assertSee('Termos de uso')->assertSee('Fulano Ltda')->assertSee('nunca inventa preços');
        $this->get('/privacidade')->assertOk()->assertSee('Lei 13.709/2018')->assertSee('privacidade@exemplo.com.br')->assertSee('Anthropic');
        $this->get('/entrar')->assertSee(route('privacidade'));
    }

    public function test_responsavel_e_contato_vem_do_env(): void
    {
        $config = require base_path('config/app.php');
        $this->assertArrayHasKey('responsavel', $config);
        $this->assertArrayHasKey('contato', $config);
    }

    public function test_cadastro_registra_o_aceite_dos_termos(): void
    {
        $this->post('/cadastrar', [
            'name' => 'Ana', 'email' => 'ana@exemplo.com', 'password' => 'senha1234', 'password_confirmation' => 'senha1234',
        ])->assertSessionHasErrors('terms');

        $this->post('/cadastrar', [
            'name' => 'Ana', 'email' => 'ana@exemplo.com', 'password' => 'senha1234', 'password_confirmation' => 'senha1234', 'terms' => '1',
        ])->assertRedirect();

        $this->assertNotNull(User::where('email', 'ana@exemplo.com')->value('terms_accepted_at'));
    }

    public function test_backup_traz_so_os_dados_da_familia_atual(): void
    {
        $familia = Family::factory()->create(['name' => 'Casa da Ana']);
        $outra = Family::factory()->create();
        Product::factory()->create(['family_id' => $outra->id, 'name' => 'Produto de outra casa']);

        $this->actingAs($familia->owner);
        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'pct']);
        $lista = ShoppingList::create(['name' => 'Mercado']);
        $lista->addItem('Arroz', 1, 'pct', $arroz)->update(['checked' => true, 'unit_price' => 22.9]);
        $this->post("/compras/listas/{$lista->id}/finalizar", ['store_name' => 'Mercado Central', 'purchased_at' => today()->format('Y-m-d')]);

        $resposta = $this->get('/perfil/backup')->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="minha-compra-backup-', $resposta->headers->get('Content-Disposition'));

        $dados = json_decode($resposta->getContent(), true);
        $this->assertSame('Casa da Ana', $dados['familia']['nome']);
        $this->assertSame(['Arroz'], array_column($dados['produtos'], 'name'));
        $this->assertSame('22.90', $dados['compras'][0]['items'][0]['unit_price']);
        $this->assertArrayNotHasKey('password', $dados['usuario']);
        $this->assertStringNotContainsString('outra casa', $resposta->getContent());

        $csv = $this->get('/perfil/compras.csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".'Data;Estabelecimento;Item', $csv);
        $this->assertStringContainsString('"Mercado Central";Arroz;1,000;pct;22,90;22,90', $csv);

        $this->get('/perfil')->assertOk()->assertSee('Backup completo (JSON)');
    }
}
