<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\ShoppingList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmokePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_telas_principais_abrem_com_lista_em_compra(): void
    {
        $this->actingAs(Family::factory()->create()->owner);
        $a = Product::factory()->create(['name' => 'Molho de tomate', 'brand' => 'A', 'unit' => 'un', 'quantity' => 2, 'min_quantity' => 5, 'last_price' => 3.2]);
        Product::factory()->create(['name' => 'Molho de tomate', 'brand' => 'B', 'unit' => 'un', 'quantity' => 1, 'min_quantity' => 0]);
        Product::factory()->create(['name' => 'Arroz Branco', 'unit' => 'pct', 'quantity' => 0, 'min_quantity' => 1]);
        $lista = ShoppingList::where('status', ShoppingList::OPEN)->first();
        $lista->addItem('Pão', 2);
        $this->get(route('compras.listas.modo', $lista))->assertOk();
        $this->assertSame(ShoppingList::SHOPPING, $lista->fresh()->status);
        $a->moveStock(-1, 'consumo');

        foreach (['/', '/despensa', '/despensa?filtro=acabando', '/compras', '/compras/precos', '/compras/financeiro', '/ofertas', '/despensa/alimentacao', '/avisos'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/compras/listas/gerar')->assertRedirect();
        $this->assertSame(1, ShoppingList::count());
        $this->get(route('compras.listas.show', $lista))->assertRedirect(route('compras.listas.modo', $lista));
        $this->get(route('compras.listas.modo', $lista))->assertOk();
        $this->get('/despensa/produtos/'.$a->id)->assertOk();
        $this->get('/despensa/produtos/'.$a->id.'/editar')->assertOk();
    }
}
