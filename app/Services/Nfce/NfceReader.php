<?php

namespace App\Services\Nfce;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lê a consulta pública da NFC-e a partir da URL do QR Code do cupom.
 *
 * Só acessa endereços oficiais das Secretarias da Fazenda (*.gov.br). Entende o
 * layout da consulta resumida usado pela maioria dos estados (tabela "tabResult").
 * Quando o layout do estado for diferente, o usuário lança os itens na tela de revisão.
 */
class NfceReader
{
    /**
     * @return array{access_key: ?string, store: ?string, cnpj: ?string, date: ?Carbon, total: ?float, items: list<array{name: string, code: ?string, quantity: float, unit: string, unit_price: float, total: float}>}
     */
    public function read(string $url): array
    {
        $url = $this->validateUrl($url);

        try {
            $resposta = Http::timeout(20)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Mobile Safari/537.36',
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                ])
                ->get($url);
        } catch (\Throwable) {
            throw new RuntimeException('Não foi possível acessar o site da Secretaria da Fazenda agora. Tente de novo em alguns minutos.');
        }

        if (! $resposta->successful()) {
            throw new RuntimeException('O site da Secretaria da Fazenda não respondeu (erro '.$resposta->status().'). Tente de novo mais tarde.');
        }

        $dados = $this->parse($resposta->body());
        $dados['access_key'] = $this->accessKey($url) ?? $dados['access_key'];

        return $dados;
    }

    public function validateUrl(string $url): string
    {
        $url = trim($url);
        $partes = parse_url($url);
        $host = strtolower($partes['host'] ?? '');

        if (! in_array($partes['scheme'] ?? '', ['http', 'https'], true) || ! str_ends_with($host, '.gov.br')) {
            throw new RuntimeException('Este não parece ser o QR Code de uma NFC-e. O endereço precisa ser de um site .gov.br da Secretaria da Fazenda.');
        }

        return $url;
    }

    /**
     * Chave de acesso de 44 dígitos que vem no parâmetro "p" (ou "chNFe") do QR Code.
     */
    public function accessKey(string $texto): ?string
    {
        $query = [];
        parse_str((string) parse_url($texto, PHP_URL_QUERY), $query);

        foreach (['p', 'chNFe', 'chave'] as $param) {
            if (isset($query[$param]) && preg_match('/(\d{44})/', (string) $query[$param], $m)) {
                return $m[1];
            }
        }

        return preg_match('/(?<!\d)(\d{44})(?!\d)/', $texto, $m) ? $m[1] : null;
    }

    /**
     * @return array{access_key: ?string, store: ?string, cnpj: ?string, date: ?Carbon, total: ?float, items: list<array{name: string, code: ?string, quantity: float, unit: string, unit_price: float, total: float}>}
     */
    public function parse(string $html): array
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);

        $texto = fn (string $q, $ctx = null) => $this->clean(($xp->query($q, $ctx)?->item(0))?->textContent ?? '');

        $itens = [];
        foreach ($xp->query("//table[@id='tabResult']//tr") as $tr) {
            $nome = $texto(".//span[contains(concat(' ', normalize-space(@class), ' '), ' txtTit ')][1]", $tr);
            if ($nome === '') {
                continue;
            }

            $codigo = $this->after($texto(".//span[contains(@class,'RCod')]", $tr), 'Código:');
            $qtd = $this->number($this->after($texto(".//span[contains(@class,'Rqtd')]", $tr), 'Qtde.:'));
            $unidade = $this->after($texto(".//span[contains(@class,'RUN')]", $tr), 'UN:');
            $unit = $this->number($this->after($texto(".//span[contains(@class,'RvlUnit')]", $tr), 'Vl. Unit.:'));
            $total = $this->number($texto(".//span[contains(@class,'valor')]", $tr));

            if ($qtd === null || ($unit === null && $total === null)) {
                continue;
            }

            $unit ??= round($total / max($qtd, 0.001), 2);
            $total ??= round($unit * $qtd, 2);

            $itens[] = [
                'name' => $nome,
                'code' => $codigo !== '' ? rtrim($codigo, ') ') : null,
                'quantity' => $qtd,
                'unit' => $this->unit($unidade),
                'unit_price' => $unit,
                'total' => $total,
            ];
        }

        $conteudo = $this->clean($doc->textContent ?? '');

        $loja = $texto("//*[@id='u20' or contains(@class,'txtTopo')]");
        $cnpj = preg_match('/CNPJ:?\s*([\d.\/-]{14,18})/', $conteudo, $m) ? preg_replace('/\D/', '', $m[1]) : null;
        $data = preg_match('/Emiss[ãa]o:?\s*(\d{2}\/\d{2}\/\d{4})\s*(\d{2}:\d{2}(:\d{2})?)?/u', $conteudo, $m)
            ? Carbon::createFromFormat('d/m/Y H:i:s', $m[1].' '.(isset($m[2]) && $m[2] !== '' ? (strlen($m[2]) === 5 ? $m[2].':00' : $m[2]) : '12:00:00'))
            : null;
        $total = $this->number($texto("//span[contains(@class,'totalNumb') and contains(@class,'txtMax')]"))
            ?? (preg_match('/Valor a pagar R\$:?\s*([\d.,]+)/u', $conteudo, $m) ? $this->number($m[1]) : null);
        $chave = preg_match('/(\d{4}\s?){11}/', $conteudo, $m) ? preg_replace('/\D/', '', $m[0]) : null;

        return [
            'access_key' => $chave && strlen($chave) === 44 ? $chave : null,
            'store' => $loja !== '' ? $loja : null,
            'cnpj' => $cnpj && strlen($cnpj) === 14 ? $cnpj : null,
            'date' => $data,
            'total' => $total,
            'items' => $itens,
        ];
    }

    private function clean(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $s)));
    }

    private function after(string $s, string $rotulo): string
    {
        $pos = mb_stripos($s, $rotulo);

        return trim($pos === false ? $s : mb_substr($s, $pos + mb_strlen($rotulo)), " \t:()");
    }

    private function number(?string $s): ?float
    {
        if ($s === null || ! preg_match('/-?[\d.]*\d(,\d+)?/', $s, $m)) {
            return null;
        }

        return parse_decimal($m[0]);
    }

    private function unit(string $u): string
    {
        $u = strtolower(trim($u));

        return match (true) {
            in_array($u, ['kg', 'kgs', 'quilo'], true) => 'kg',
            in_array($u, ['g', 'gr'], true) => 'g',
            in_array($u, ['l', 'lt', 'lts', 'litro'], true) => 'l',
            $u === 'ml' => 'ml',
            in_array($u, ['pc', 'pct', 'pt', 'pacote'], true) => 'pct',
            in_array($u, ['cx', 'caixa'], true) => 'cx',
            in_array($u, ['dz', 'duzia'], true) => 'dz',
            default => 'un',
        };
    }
}
