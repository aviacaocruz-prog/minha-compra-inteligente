<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ShoppingTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    public function test_lista_inteligente_usa_estoque_minimo_sem_duplicar(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite', 'quantity' => 0, 'min_quantity' => 3]);
        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'kg', 'quantity' => 0, 'min_quantity' => 0.5]);
        Product::factory()->create(['name' => 'Feijão', 'quantity' => 1, 'min_quantity' => 4]);
        Product::factory()->create(['name' => 'Sal', 'quantity' => 3, 'min_quantity' => 1]);

        $this->post('/compras/listas/gerar')->assertRedirect();

        $lista = ShoppingList::first();
        $this->assertEqualsCanonicalizing(['Leite', 'Arroz'], $lista->items->pluck('name')->all());
        $this->assertSame('3.000', $lista->items->firstWhere('product_id', $leite->id)->quantity);
        $this->assertSame('0.500', $lista->items->firstWhere('product_id', $arroz->id)->quantity);

        // Gerar de novo não cria outra lista com os mesmos itens.
        $this->post('/compras/listas/gerar')->assertSessionHas('status', fn ($m) => str_contains($m, 'já tem tudo'));
        $this->assertSame(1, ShoppingList::count());
    }

    public function test_item_repetido_soma_quantidade_e_avisa(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite Integral', 'quantity' => 6, 'min_quantity' => 2]);
        $lista = ShoppingList::create(['name' => 'Semana']);

        $this->post("/compras/listas/{$lista->id}/itens", ['name' => 'leite integral', 'quantity' => '2'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'ainda tem 6'));
        $this->post("/compras/listas/{$lista->id}/itens", ['name' => 'Leite integral ', 'quantity' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'já estava na lista'));

        $this->assertSame(1, $lista->items()->count());
        $this->assertSame('3.000', $lista->items()->first()->quantity);
        $this->assertSame($leite->id, $lista->items()->first()->product_id);

        $outra = ShoppingList::create(['name' => 'Feira']);
        $this->post("/compras/listas/{$outra->id}/itens", ['name' => 'Leite Integral'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'também está na lista "Semana"'));
    }

    public function test_modo_compras_salva_item_e_devolve_total(): void
    {
        $lista = ShoppingList::create(['name' => 'Mercado']);
        $item = $lista->addItem('Café', 2);

        $this->get("/compras/listas/{$lista->id}/modo-compras")->assertOk()->assertSee('Modo compras');
        $this->assertSame(ShoppingList::SHOPPING, $lista->fresh()->status);

        $this->patchJson("/compras/listas/{$lista->id}/itens/{$item->id}", ['checked' => true, 'unit_price' => '18,49'])
            ->assertOk()
            ->assertJson(['item' => ['checked' => true, 'unit_price' => 18.49, 'line_total' => 36.98], 'total' => 36.98]);
    }

    public function test_finalizar_compra_atualiza_estoque_preco_e_despesa(): void
    {
        $cafe = Product::factory()->create(['name' => 'Café', 'quantity' => 0, 'min_quantity' => 1, 'last_price' => 20]);
        $lista = ShoppingList::create(['name' => 'Mercado']);
        $lista->addItem('Café', 2, 'un', $cafe)->update(['checked' => true, 'unit_price' => 18.5]);
        $lista->addItem('Pão', 6)->update(['checked' => true, 'unit_price' => 0.75]);
        $lista->addItem('Banana', 1);

        $this->post("/compras/listas/{$lista->id}/finalizar", ['store_name' => 'Assaí', 'store_type' => 'atacarejo'])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'R$ 41,50') && str_contains($m, 'Lista de compras'));

        $compra = Purchase::first();
        $this->assertSame('41.50', $compra->total);
        $this->assertSame('Assaí', $compra->store->name);
        $this->assertSame('atacarejo', $compra->store->type);
        $this->assertSame(2, $compra->items()->count());

        $cafe->refresh();
        $this->assertSame('2.000', $cafe->quantity);
        $this->assertSame('18.50', $cafe->last_price);
        $this->assertSame('compra', $cafe->movements()->first()->type);

        $this->assertSame(ShoppingList::DONE, $lista->fresh()->status);
        $pendente = ShoppingList::active()->first();
        $this->assertSame(['Banana'], $pendente->items->pluck('name')->all());

        // Painel mostra o gasto real e a economia frente ao preço anterior registrado em compra.
        $this->get('/')->assertSee('R$ 41,50')->assertSee('1 compra no mês');
    }

    public function test_economia_compara_com_compra_anterior(): void
    {
        $cafe = Product::factory()->create(['name' => 'Café']);

        foreach ([['2026-11-02', 20.00], ['2026-11-20', 18.50]] as [$data, $preco]) {
            $this->travelTo(Carbon::parse($data.' 10:00'));
            $lista = ShoppingList::create(['name' => 'L'.$data]);
            $lista->addItem('Café', 2, 'un', $cafe)->update(['checked' => true, 'unit_price' => $preco]);
            $this->post("/compras/listas/{$lista->id}/finalizar", ['purchased_at' => $data]);
        }

        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $this->get('/')->assertSee('R$ 3,00')->assertSee('Comparando 1 item');
    }

    public function test_nao_finaliza_sem_itens_marcados(): void
    {
        $lista = ShoppingList::create(['name' => 'Vazia']);
        $lista->addItem('Ovo', 12);

        $this->post("/compras/listas/{$lista->id}/finalizar")->assertSessionHasErrors('finish');
        $this->assertSame(0, Purchase::count());
    }

    public function test_familias_nao_mexem_em_listas_alheias(): void
    {
        $lista = ShoppingList::create(['name' => 'Da família A']);
        $item = $lista->addItem('Ovo', 12);
        $store = Store::create(['name' => 'Mercado A']);

        $this->actingAs(Family::factory()->create()->owner);

        $this->get("/compras/listas/{$lista->id}")->assertNotFound();
        $this->patchJson("/compras/listas/{$lista->id}/itens/{$item->id}", ['checked' => true])->assertNotFound();
        $this->post("/compras/listas/{$lista->id}/finalizar")->assertNotFound();
        $this->delete("/compras/estabelecimentos/{$store->id}")->assertNotFound();
        $this->get('/compras')->assertDontSee('Da família A');
    }

    public function test_item_de_outra_lista_nao_e_aceito(): void
    {
        $a = ShoppingList::create(['name' => 'A']);
        $b = ShoppingList::create(['name' => 'B']);
        $itemB = $b->addItem('Sal', 1);

        $this->patchJson("/compras/listas/{$a->id}/itens/{$itemB->id}", ['checked' => true])->assertNotFound();
    }

    public function test_telas_de_compras_abrem(): void
    {
        $lista = ShoppingList::create(['name' => 'Feira de sábado']);
        $lista->addItem('Tomate', 1, 'kg');

        $this->get('/compras')->assertOk()->assertSee('Feira de sábado');
        $this->get("/compras/listas/{$lista->id}")->assertOk()->assertSee('Tomate');
        $this->get('/compras/estabelecimentos')->assertOk();
        $this->post('/compras/estabelecimentos', ['name' => 'Sacolão', 'type' => 'sacolao'])->assertSessionHas('status');
        $this->post('/compras/estabelecimentos', ['name' => 'sacolão', 'type' => 'sacolao'])->assertSessionHasErrors('name');
    }

    public function test_modo_compras_acha_produto_pelo_codigo_de_barras(): void
    {
        $molho = Product::factory()->create(['name' => 'Molho de tomate', 'barcode' => '7896036090244', 'unit' => 'un', 'quantity' => 5, 'min_quantity' => 0, 'last_price' => 3.49]);
        $lista = ShoppingList::create(['name' => 'Mercado', 'status' => ShoppingList::SHOPPING]);
        $jaNaLista = $lista->addItem('Molho de tomate', 2, 'un', $molho);

        // Já está na lista: não duplica, destaca o item.
        $this->post("/compras/listas/{$lista->id}/codigo", ['codigo' => '7896036090244'])
            ->assertRedirect(route('compras.listas.modo', $lista).'#item-'.$jaNaLista->id)
            ->assertSessionHas('destaque', $jaNaLista->id);
        $this->assertSame(1, $lista->items()->count());

        // Não está: entra com quantidade 1 e mostra o último preço pago.
        $jaNaLista->delete();
        $this->post("/compras/listas/{$lista->id}/codigo", ['codigo' => '7896036090244'])->assertSessionHas('destaque');
        $item = $lista->items()->sole();
        $this->assertSame($molho->id, $item->product_id);
        $this->assertEquals(1, (float) $item->quantity);
        $this->get(route('compras.listas.modo', $lista))->assertSee('Última vez: R$ 3,49')->assertSee('data-destaque', false);

        // Código desconhecido: avisa e oferece cadastrar.
        $this->post("/compras/listas/{$lista->id}/codigo", ['codigo' => '7890000000000'])
            ->assertSessionHas('erro_codigo', fn ($m) => str_contains($m, '7890000000000'));
        $this->get(route('compras.listas.modo', $lista))->assertSee('Cadastrar produto');
    }
}
