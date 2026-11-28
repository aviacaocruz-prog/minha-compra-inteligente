<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Services\PriceStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PricesAndFinanceTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    private function comprar(Product $p, float $preco, string $loja, string $data, float $qtd = 1): void
    {
        $this->travelTo(Carbon::parse($data.' 10:00'));
        $lista = ShoppingList::create(['name' => 'L']);
        $lista->addItem($p->name, $qtd, $p->unit, $p)->update(['checked' => true, 'unit_price' => $preco]);
        $this->post("/compras/listas/{$lista->id}/finalizar", ['store_name' => $loja, 'purchased_at' => $data])->assertSessionHasNoErrors();
    }

    public function test_comparador_mostra_menor_media_ultimo_e_variacao(): void
    {
        $arroz = Product::factory()->create(['name' => 'Arroz', 'unit' => 'pct', 'package_size' => 5, 'package_unit' => 'kg']);
        $this->comprar($arroz, 25.00, 'Mercado A', '2026-10-05');
        $this->comprar($arroz, 22.00, 'Atacado B', '2026-10-20');
        $this->comprar($arroz, 27.50, 'Mercado A', '2026-11-10');

        $s = app(PriceStats::class)->summarize($arroz, app(PriceStats::class)->history(collect([$arroz->id]))->get($arroz->id));
        $this->assertSame(27.5, $s['last']);
        $this->assertSame(22.0, $s['min']);
        $this->assertSame('Atacado B', $s['min_store']);
        $this->assertSame(24.83, $s['avg']);
        $this->assertSame(25.0, $s['variation']);
        $this->assertSame(['value' => 5.5, 'label' => 'kg'], $s['per_measure']);
        $this->assertSame('Atacado B', $s['stores']->first()['store']);

        $this->get('/compras/precos')->assertOk()->assertSee('Arroz')->assertSee('R$ 22,00')->assertSee('+25,0%')->assertSee('R$ 5,50/kg');
        $this->get('/despensa/produtos/'.$arroz->id)->assertOk()->assertSee('mais barato')->assertSee('R$ 5,50 por kg');
    }

    public function test_preco_por_medida(): void
    {
        $stats = new PriceStats;

        $this->assertSame(['value' => 9.9, 'label' => 'kg'], $stats->perMeasure(new Product(['unit' => 'kg']), 9.9));
        $this->assertSame(['value' => 12.0, 'label' => 'litro'], $stats->perMeasure(new Product(['unit' => 'un', 'package_size' => 500, 'package_unit' => 'ml']), 6.0));
        $this->assertSame(['value' => 1.0, 'label' => 'unidade'], $stats->perMeasure(new Product(['unit' => 'dz']), 12.0));
        $this->assertNull($stats->perMeasure(new Product(['unit' => 'un']), 5.0));
    }

    public function test_comparador_vazio_nao_inventa_preco(): void
    {
        Product::factory()->create(['name' => 'Sal', 'last_price' => null]);

        $this->get('/compras/precos')->assertOk()->assertSee('Ainda não há preços registrados')->assertSee('1 produto da despensa ainda não tem');
    }

    public function test_financeiro_por_categoria_loja_e_periodo(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite', 'location' => 'geladeira', 'unit' => 'l']);
        $sabao = Product::factory()->create(['name' => 'Sabão', 'location' => 'limpeza']);
        $this->comprar($leite, 5.00, 'Mercado A', '2026-11-03', 4);
        $this->comprar($sabao, 12.00, 'Atacado B', '2026-11-04');
        $this->comprar($leite, 4.50, 'Mercado A', '2026-10-15', 2);

        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $this->family->update(['monthly_budget' => 30]);

        $this->get('/compras/financeiro')
            ->assertOk()
            ->assertSee('R$ 32,00')
            ->assertSee('Geladeira')->assertSee('R$ 20,00')
            ->assertSee('Limpeza')->assertSee('R$ 12,00')
            ->assertSee('Atacado B')
            ->assertSee('passaram do orçamento');

        $this->get('/compras/financeiro?periodo=mes_passado')->assertSee('R$ 9,00')->assertDontSee('Atacado B');
        $this->get('/compras/financeiro?periodo=personalizado&de=2026-10-01&ate=2026-11-30')->assertSee('R$ 41,00');
        $this->get('/compras/financeiro?periodo=personalizado&de=lixo')->assertOk();
    }

    public function test_financeiro_de_outra_familia_nao_aparece(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite']);
        $this->comprar($leite, 99.00, 'Loja Secreta', now()->format('Y-m-d'));

        $this->flushSession();
        $this->actingAs(Family::factory()->create()->owner);
        $this->get('/compras/financeiro')->assertDontSee('Loja Secreta')->assertDontSee('R$ 99,00');
        $this->get('/compras/precos')->assertDontSee('Leite');
    }

    public function test_cadastro_pelo_codigo_lido(): void
    {
        $this->get('/despensa?q=7891234567895')->assertSee('Nenhum produto com o código 7891234567895')->assertSee('codigo=7891234567895', false);
        $this->get('/despensa/produtos/novo?codigo=7891234567895')->assertSee('value="7891234567895"', false);
        $this->get('/despensa/produtos/novo?codigo=abc')->assertDontSee('value="abc"', false);
    }
}
