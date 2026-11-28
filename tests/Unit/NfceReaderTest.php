<?php

namespace Tests\Unit;

use App\Services\Nfce\NfceReader;
use RuntimeException;
use Tests\TestCase;

class NfceReaderTest extends TestCase
{
    public function test_le_itens_loja_data_e_total_do_layout_padrao(): void
    {
        $dados = (new NfceReader)->parse(file_get_contents(base_path('tests/Fixtures/nfce-consulta.html')));

        $this->assertSame('MERCADO EXEMPLO DE TESTE LTDA', $dados['store']);
        $this->assertSame('00000000000191', $dados['cnpj']);
        $this->assertSame('2026-11-20 18:42:10', $dados['date']->format('Y-m-d H:i:s'));
        $this->assertSame(25.94, $dados['total']);
        $this->assertSame('35261100000000000191650010000000011000000019', $dados['access_key']);

        $this->assertCount(2, $dados['items']);
        $this->assertSame(['name' => 'ARROZ TESTE T1 5KG', 'code' => '7890000000017', 'quantity' => 2.0, 'unit' => 'un', 'unit_price' => 10.5, 'total' => 21.0], $dados['items'][0]);
        $this->assertSame('kg', $dados['items'][1]['unit']);
        $this->assertSame(1.235, $dados['items'][1]['quantity']);
    }

    public function test_html_desconhecido_nao_quebra(): void
    {
        $dados = (new NfceReader)->parse('<html><body><p>Outro layout</p></body></html>');

        $this->assertSame([], $dados['items']);
        $this->assertNull($dados['total']);
    }

    public function test_extrai_chave_do_qr_code(): void
    {
        $r = new NfceReader;
        $chave = '35261100000000000191650010000000011000000019';

        $this->assertSame($chave, $r->accessKey("https://www.nfce.fazenda.sp.gov.br/NFCeConsultaPublica/Paginas/ConsultaQRCode.aspx?p={$chave}|2|1|1|ABC"));
        $this->assertNull($r->accessKey('https://exemplo.gov.br/nfce?p=123'));
    }

    public function test_so_aceita_sites_gov_br(): void
    {
        $r = new NfceReader;

        $this->assertSame('https://www.sefaz.rs.gov.br/NFCE/x?p=1', $r->validateUrl(' https://www.sefaz.rs.gov.br/NFCE/x?p=1 '));

        foreach (['https://gov.br.malicioso.com/nfce', 'http://localhost/nfce', 'file:///etc/passwd', 'texto qualquer'] as $url) {
            try {
                $r->validateUrl($url);
                $this->fail("Deveria recusar {$url}");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
