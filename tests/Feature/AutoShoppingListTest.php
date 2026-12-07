<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Services\SmartList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        // Consumo pelo app: 3 -> 1 (abaixo do mínimo, mas ainda tem): não entra na lista.
        $this->post("/despensa/produtos/{$leite->id}/movimentar", ['tipo' => 'consumo', 'quantidade' => '2'])->assertRedirect();
        $this->assertSame(0, ShoppingList::count());

        // 1 -> 0 (acabou): entra, com o mínimo para comprar.
        $this->post("/despensa/produtos/{$leite->id}/movimentar", ['tipo' => 'consumo', 'quantidade' => '1'])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'lista de compras'));

        $lista = ShoppingList::sole();
        $this->assertSame(ShoppingList::OPEN, $lista->status);
        $item = $lista->items()->sole();
        $this->assertSame($leite->id, $item->product_id);
        $this->assertEquals(2, (float) $item->quantity);
        $this->get('/compras')->assertOk();

        // Consumir mais (continua 0) não duplica o item.
        $leite->refresh()->moveStock(-1, 'consumo');
        $this->assertSame(1, $lista->items()->count());
    }

    public function test_usa_a_lista_aberta_e_nao_a_que_esta_em_compra(): void
    {
        $aberta = ShoppingList::create(['name' => 'Semana']);
        $aberta->addItem('Pão', 1);
        ShoppingList::create(['name' => 'Mercado agora', 'status' => ShoppingList::SHOPPING]);

        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'pct', 'quantity' => 1, 'min_quantity' => 1]);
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

    public function test_marcas_diferentes_do_mesmo_produto_somam_no_estoque(): void
    {
        // 2 de uma marca + 1 de outra = 3 em casa: ainda tem, não entra na lista.
        $pomarola = Product::factory()->create(['name' => 'Molho de tomate', 'brand' => 'Pomarola', 'unit' => 'un', 'quantity' => 2, 'min_quantity' => 5]);
        $fugini = Product::factory()->create(['name' => 'molho de Tomate', 'brand' => 'Fugini', 'unit' => 'un', 'quantity' => 1, 'min_quantity' => 0]);

        $this->assertEquals(3, $pomarola->groupQuantity());
        $this->assertTrue($fugini->isLow());
        $this->assertFalse($fugini->needsBuying());
        $this->assertSame(0, ShoppingList::count());

        // Acabou uma marca, mas a outra ainda tem: continua fora.
        $pomarola->refresh()->moveStock(-2, 'consumo');
        $this->assertSame(0, ShoppingList::count());

        // Acabaram as duas: entra uma vez só, com o mínimo (5).
        $fugini->refresh()->moveStock(-1, 'consumo');
        $lista = ShoppingList::sole();
        $item = $lista->items()->sole();
        $this->assertEquals(5, (float) $item->quantity);

        // Uma sugestão só, mesmo com duas marcas.
        $this->assertCount(0, app(SmartList::class)->suggestions());
        $item->delete();
        $this->assertCount(1, app(SmartList::class)->suggestions());

        // Comprou 1 da outra marca: já tem em casa, sai da lista.
        $lista->addItem('Molho de tomate', 5, 'un', $pomarola);
        $fugini->refresh()->moveStock(1, 'compra');
        $this->assertFalse($pomarola->fresh()->needsBuying());
        $this->assertNull(ShoppingList::find($lista->id));
    }

    public function test_uma_lista_so_com_tudo_que_esta_no_minimo(): void
    {
        // Produtos que já estavam baixos (sem mexer no estoque) entram ao abrir as compras.
        DB::table('products')->insert([
            ['family_id' => $this->family->id, 'name' => 'Arroz Branco', 'category' => 'Arroz', 'location' => 'despensa', 'unit' => 'pct', 'quantity' => 0, 'min_quantity' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['family_id' => $this->family->id, 'name' => 'Gelatina em pó', 'category' => 'Gelatina', 'location' => 'despensa', 'unit' => 'un', 'quantity' => 1, 'min_quantity' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['family_id' => $this->family->id, 'name' => 'Sal', 'category' => 'Sal', 'location' => 'despensa', 'unit' => 'un', 'quantity' => 0, 'min_quantity' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->assertSame(0, ShoppingList::count());

        $this->get('/compras')->assertOk()->assertSee('Lista de compras');
        $lista = ShoppingList::sole();
        $this->assertSame(ShoppingList::DEFAULT_NAME, $lista->name);
        // Gelatina tem 1 (abaixo do mínimo, mas não acabou) e Sal não tem mínimo: ficam fora.
        $this->assertEqualsCanonicalizing(['Arroz Branco'], $lista->items()->pluck('name')->all());

        // "Criar lista" com uma já aberta só abre a existente; outro dia continua a mesma.
        $this->travel(3)->days();
        $this->post('/compras/listas')->assertRedirect(route('compras.listas.show', $lista));
        $this->get('/compras');
        $this->assertSame(1, ShoppingList::count());
    }

    public function test_atualizacao_tira_da_lista_o_que_esta_exatamente_no_minimo(): void
    {
        $lista = ShoppingList::create(['name' => 'Lista de compras']);
        $cafe = Product::factory()->create(['name' => 'Café', 'unit' => 'un', 'quantity' => 2, 'min_quantity' => 2]);
        $acucar = Product::factory()->create(['name' => 'Açúcar', 'unit' => 'un', 'quantity' => 0, 'min_quantity' => 1]);
        $lista->addItem('Café', 1, 'un', $cafe);
        $lista->addItem('Açúcar', 1, 'un', $acucar);
        $lista->addItem('Pilhas', 1);

        (require database_path('migrations/2026_12_06_100000_remove_items_at_minimum_from_lists.php'))->up();

        $this->assertEqualsCanonicalizing(['Açúcar', 'Pilhas'], $lista->items()->pluck('name')->all());
    }
}
