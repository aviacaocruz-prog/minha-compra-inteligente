<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PantryTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    public function test_cadastra_produto_com_foto_e_formato_brasileiro(): void
    {
        Storage::fake('public');

        $this->post('/despensa/produtos', [
            'name' => 'Arroz tipo 1',
            'brand' => 'Camil',
            'location' => 'despensa',
            'unit' => 'pct',
            'quantity' => '2',
            'min_quantity' => '1',
            'package_size' => '5',
            'package_unit' => 'kg',
            'barcode' => '7896006716112',
            'expires_at' => now()->addMonths(6)->format('Y-m-d'),
            'last_price' => '24,90',
            'store_name' => 'Atacadão',
            'photo' => UploadedFile::fake()->image('arroz.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $p = Product::firstWhere('name', 'Arroz tipo 1');
        $this->assertSame($this->family->id, $p->family_id);
        $this->assertSame('24.90', $p->last_price);
        $this->assertSame('Atacadão', $p->lastStore->name);
        Storage::disk('public')->assertExists($p->photo_path);
        $this->assertSame(1, $p->movements()->count());

        $this->get('/despensa')->assertSee('Arroz tipo 1')->assertSee('Camil');
        $this->get('/despensa/produtos/'.$p->id)->assertOk()->assertSee('R$ 24,90');
    }

    public function test_preco_nao_e_preenchido_sozinho(): void
    {
        $this->post('/despensa/produtos', [
            'name' => 'Feijão', 'location' => 'despensa', 'unit' => 'pct', 'quantity' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Product::firstWhere('name', 'Feijão')->last_price);
    }

    public function test_valida_campos(): void
    {
        $this->post('/despensa/produtos', [
            'name' => '', 'location' => 'sotao', 'unit' => 'un', 'quantity' => 'abc', 'barcode' => '12AB',
        ])->assertSessionHasErrors(['name', 'location', 'quantity', 'barcode']);
    }

    public function test_consumo_e_reposicao(): void
    {
        $p = Product::factory()->create(['name' => 'Leite', 'unit' => 'l', 'quantity' => 3, 'min_quantity' => 2]);

        $this->post("/despensa/produtos/{$p->id}/movimentar", ['tipo' => 'consumo', 'quantidade' => '1,5'])
            ->assertSessionHas('status', fn ($m) => ! str_contains($m, 'lista de compras'));
        $this->assertSame('1.500', $p->fresh()->quantity);

        $this->post("/despensa/produtos/{$p->id}/movimentar", ['tipo' => 'consumo', 'quantidade' => '10']);
        $this->assertSame('0.000', $p->fresh()->quantity, 'Estoque não fica negativo');

        $this->post("/despensa/produtos/{$p->id}/movimentar", ['tipo' => 'reposicao', 'quantidade' => '4']);
        $this->assertSame('4.000', $p->fresh()->quantity);

        $this->assertSame(['reposicao', 'consumo', 'consumo'], $p->movements()->pluck('type')->all());
        $this->assertSame('-1.500', $p->movements()->get()->last()->quantity);
    }

    public function test_edicao_registra_ajuste_de_estoque(): void
    {
        $p = Product::factory()->create(['quantity' => 2]);

        $this->put("/despensa/produtos/{$p->id}", [
            'name' => $p->name, 'location' => 'geladeira', 'unit' => 'un', 'quantity' => '5', 'min_quantity' => '1',
        ])->assertRedirect("/despensa/produtos/{$p->id}");

        $p->refresh();
        $this->assertSame('geladeira', $p->location);
        $this->assertSame('5.000', $p->quantity);
        $this->assertSame('ajuste', $p->movements()->first()->type);
    }

    public function test_filtros_por_local_acabando_e_vencendo(): void
    {
        Product::factory()->create(['name' => 'Iogurte', 'location' => 'geladeira', 'expires_at' => now()->addDays(2)]);
        Product::factory()->create(['name' => 'Detergente', 'location' => 'limpeza', 'quantity' => 0, 'min_quantity' => 1]);
        Product::factory()->create(['name' => 'Sabonete', 'location' => 'higiene', 'quantity' => 5, 'min_quantity' => 1]);

        $this->get('/despensa?local=geladeira')->assertSee('Iogurte')->assertDontSee('Detergente');
        $this->get('/despensa?filtro=acabando')->assertSee('Detergente')->assertDontSee('Sabonete');
        $this->get('/despensa?filtro=vencendo')->assertSee('Iogurte')->assertSee('Vence em 2 dias')->assertDontSee('Sabonete');
        $this->get('/despensa?q=sabo')->assertSee('Sabonete')->assertDontSee('Iogurte');
    }

    public function test_familias_nao_veem_produtos_umas_das_outras(): void
    {
        $meu = Product::factory()->create(['name' => 'Café da família A']);

        $outra = Family::factory()->create();
        $this->actingAs($outra->owner);

        $this->get('/despensa')->assertDontSee('Café da família A');
        $this->get('/despensa/produtos/'.$meu->id)->assertNotFound();
        $this->post("/despensa/produtos/{$meu->id}/movimentar", ['tipo' => 'consumo'])->assertNotFound();
        $this->delete('/despensa/produtos/'.$meu->id)->assertNotFound();
        $this->assertModelExists($meu);
    }

    public function test_exclui_produto(): void
    {
        $p = Product::factory()->create();

        $this->delete('/despensa/produtos/'.$p->id)->assertRedirect('/despensa');
        $this->assertModelMissing($p);
    }
}
