<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SacolaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(Family::factory()->create()->owner);
    }

    public function test_hortifruti_vai_para_a_lista_do_sacolao_separada(): void
    {
        $tomate = Product::factory()->create(['name' => 'Tomate', 'location' => 'hortifruti', 'unit' => 'kg', 'quantity' => 0.2, 'min_quantity' => 1]);
        $arroz = Product::factory()->create(['name' => 'Arroz', 'location' => 'despensa', 'unit' => 'pct', 'quantity' => 0, 'min_quantity' => 1]);

        $sacolao = ShoppingList::ofKind('sacolao')->sole();
        $mercado = ShoppingList::ofKind('mercado')->sole();
        $this->assertSame('Lista do sacolão', $sacolao->name);
        $this->assertSame([$tomate->id], $sacolao->items()->pluck('product_id')->all());
        $this->assertSame([$arroz->id], $mercado->items()->pluck('product_id')->all());

        // Criar lista do sacolão com uma já aberta só abre a existente.
        $this->post('/compras/listas', ['kind' => 'sacolao'])->assertRedirect(route('compras.listas.show', $sacolao));
        $this->get('/compras')->assertOk()->assertSee('Lista do sacolão')->assertSee('Lista de compras');
    }

    public function test_lista_mostra_onde_foi_mais_barato_pelas_notas(): void
    {
        $tomate = Product::factory()->create(['name' => 'Tomate', 'location' => 'hortifruti', 'unit' => 'kg', 'quantity' => 0, 'min_quantity' => 1]);
        foreach ([['Sacolão do Zé', 7.99, 10], ['Hortifrúti Bom Preço', 5.49, 3]] as [$loja, $preco, $dias]) {
            $store = Store::create(['name' => $loja, 'type' => 'sacolao']);
            $compra = Purchase::create(['store_id' => $store->id, 'purchased_at' => now()->subDays($dias), 'total' => $preco, 'source' => 'nfce']);
            $compra->items()->create(['product_id' => $tomate->id, 'name' => 'TOMATE KG', 'quantity' => 1, 'unit' => 'kg', 'unit_price' => $preco, 'total' => $preco]);
        }

        $sacolao = ShoppingList::ofKind('sacolao')->sole();
        $this->get(route('compras.listas.show', $sacolao))->assertOk()
            ->assertSee('Mais barato: R$ 5,49/kg em Hortifrúti Bom Preço', false);
        $this->get(route('compras.listas.modo', $sacolao))->assertOk()
            ->assertSee('Mais barato: R$ 5,49 em Hortifrúti Bom Preço', false);
    }
}
