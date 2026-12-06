<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Recipe;
use App\Models\ShoppingList;
use App\Services\Ai\Assistant;
use App\Services\Ai\Schemas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\Fakes\FakeAssistant;
use Tests\TestCase;

class AiFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    private function ia(array $respostas = [], bool $ativa = true): FakeAssistant
    {
        $fake = new FakeAssistant($respostas, $ativa);
        $this->app->instance(Assistant::class, $fake);

        return $fake;
    }

    private function foto(): UploadedFile
    {
        return UploadedFile::fake()->image('cupom.jpg', 600, 1200);
    }

    public function test_sem_chave_os_recursos_de_ia_aparecem_como_inativos(): void
    {
        $this->ia([], false);

        $this->get('/compras/cupom')->assertOk()->assertSee('ainda não foi ativada')->assertDontSee('Ler foto');
        $this->get('/ofertas/nova')->assertOk()->assertSee('ainda não foi ativada')->assertSee('Cadastrar uma oferta');
        $this->get('/despensa/alimentacao')->assertOk()->assertSee('ainda não foi ativada');

        $this->post('/compras/cupom/foto', ['foto' => $this->foto()])->assertSessionHasErrors('foto');
    }

    public function test_assistente_real_sem_chave_fica_desativado(): void
    {
        config(['services.anthropic.key' => null]);
        $this->assertFalse(Assistant::fromConfig()->enabled());

        config(['services.anthropic.key' => 'sk-x']);
        $this->assertTrue(Assistant::fromConfig()->enabled());
    }

    public function test_esquemas_seguem_as_regras_da_saida_estruturada(): void
    {
        foreach ([Schemas::receipt(), Schemas::flyer(), Schemas::recipes()] as $esquema) {
            $this->assertObjetoFechado($esquema);
        }
    }

    private function assertObjetoFechado(array $no): void
    {
        if (($no['type'] ?? null) === 'object') {
            $this->assertFalse($no['additionalProperties']);
            $this->assertEqualsCanonicalizing(array_keys($no['properties']), $no['required']);
        }
        foreach (($no['properties'] ?? []) as $filho) {
            $this->assertObjetoFechado($filho);
        }
        if (isset($no['items'])) {
            $this->assertObjetoFechado($no['items']);
        }
    }

    public function test_foto_do_cupom_vai_para_revisao_e_salva_como_despesa(): void
    {
        $leite = Product::factory()->create(['name' => 'Leite Integral', 'unit' => 'un', 'quantity' => 1]);
        $fake = $this->ia([[
            'legivel' => true,
            'store' => 'Mercado Bom Preço',
            'cnpj' => '12.345.678/0001-90',
            'date' => '2026-11-20',
            'total' => 27.37,
            'items' => [
                ['name' => 'LEITE INTEGRAL 1L', 'code' => null, 'quantity' => 3, 'unit' => 'un', 'unit_price' => 5.49, 'total' => 16.47],
                ['name' => 'BANANA PRATA KG', 'code' => null, 'quantity' => 1.234, 'unit' => 'kg', 'unit_price' => 6.99, 'total' => 8.63],
                ['name' => '', 'code' => null, 'quantity' => 1, 'unit' => 'un', 'unit_price' => 2, 'total' => 2],
                ['name' => 'ITEM SEM PRECO', 'code' => null, 'quantity' => 0, 'unit' => 'un', 'unit_price' => 1, 'total' => 1],
            ],
        ]]);

        $this->post('/compras/cupom/foto', ['foto' => $this->foto()])
            ->assertRedirect('/compras/cupom/revisar')->assertSessionHas('status');
        $this->assertSame(1, $fake->chamadas[0]['arquivos']);
        $this->assertStringContainsString('Nunca estime nem invente', $fake->chamadas[0]['instrucoes']);

        $this->get('/compras/cupom/revisar')->assertOk()
            ->assertSee('Mercado Bom Preço')->assertSee('LEITE INTEGRAL 1L')->assertSee('5,49')
            ->assertSee('BANANA PRATA KG')->assertDontSee('ITEM SEM PRECO')->assertSee('2026-11-20', false);

        $this->post('/compras/cupom/salvar', [
            'store_name' => 'Mercado Bom Preço',
            'purchased_at' => '2026-11-20',
            'items' => [
                ['incluir' => '1', 'name' => 'LEITE INTEGRAL 1L', 'quantity' => '3', 'unit' => 'un', 'unit_price' => '5,49', 'destino' => (string) $leite->id],
                ['incluir' => '1', 'name' => 'BANANA PRATA KG', 'quantity' => '1,234', 'unit' => 'kg', 'unit_price' => '6,99', 'destino' => 'despesa'],
            ],
        ])->assertSessionHasNoErrors();

        $compra = Purchase::with('items', 'store')->sole();
        $this->assertSame('foto', $compra->source);
        $this->assertSame('12345678000190', $compra->store->cnpj);
        $this->assertSame('25.10', $compra->total);
        $this->assertSame('4.000', $leite->fresh()->quantity);
    }

    public function test_foto_ilegivel_volta_com_mensagem(): void
    {
        $this->ia([['legivel' => false, 'store' => null, 'cnpj' => null, 'date' => null, 'total' => null, 'items' => []]]);

        $this->from('/compras/cupom')->post('/compras/cupom/foto', ['foto' => $this->foto()])
            ->assertRedirect('/compras/cupom')->assertSessionHasErrors(['foto' => 'Não consegui ler um cupom nesta foto. Tente com mais luz, sem dobras e com o cupom inteiro no quadro.']);
        $this->assertNull(session('cupom_rascunho'));
    }

    public function test_falha_da_ia_mostra_mensagem_amigavel(): void
    {
        $this->ia([new RuntimeException('O serviço de inteligência artificial não respondeu agora. Tente de novo em instantes.')]);

        $this->from('/compras/cupom')->post('/compras/cupom/foto', ['foto' => $this->foto()])
            ->assertSessionHasErrors(['foto' => 'O serviço de inteligência artificial não respondeu agora. Tente de novo em instantes.']);
    }

    public function test_arquivo_que_nao_e_imagem_e_recusado(): void
    {
        $fake = $this->ia([]);

        $this->post('/compras/cupom/foto', ['foto' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('foto');
        $this->assertSame([], $fake->chamadas);
    }

    public function test_encarte_importado_vira_ofertas_e_avisa_as_vantajosas(): void
    {
        // As datas do encarte são fixas: o teste roda "no dia" em que ele vale.
        $this->travelTo(Carbon::parse('2026-11-28 10:00'));
        $arroz = Product::factory()->create(['name' => 'Arroz Tipo 1', 'unit' => 'pct']);
        $this->registrarCompra($arroz, 28.90, 'Mercado A');
        $this->registrarCompra($arroz, 26.90, 'Mercado B');

        $this->ia([[
            'store' => 'Atacadão Sul',
            'valid_from' => '2026-11-27',
            'valid_until' => '2026-12-03',
            'items' => [
                ['name' => 'Arroz Tipo 1', 'brand' => 'Camil', 'size' => '5 kg', 'price' => 21.90, 'unit' => 'pct', 'conditions' => null],
                ['name' => 'Café', 'brand' => null, 'size' => '500 g', 'price' => 17.49, 'unit' => 'un', 'conditions' => 'Limite de 3 por cliente'],
                ['name' => 'Sem preço', 'brand' => null, 'size' => null, 'price' => 0, 'unit' => 'un', 'conditions' => null],
            ],
        ]]);

        $this->post('/ofertas/encarte', ['arquivo' => UploadedFile::fake()->create('encarte.pdf', 200, 'application/pdf')])
            ->assertRedirect('/ofertas/encarte/revisar');

        $this->get('/ofertas/encarte/revisar')->assertOk()
            ->assertSee('Atacadão Sul')->assertSee('Arroz Tipo 1 Camil')->assertSee('21,90')->assertSee('Limite de 3 por cliente')
            ->assertDontSee('Sem preço')->assertSee('2026-12-03', false);

        $this->post('/ofertas/encarte/salvar', [
            'store_name' => 'Atacadão Sul',
            'valid_until' => '2026-12-03',
            'items' => [
                ['incluir' => '1', 'name' => 'Arroz Tipo 1 Camil', 'size' => '5 kg', 'price' => '21,90', 'unit' => 'pct', 'conditions' => '', 'product_id' => (string) $arroz->id],
                ['incluir' => '1', 'name' => 'Café', 'size' => '500 g', 'price' => '17,49', 'unit' => 'un', 'conditions' => 'Limite de 3 por cliente', 'product_id' => ''],
            ],
        ])->assertRedirect('/ofertas')->assertSessionHas('status', '2 ofertas salvas, 1 vantajosas pelo seu histórico.');

        $this->assertSame(2, Offer::where('source', 'encarte')->count());
        $this->assertSame('2026-11-27', Offer::where('name', 'Café')->value('valid_from')->format('Y-m-d'));

        $aviso = $this->family->owner->notifications()->sole();
        $this->assertSame('oferta', $aviso->data['tipo']);
        $this->assertStringContainsString('Arroz Tipo 1 Camil por R$ 21,90 em Atacadão Sul', $aviso->data['texto']);

        $this->get('/ofertas')->assertOk()
            ->assertSee('1 promoção vantajosa')
            ->assertSee('Menor preço')->assertSee('Menor que o menor preço que você já pagou (R$ 26,90 em Mercado B).')
            ->assertSee('Sem comparação');
    }

    public function test_receitas_sugeridas_com_a_despensa_e_salvas(): void
    {
        Product::factory()->create(['name' => 'Frango', 'location' => 'freezer', 'unit' => 'kg', 'quantity' => 1, 'frozen_at' => now()->subDays(100)]);
        Product::factory()->create(['name' => 'Arroz Tipo 1', 'unit' => 'pct', 'quantity' => 2]);
        Product::factory()->create(['name' => 'Detergente', 'location' => 'limpeza', 'quantity' => 2]);

        $fake = $this->ia([[
            'recipes' => [[
                'title' => 'Arroz com frango',
                'minutes' => 40,
                'servings' => 4,
                'uses' => ['Frango', 'Arroz Tipo 1'],
                'missing' => ['Cebola'],
                'steps' => ['Refogue o frango.', 'Junte o arroz e a água.'],
            ]],
        ]]);

        $this->post('/despensa/alimentacao/sugerir', ['pedido' => 'almoço rápido'])->assertRedirect();
        $instrucoes = $fake->chamadas[0]['instrucoes'];
        $this->assertStringContainsString('Frango: 1 kg, Freezer, congelado há 3 meses', $instrucoes);
        $this->assertStringContainsString('almoço rápido', $instrucoes);
        $this->assertStringNotContainsString('Detergente', $instrucoes);
        $this->assertSame(0, $fake->chamadas[0]['arquivos']);

        $this->get('/despensa/alimentacao')->assertOk()
            ->assertSee('Arroz com frango')->assertSee('Falta: Cebola')->assertSee('Congelado há 3 meses');

        $this->post('/despensa/receitas', ['sugestao' => 0])->assertRedirect();
        $receita = Recipe::sole();
        $this->assertSame(['Frango', 'Arroz Tipo 1', 'Cebola'], $receita->ingredients);

        $this->get('/despensa/receitas/'.$receita->id)->assertOk()->assertSee('Pôr 1 item na lista');
        $this->post('/despensa/receitas/'.$receita->id.'/lista')->assertSessionHas('status');
        // Frango está no mínimo e já entrou sozinho na lista; a receita só acrescenta o que falta.
        $this->assertEqualsCanonicalizing(['Frango', 'Cebola'], ShoppingList::sole()->items()->pluck('name')->all());
    }

    public function test_receita_manual_reconhece_ingredientes_da_despensa(): void
    {
        $this->ia([], false);
        Product::factory()->create(['name' => 'Arroz Tipo 1', 'unit' => 'pct', 'quantity' => 2]);
        Product::factory()->create(['name' => 'Ovos', 'unit' => 'dz', 'quantity' => 0]);

        $this->post('/despensa/receitas', [
            'title' => 'Arroz de forno',
            'ingredients' => "- 2 xícaras de arroz\n- 3 ovos\n\n- queijo ralado",
            'steps' => "1. Cozinhe o arroz.\n2. Misture tudo e leve ao forno.",
        ])->assertRedirect();

        $receita = Recipe::sole();
        $this->assertSame(['2 xícaras de arroz', '3 ovos', 'queijo ralado'], $receita->ingredients);
        $this->assertSame(['Cozinhe o arroz.', 'Misture tudo e leve ao forno.'], $receita->steps);

        $this->get('/despensa/receitas/'.$receita->id)->assertOk()->assertSee('Pôr 2 itens na lista');
    }

    private function registrarCompra(Product $p, float $preco, string $loja): void
    {
        $lista = ShoppingList::create(['name' => 'L']);
        $lista->addItem($p->name, 1, $p->unit, $p)->update(['checked' => true, 'unit_price' => $preco]);
        $this->post("/compras/listas/{$lista->id}/finalizar", ['store_name' => $loja, 'purchased_at' => today()->format('Y-m-d')])->assertSessionHasNoErrors();
    }
}
