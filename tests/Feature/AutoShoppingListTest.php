<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\ShoppingList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoShoppingListTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    public function test_produto_entra_na_lista_quando_chega_ao_minimo(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite', 'unit' => 'un', 'quantity' => 3, 'min_quantity' => 2]);
        $this->assertSame(0, ShoppingList::count());

        // Consumo pelo app: 3 -> 2 (igual ao mínimo).
        $this->post("/despensa/produtos/{$leite->id}/movimentar", ['tipo' => 'consumo', 'quantidade' => '1'])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'lista de compras'));

        $lista = ShoppingList::sole();
        $this->assertSame(ShoppingList::OPEN, $lista->status);
        $item = $lista->items()->sole();
        $this->assertSame($leite->id, $item->product_id);
        $this->assertEquals(1, (float) $item->quantity);

        // Consumir mais não duplica o item.
        $leite->refresh()->moveStock(-1, 'consumo');
        $this->assertSame(1, $lista->items()->count());
    }

    public function test_usa_a_lista_aberta_e_nao_a_que_esta_em_compra(): void
    {
        $aberta = ShoppingList::create(['name' => 'Semana']);
        $aberta->addItem('Pão', 1);
        ShoppingList::create(['name' => 'Mercado agora', 'status' => ShoppingList::SHOPPING]);

        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'pct', 'quantity' => 2, 'min_quantity' => 1]);
        $arroz->moveStock(-1, 'consumo');

        $this->assertEqualsCanonicalizing(['Pão', 'Arroz'], $aberta->items()->pluck('name')->all());
        $this->assertSame(2, ShoppingList::count());
    }

    public function test_sai_da_lista_quando_o_estoque_volta(): void
    {
        $cafe = Product::factory()->create(['name' => 'Café', 'unit' => 'pct', 'quantity' => 0, 'min_quantity' => 1]);
        $lista = ShoppingList::sole();
        $this->assertSame(['Café'], $lista->items()->pluck('name')->all());

        $cafe->moveStock(3, 'compra');

        $this->assertNull(ShoppingList::find($lista->id), 'lista que ficou vazia é apagada');
    }

    public function test_produto_sem_minimo_nao_entra(): void
    {
        $sal = Product::factory()->create(['name' => 'Sal', 'quantity' => 1, 'min_quantity' => 0]);
        $sal->moveStock(-1, 'consumo');

        $this->assertSame(0, ShoppingList::count());
    }
}
