<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        // Nomes compostos não se misturam: leite é uma coisa, leite em pó é outra.
        $this->assertSame('Leite', Product::guessCategory('Leite integral Italac'));
        $this->assertSame('Leite em pó', Product::guessCategory('Leite em pó Ninho 400g'));
        $this->assertSame('Leite em pó', Product::guessCategory('LEITE EM PO integral'));
        $this->assertSame('Leite condensado', Product::guessCategory('Leite condensado Moça'));
        $this->assertSame('Leite de coco', Product::guessCategory('Leite coco Ducoco'));
        $this->assertSame('Creme de leite', Product::guessCategory('Creme de leite Nestlé'));
        $this->assertSame('Creme dental', Product::guessCategory('Creme dental Colgate'));
        $this->assertSame('Papel higiênico', Product::guessCategory('Papel higiênico Neve'));
        $this->assertSame('Frango', Product::guessCategory('Peito de frango congelado'));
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

    public function test_migracao_corrige_so_as_categorias_escolhidas_pelo_app(): void
    {
        $po = Product::factory()->create(['name' => 'Leite em pó Ninho']);
        $meu = Product::factory()->create(['name' => 'Leite condensado Moça']);
        DB::table('products')->where('id', $po->id)->update(['category' => 'Leite']);
        DB::table('products')->where('id', $meu->id)->update(['category' => 'Doces']);

        (require database_path('migrations/2026_11_29_100001_refine_product_categories.php'))->up();

        $this->assertSame('Leite em pó', $po->fresh()->category);
        $this->assertSame('Doces', $meu->fresh()->category);
    }
}
