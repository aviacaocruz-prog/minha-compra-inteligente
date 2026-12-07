<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\Ai\Assistant;
use App\Services\Nfce\NfceReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeAssistant;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://www.nfce.fazenda.sp.gov.br/qrcode?p=35261100000000000191650010000000011000000019|2|1|1|X';

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->family = Family::factory()->create();
        $this->actingAs($this->family->owner);
    }

    private function fakeSefaz(): void
    {
        Http::fake(['*.gov.br/*' => Http::response(file_get_contents(base_path('tests/Fixtures/nfce-consulta.html')))]);
    }

    public function test_le_revisa_e_salva_cupom(): void
    {
        $this->fakeSefaz();
        $arroz = Product::factory()->create(['name' => 'Arroz teste', 'quantity' => 1, 'unit' => 'un']);

        $this->get('/compras/cupom')->assertOk()->assertSee('Ler QR Code');
        $this->post('/compras/cupom/ler', ['url' => self::URL])
            ->assertRedirect('/compras/cupom/revisar')
            ->assertSessionHas('status', '2 itens lidos. Confira antes de salvar.');

        $this->get('/compras/cupom/revisar')
            ->assertOk()
            ->assertSee('MERCADO EXEMPLO DE TESTE LTDA')
            ->assertSee('ARROZ TESTE T1 5KG')
            ->assertSee('<option value="'.$arroz->id.'" selected', false);

        $this->post('/compras/cupom/salvar', [
            'store_name' => 'Mercado Exemplo',
            'purchased_at' => '2026-11-20',
            'items' => [
                ['incluir' => '1', 'name' => 'ARROZ TESTE T1 5KG', 'quantity' => '2', 'unit' => 'un', 'unit_price' => '10,50', 'destino' => (string) $arroz->id],
                ['incluir' => '1', 'name' => 'BANANA TESTE KG', 'quantity' => '1,235', 'unit' => 'kg', 'unit_price' => '4,00', 'destino' => 'novo', 'local' => 'geladeira'],
                ['incluir' => '', 'name' => '', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '', 'destino' => 'novo'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $compra = Purchase::first();
        $this->assertSame('nfce', $compra->source);
        $this->assertSame('25.94', $compra->total);
        $this->assertSame('35261100000000000191650010000000011000000019', $compra->access_key);
        $this->assertSame('00000000000191', $compra->store->cnpj);
        $this->assertSame('2026-11-20 18:42', $compra->purchased_at->format('Y-m-d H:i'));

        $this->assertSame('3.000', $arroz->fresh()->quantity);
        $this->assertSame('10.50', $arroz->fresh()->last_price);
        $banana = Product::firstWhere('name', 'Banana Teste Kg');
        $this->assertSame('geladeira', $banana->location);
        $this->assertSame('1.235', $banana->quantity);
    }

    public function test_mesmo_cupom_nao_e_lancado_duas_vezes(): void
    {
        $this->fakeSefaz();
        Purchase::create(['purchased_at' => now(), 'total' => 10, 'source' => 'nfce', 'access_key' => '35261100000000000191650010000000011000000019']);

        $this->post('/compras/cupom/ler', ['url' => self::URL])
            ->assertRedirect()
            ->assertSessionHas('status', 'Este cupom já foi lançado. Nada foi duplicado.');
        Http::assertNothingSent();
    }

    public function test_outra_familia_pode_lancar_o_mesmo_cupom(): void
    {
        $this->fakeSefaz();
        Purchase::create(['purchased_at' => now(), 'total' => 10, 'source' => 'nfce', 'access_key' => '35261100000000000191650010000000011000000019']);

        $this->actingAs(Family::factory()->create()->owner)
            ->post('/compras/cupom/ler', ['url' => self::URL])
            ->assertRedirect('/compras/cupom/revisar');
    }

    public function test_recusa_endereco_que_nao_e_da_fazenda(): void
    {
        $this->fakeSefaz();
        $this->post('/compras/cupom/ler', ['url' => 'https://exemplo.com/nota'])->assertSessionHasErrors('url');
        Http::assertNothingSent();
    }

    public function test_site_fora_do_ar_mostra_erro(): void
    {
        Http::fake(['*' => Http::response('erro', 503)]);

        $this->post('/compras/cupom/ler', ['url' => self::URL])
            ->assertSessionHasErrors(['url' => 'O site da Secretaria da Fazenda não respondeu (erro 503). Tente de novo mais tarde.']);
    }

    public function test_lancamento_manual_exige_preco_valido(): void
    {
        $this->post('/compras/cupom/manual')->assertRedirect('/compras/cupom/revisar');
        $this->get('/compras/cupom/revisar')->assertOk();

        $this->post('/compras/cupom/salvar', [
            'purchased_at' => now()->format('Y-m-d'),
            'items' => [['incluir' => '1', 'name' => 'Alface', 'quantity' => '1', 'unit' => 'un', 'unit_price' => 'abc', 'destino' => 'despesa']],
        ])->assertSessionHasErrors('items.0.unit_price');

        $this->post('/compras/cupom/salvar', [
            'store_name' => 'Feira de domingo',
            'purchased_at' => now()->format('Y-m-d'),
            'items' => [['incluir' => '1', 'name' => 'Alface', 'quantity' => '2', 'unit' => 'un', 'unit_price' => '3,50', 'destino' => 'despesa']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('7.00', Purchase::first()->total);
        $this->assertSame(0, Product::count(), 'Só despesa não cria produto');
    }

    public function test_nao_vincula_produto_de_outra_familia(): void
    {
        $alheio = Family::factory()->create();
        $produtoAlheio = Product::factory()->create(['family_id' => $alheio->id]);

        $this->post('/compras/cupom/manual');
        $this->post('/compras/cupom/salvar', [
            'purchased_at' => now()->format('Y-m-d'),
            'items' => [['incluir' => '1', 'name' => 'X', 'quantity' => '5', 'unit' => 'un', 'unit_price' => '1', 'destino' => (string) $produtoAlheio->id]],
        ]);

        $this->assertSame('2.000', $produtoAlheio->fresh()->quantity);
        $this->assertNull(Purchase::first()->items()->first()->product_id);
    }

    public function test_le_cupom_de_minas_gerais(): void
    {
        Http::fake(['*.gov.br/*' => Http::response(file_get_contents(base_path('tests/Fixtures/nfce-mg.html')))]);

        $dados = app(NfceReader::class)->read('https://portalsped.fazenda.mg.gov.br/portalnfce/sistema/qrcode.xhtml?p=31261212345678000190650010001234561001234567|2|1|1|ABCDEF');

        $this->assertSame('SUPERMERCADO EXEMPLO LTDA', $dados['store']);
        $this->assertSame('12345678000190', $dados['cnpj']);
        $this->assertSame('2026-12-06 10:22', $dados['date']->format('Y-m-d H:i'));
        $this->assertSame(54.05, $dados['total']);
        $this->assertSame('31261212345678000190650010001234561001234567', $dados['access_key']);
        $this->assertCount(2, $dados['items']);
        $this->assertSame(['name' => 'BANANA PRATA KG', 'code' => '2001', 'quantity' => 0.85, 'unit' => 'kg', 'unit_price' => 5.0, 'total' => 4.25], $dados['items'][0]);
        $this->assertSame(['name' => 'ARROZ TIPO 1 5KG', 'code' => '7896006716112', 'quantity' => 2.0, 'unit' => 'un', 'unit_price' => 24.9, 'total' => 49.8], $dados['items'][1]);
    }

    public function test_layout_desconhecido_usa_a_ia_no_texto_da_pagina(): void
    {
        Http::fake(['*.gov.br/*' => Http::response('<html><body><div>Mercado Novo</div><div>FEIJAO CARIOCA 1KG 1 UN 8,99</div></body></html>')]);
        $fake = new FakeAssistant([[
            'legivel' => true, 'store' => 'Mercado Novo', 'cnpj' => null, 'date' => null, 'total' => 8.99,
            'items' => [['name' => 'FEIJAO CARIOCA 1KG', 'code' => null, 'quantity' => 1, 'unit' => 'un', 'unit_price' => 8.99, 'total' => 8.99]],
        ]]);
        $this->app->instance(Assistant::class, $fake);

        $this->post('/compras/cupom/ler', ['url' => 'https://www.sefaz.xx.gov.br/nfce?p=12345678901234567890123456789012345678901234|2|1'])
            ->assertRedirect(route('compras.cupom.revisar'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'com ajuda da IA'));

        $this->assertStringContainsString('FEIJAO CARIOCA 1KG 1 UN 8,99', $fake->chamadas[0]['instrucoes']);
        $this->assertSame(0, $fake->chamadas[0]['arquivos']);
        $this->get(route('compras.cupom.revisar'))->assertSee('FEIJAO CARIOCA 1KG');
    }

    public function test_site_com_recaptcha_pede_para_colar_o_texto(): void
    {
        Http::fake(['*.gov.br/*' => Http::response('<html><body><h4>Visualização dados qrcode NFC-e</h4><div class="g-recaptcha"></div><a href="#">Visualizar</a></body></html>')]);
        $url = 'https://portalsped.fazenda.mg.gov.br/portalnfce/sistema/qrcode.xhtml?p=31261212345678000190650010001234561001234567|2|1|1|ABCDEF';

        $this->post('/compras/cupom/ler', ['url' => $url])
            ->assertRedirect(route('compras.cupom'))
            ->assertSessionHas('cupom_colar_url', $url);

        $this->get('/compras/cupom')->assertOk()->assertSee('Abrir a nota')->assertSee('Ler texto da nota');

        $texto = "SUPERMERCADO EXEMPLO LTDA\nCNPJ: 12.345.678/0001-90, Inscrição Estadual: 0012345\nRUA TESTE, 100, CENTRO, BELO HORIZONTE, MG\n"
            ."Descrição\tQtde\tUN\tValor\nBANANA PRATA KG (Código: 2001)\tQtde total de ítens: 0.8500\tUN: KG\tValor total R$: R$ 4,25\n"
            ."ARROZ TIPO 1 5KG (Código: 7896006716112)\tQtde total de ítens: 2.0000\tUN: UN\tValor total R$: R$ 49,80\n"
            ."Qtde total de itens: 2\nValor total R$: 54,05\nValor a pagar R$: 54,05\nEmissão: 06/12/2026 10:22:15";

        $this->post('/compras/cupom/colar', ['texto' => $texto])
            ->assertRedirect(route('compras.cupom.revisar'))
            ->assertSessionHas('status', '2 itens lidos. Confira com o cupom antes de salvar.')
            ->assertSessionMissing('cupom_colar_url');

        $rascunho = session('cupom_rascunho');
        $this->assertSame('SUPERMERCADO EXEMPLO LTDA', $rascunho['store']);
        $this->assertSame('31261212345678000190650010001234561001234567', $rascunho['access_key']);
        $this->assertSame(54.05, $rascunho['total']);
        $this->assertEquals(['name' => 'BANANA PRATA KG', 'code' => '2001', 'quantity' => 0.85, 'unit' => 'kg', 'unit_price' => 5.0, 'total' => 4.25], $rascunho['items'][0]);
        $this->assertEquals(['name' => 'ARROZ TIPO 1 5KG', 'code' => '7896006716112', 'quantity' => 2.0, 'unit' => 'un', 'unit_price' => 24.9, 'total' => 49.8], $rascunho['items'][1]);
        $this->get('/compras/cupom/revisar')->assertOk()->assertSee('BANANA PRATA KG');
    }

    public function test_texto_colado_no_formato_de_outros_estados(): void
    {
        $texto = "MERCADO X\nCNPJ: 11.222.333/0001-81\nLEITE INTEGRAL 1L\n(Código: 789100 )\nQtde.:6\nUN: UN\nVl. Unit.: 4,99\nVl. Total\n29,94\nValor a pagar R$:\n29,94";

        $dados = app(NfceReader::class)->parseText($texto);

        $this->assertSame('MERCADO X', $dados['store']);
        $this->assertSame([['name' => 'LEITE INTEGRAL 1L', 'code' => '789100', 'quantity' => 6.0, 'unit' => 'un', 'unit_price' => 4.99, 'total' => 29.94]], $dados['items']);
    }

    public function test_texto_sem_produtos_avisa(): void
    {
        $this->from('/compras/cupom')->post('/compras/cupom/colar', ['texto' => 'Secretaria de Estado de Fazenda'])
            ->assertRedirect('/compras/cupom')
            ->assertSessionHasErrors('texto');
    }

    public function test_codigo_de_barras_da_nota_vai_para_o_produto(): void
    {
        $feijao = Product::factory()->create(['name' => 'Feijão', 'unit' => 'un', 'barcode' => null]);
        session(['cupom_rascunho' => [
            'source' => 'nfce', 'access_key' => null, 'store' => 'Mercado', 'cnpj' => null, 'date' => now()->toIso8601String(), 'total' => null,
            'items' => [
                ['name' => 'ARROZ TIPO 1 5KG', 'code' => '7896006716112', 'quantity' => 1, 'unit' => 'un', 'unit_price' => 24.9, 'total' => 24.9],
                ['name' => 'BANANA KG', 'code' => '2001', 'quantity' => 1, 'unit' => 'kg', 'unit_price' => 5, 'total' => 5],
            ],
        ]]);

        $this->get('/compras/cupom/revisar')->assertOk()
            ->assertSee('Código de barras: 7896006716112')
            ->assertDontSee('Código de barras: 2001');

        $this->post('/compras/cupom/salvar', [
            'store_name' => 'Mercado',
            'purchased_at' => now()->toDateString(),
            'items' => [
                ['incluir' => '1', 'name' => 'ARROZ TIPO 1 5KG', 'code' => '7896006716112', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '24,90', 'destino' => 'novo', 'local' => 'despensa'],
                ['incluir' => '1', 'name' => 'BANANA KG', 'code' => '2001', 'quantity' => '1', 'unit' => 'kg', 'unit_price' => '5,00', 'destino' => 'novo', 'local' => 'geladeira'],
                ['incluir' => '1', 'name' => 'FEIJAO', 'code' => '7891000100103', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '8,00', 'destino' => (string) $feijao->id],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('7896006716112', Product::where('name', 'Arroz Tipo 1 5Kg')->value('barcode'));
        $this->assertNull(Product::where('name', 'Banana Kg')->value('barcode'));
        $this->assertSame('7891000100103', $feijao->fresh()->barcode);
    }
}
