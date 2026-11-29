<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(Family::factory()->create()->owner);
    }

    public function test_categoria_sugerida_pelo_nome(): void
    {
        $this->assertSame('Molho', Product::guessCategory('Molho de tomate Pomarola'));
        $this->assertSame('Feijão', Product::guessCategory('  FEIJÃO carioca'));
        $this->assertSame('Açúcar', Product::guessCategory('açúcar refinado'));
        $this->assertNull(Product::guessCategory(''));
    }

    public function test_cadastro_usa_categoria_informada_ou_sugerida_e_reaproveita_a_grafia(): void
    {
        $this->post('/despensa/produtos', [
            'name' => 'Pomarola tradicional', 'category' => 'molho de tomate',
            'location' => 'despensa', 'unit' => 'un', 'quantity' => '2',
        ])->assertSessionHasNoErrors();
        $this->post('/despensa/produtos', [
            'name' => 'Fugini', 'category' => 'MOLHO DE TOMATE',
            'location' => 'despensa', 'unit' => 'un', 'quantity' => '1',
        ])->assertSessionHasNoErrors();
        $this->post('/despensa/produtos', [
            'name' => 'Feijão carioca', 'location' => 'despensa', 'unit' => 'pct', 'quantity' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Molho de tomate'], Product::whereIn('name', ['Pomarola tradicional', 'Fugini'])->distinct()->pluck('category')->all());
        $this->assertSame('Feijão', Product::firstWhere('name', 'Feijão carioca')->category);

        // Despensa agrupada: categorias em ordem, com o total quando a unidade é a mesma.
        $this->get('/despensa')->assertOk()
            ->assertSeeInOrder(['Feijão', 'Feijão carioca', 'Molho de tomate', '3 un em casa', 'Fugini', 'Pomarola tradicional']);
    }

    public function test_movimentar_estoque_nao_muda_a_categoria(): void
    {
        $p = Product::factory()->create(['name' => 'Arroz', 'category' => 'Grãos', 'quantity' => 3]);
        $p->moveStock(-1, 'consumo');

        $this->assertSame('Grãos', $p->fresh()->category);
    }
}
