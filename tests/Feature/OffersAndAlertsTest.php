<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OffersAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    private function comprar(Product $p, float $preco, string $loja): void
    {
        $lista = ShoppingList::create(['name' => 'L']);
        $lista->addItem($p->name, 1, $p->unit, $p)->update(['checked' => true, 'unit_price' => $preco]);
        $this->post("/compras/listas/{$lista->id}/finalizar", ['store_name' => $loja, 'purchased_at' => today()->format('Y-m-d')])->assertSessionHasNoErrors();
    }

    public function test_oferta_manual_e_comparada_so_com_o_historico_da_familia(): void
    {
        $cafe = Product::factory()->create(['name' => 'Café', 'unit' => 'un']);
        $this->comprar($cafe, 18.00, 'Mercado A');
        $this->comprar($cafe, 20.00, 'Mercado B');

        $this->post('/ofertas', ['name' => 'Café 500 g', 'store_name' => 'Mercado C', 'price' => '24,90', 'unit' => 'un', 'product_id' => $cafe->id])
            ->assertRedirect('/ofertas');
        $this->post('/ofertas', ['name' => 'Café em promoção', 'store_name' => 'Mercado C', 'price' => '18,50', 'unit' => 'un', 'product_id' => $cafe->id]);
        $this->post('/ofertas', ['name' => 'Café a granel', 'store_name' => 'Mercado C', 'price' => '40', 'unit' => 'kg', 'product_id' => $cafe->id]);
        $this->post('/ofertas', ['name' => 'Sem preço', 'store_name' => 'Mercado C', 'price' => '0', 'unit' => 'un'])->assertSessionHasErrors('price');

        $this->get('/ofertas')->assertOk()
            ->assertSee('Não compensa: sua média é R$ 19,00 e o menor foi R$ 18,00.')
            ->assertSee('Perto da sua média (R$ 19,00).')->assertDontSee('Vale a pena')
            ->assertSee('Você ainda não registrou compras deste produto nesta unidade.');
        $this->assertSame(0, $this->family->owner->notifications()->count());

        $this->post('/ofertas', ['name' => 'Café', 'store_name' => 'Mercado D', 'price' => '17,99', 'unit' => 'un', 'product_id' => $cafe->id]);
        $this->assertSame(1, $this->family->owner->notifications()->count());
        $this->get('/')->assertOk()->assertSee('Ofertas que valem a pena')->assertSee('R$ 17,99');
    }

    public function test_ofertas_vencidas_saem_da_lista_e_podem_ir_para_a_lista_de_compras(): void
    {
        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'pct', 'quantity' => 0, 'min_quantity' => 1]);
        $velha = Offer::create(['name' => 'Feijão', 'price' => 7.99, 'unit' => 'un', 'valid_until' => today()->subDay()]);
        $nova = Offer::create(['name' => 'Arroz 5 kg', 'price' => 21.90, 'unit' => 'pct', 'valid_until' => today()->addDays(3), 'product_id' => $arroz->id]);

        $this->get('/ofertas')->assertOk()->assertSee('Arroz 5 kg')->assertSee('Você precisa')->assertDontSee('Feijão');
        $this->get('/ofertas?filtro=encerradas')->assertOk()->assertSee('Feijão')->assertSee('Encerrada em');

        $this->post("/ofertas/{$nova->id}/lista")->assertSessionHas('status');
        $item = ShoppingList::sole()->items()->sole();
        $this->assertSame($arroz->id, $item->product_id);
        $this->assertStringContainsString('Oferta R$ 21,90', $item->notes);

        $this->delete("/ofertas/{$velha->id}")->assertRedirect();
        $this->assertModelMissing($velha);
    }

    public function test_ofertas_de_outra_familia_nao_aparecem_nem_podem_ser_alteradas(): void
    {
        $outra = Family::factory()->create();
        $this->actingAs($outra->owner);
        $alheia = Offer::create(['name' => 'Oferta secreta', 'price' => 1, 'unit' => 'un']);
        $produtoAlheio = Product::factory()->create(['name' => 'Produto alheio']);

        $this->actingAs($this->family->owner);
        $minha = Offer::create(['name' => 'Minha oferta', 'price' => 2, 'unit' => 'un']);

        $this->get('/ofertas')->assertDontSee('Oferta secreta');
        $this->delete("/ofertas/{$alheia->id}")->assertNotFound();
        $this->patch("/ofertas/{$minha->id}", ['product_id' => $produtoAlheio->id]);
        $this->assertNull($minha->fresh()->product_id);
    }

    public function test_avisos_diarios_de_vencimento_e_estoque_sem_repetir(): void
    {
        $membro = User::factory()->create();
        $this->family->addMember($membro);
        $membro->forceFill(['current_family_id' => $this->family->id])->save();

        Product::factory()->create(['family_id' => $this->family->id, 'name' => 'Iogurte', 'quantity' => 2, 'expires_at' => today()->addDays(2)]);
        Product::factory()->create(['family_id' => $this->family->id, 'name' => 'Arroz', 'quantity' => 0, 'min_quantity' => 1]);
        $outra = Family::factory()->create();
        Product::factory()->create(['family_id' => $outra->id, 'name' => 'Produto de outra casa', 'quantity' => 0, 'min_quantity' => 2]);

        auth()->logout();
        $this->artisan('avisos:diarios')->assertSuccessful();
        $this->artisan('avisos:diarios')->assertSuccessful();

        $avisos = $this->family->owner->notifications()->get();
        $this->assertCount(2, $avisos);
        $this->assertCount(2, $membro->notifications()->get());
        $this->assertSame(['estoque', 'validade'], $avisos->pluck('data.tipo')->sort()->values()->all());
        $this->assertStringContainsString('Iogurte (vence em 2 dias)', $avisos->firstWhere('data.tipo', 'validade')->data['texto']);
        $this->assertStringNotContainsString('outra casa', $avisos->firstWhere('data.tipo', 'estoque')->data['texto']);

        $this->travelTo(Carbon::tomorrow()->addHours(8));
        $this->artisan('avisos:diarios');
        $this->assertCount(3, $this->family->owner->notifications()->get(), 'Vencimento repete no dia seguinte; estoque só depois de 3 dias.');
    }

    public function test_sino_mostra_avisos_nao_lidos_da_familia_atual(): void
    {
        Product::factory()->create(['family_id' => $this->family->id, 'name' => 'Leite', 'quantity' => 0, 'min_quantity' => 1]);
        $this->artisan('avisos:diarios');
        $dono = $this->family->owner->fresh();

        $this->actingAs($dono)->get('/')->assertOk()->assertSee('Avisos (1 não lidos)');
        $aviso = $dono->notifications()->sole();
        $this->get('/avisos')->assertOk()->assertSee('1 produto acabando')->assertSee('Leite');
        $this->get('/avisos/'.$aviso->id)->assertRedirect(route('compras'));
        $this->assertNotNull($aviso->fresh()->read_at);
        $this->get('/')->assertDontSee('não lidos');

        $intruso = User::factory()->create();
        $this->actingAs($intruso)->get('/avisos/'.$aviso->id)->assertRedirect();
        $this->assertSame(0, $intruso->notifications()->count());
    }

    public function test_produto_congelado_mostra_tempo_no_freezer(): void
    {
        $this->post('/despensa/produtos', [
            'name' => 'Carne moída', 'location' => 'freezer', 'unit' => 'kg', 'quantity' => '1',
            'frozen_at' => today()->subDays(10)->format('Y-m-d'),
        ])->assertSessionHasNoErrors();

        $this->get('/despensa/alimentacao')->assertOk()->assertSee('Carne moída')->assertSee('Congelado há 10 dias');
        $this->post('/despensa/produtos', ['name' => 'X', 'location' => 'freezer', 'unit' => 'kg', 'quantity' => '1', 'frozen_at' => today()->addDay()->format('Y-m-d')])
            ->assertSessionHasErrors('frozen_at');
    }
}
