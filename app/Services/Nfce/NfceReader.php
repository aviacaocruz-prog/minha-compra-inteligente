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
 * layout da consulta resumida usado pela maioria dos estados (tabela "tabResult"),
 * o de Minas Gerais (portalsped) e, por fim, tenta achar os itens linha a linha
 * em qualquer tabela. Se nada der certo, o controlador pode pedir à IA para ler o
 * texto da página, ou o usuário lança os itens na tela de revisão.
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
        $dados['text'] = mb_substr($this->pageText($resposta->body()), 0, 60000);
        $dados['captcha'] = $dados['items'] === [] && $this->needsHuman($resposta->body());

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

        if ($itens === []) {
            $itens = $this->genericRows($xp);
        }

        $conteudo = $this->clean($doc->textContent ?? '');

        $loja = $texto("//*[@id='u20' or contains(@class,'txtTopo')]");
        if ($loja === '') {
            // Minas Gerais: nome do emitente no cabeçalho da tabela, em <h4>.
            $loja = $texto('//th//h4 | //h4');
        }
        if (preg_match('/nota fiscal|consumidor eletr|visualiza|fazenda/iu', $loja)) {
            $loja = '';
        }
        $cnpj = preg_match('/CNPJ:?\s*([\d.\/-]{14,18})/', $conteudo, $m) ? preg_replace('/\D/', '', $m[1]) : null;
        $data = (preg_match('/Emiss[ãa]o:?\s*(\d{2}\/\d{2}\/\d{4})\s*(\d{2}:\d{2}(:\d{2})?)?/u', $conteudo, $m)
            || preg_match('/(\d{2}\/\d{2}\/\d{4})\s+(\d{2}:\d{2}(:\d{2})?)/u', $conteudo, $m))
            ? Carbon::createFromFormat('d/m/Y H:i:s', $m[1].' '.(isset($m[2]) && $m[2] !== '' ? (strlen($m[2]) === 5 ? $m[2].':00' : $m[2]) : '12:00:00'))
            : null;
        $total = $this->number($texto("//span[contains(@class,'totalNumb') and contains(@class,'txtMax')]"))
            ?? (preg_match('/Valor a pagar R\$:?\s*(?:R\$)?\s*([\d.,]+)/u', $conteudo, $m) ? $this->number($m[1]) : null);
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

    /**
     * Outros layouts (Minas Gerais e parecidos): cada linha de tabela com
     * "Qtde" e "Valor total" é um item. O nome vem em <h7>/<b> ou antes de "(Código".
     *
     * @return list<array{name: string, code: ?string, quantity: float, unit: string, unit_price: float, total: float}>
     */
    private function genericRows(DOMXPath $xp): array
    {
        $itens = [];
        foreach ($xp->query('//tr') as $tr) {
            if ($xp->query('.//tr', $tr)->length > 0) {
                continue; // só linhas "folha"
            }
            $linha = $this->clean($tr->textContent ?? '');
            if (! preg_match('/Qtde\.?(?:\s*total\s*de\s*[íi]tens)?\s*:?\s*([\d.,]+)/iu', $linha, $mq)) {
                continue;
            }
            $qtd = $this->number($mq[1]);
            $total = preg_match('/(?:Valor\s*total|Vl\.?\s*Total)\s*(?:R\$)?\s*:?\s*(?:R\$)?\s*([\d.,]+)/iu', $linha, $mt) ? $this->number($mt[1]) : null;
            $unit = preg_match('/Vl\.?\s*Unit\.?\s*:?\s*(?:R\$)?\s*([\d.,]+)/iu', $linha, $mu) ? $this->number($mu[1]) : null;
            if (! $qtd || ($total === null && $unit === null)) {
                continue;
            }

            $nome = $this->clean(($xp->query('.//h7 | .//b | .//strong | .//*[contains(@class,"txtTit")]', $tr)?->item(0))?->textContent ?? '');
            if ($nome === '' || preg_match('/^(Qtde|UN|Valor|Vl)/iu', $nome)) {
                $nome = $this->clean(preg_split('/\(?\s*C[óo]d(?:igo)?\.?\s*:|Qtde/iu', $linha)[0] ?? '');
            }
            if ($nome === '') {
                continue;
            }

            $codigo = preg_match('/C[óo]d(?:igo)?\.?\s*:?\s*(\d{1,14})/iu', $linha, $mc) ? $mc[1] : null;
            $unidade = preg_match('/\bUN\s*:\s*([A-Za-z]{1,6})/u', $linha, $mn) ? $mn[1] : 'un';

            $unit ??= round($total / max($qtd, 0.001), 2);
            $total ??= round($unit * $qtd, 2);

            $itens[] = [
                'name' => mb_substr($nome, 0, 120),
                'code' => $codigo,
                'quantity' => $qtd,
                'unit' => $this->unit($unidade),
                'unit_price' => $unit,
                'total' => $total,
            ];
        }

        return $itens;
    }

    /**
     * O site pede "Não sou um robô" (reCAPTCHA) antes de mostrar a nota, como o de Minas Gerais.
     * O servidor não passa disso: a pessoa abre a nota no navegador e cola o texto no app.
     */
    public function needsHuman(string $html): bool
    {
        return (bool) preg_match('/recaptcha|g-recaptcha|n[ãa]o sou um rob[ôo]/iu', $html);
    }

    /**
     * Lê o texto copiado da página da nota (Selecionar tudo + Copiar no navegador).
     * Cada item termina no seu valor total ("Valor total R$: R$ 4,25" ou "Vl. Total 4,25");
     * antes disso vêm o nome, "(Código: ...)", "Qtde ..." e "UN: ...".
     *
     * @return array{access_key: ?string, store: ?string, cnpj: ?string, date: ?Carbon, total: ?float, items: list<array{name: string, code: ?string, quantity: float, unit: string, unit_price: float, total: float}>}
     */
    public function parseText(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\u{00A0}", "\t"], ["\n", "\n", ' ', ' '], $texto);
        $texto = preg_replace('/[ ]+/u', ' ', $texto) ?? $texto;

        $fimItem = '/(?:Valor\s+total|Vl\.?\s*Total)\s*(?:R\$)?\s*:?\s*(?:R\$)?\s*([\d.]*\d,\d{2}|\d+\.\d{2}(?!\d))/iu';
        preg_match_all($fimItem, $texto, $fins, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        $itens = [];
        $inicio = 0;
        foreach ($fins as $fim) {
            $bloco = substr($texto, $inicio, $fim[0][1] - $inicio);
            $inicio = $fim[0][1] + strlen($fim[0][0]);

            if (! preg_match('/Qtde\.?(?:\s*total\s*de\s*[íi]tens)?\s*:?\s*([\d.,]+)/iu', $bloco, $q, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $qtd = $this->number($q[1][0]);
            $total = $this->number($fim[1][0]);
            if (! $qtd || $total === null) {
                continue;
            }

            $antes = substr($bloco, 0, $q[0][1]);
            $codigo = preg_match('/\(?\s*C[óo]d(?:igo)?\.?\s*:?\s*([\w.-]+)\s*\)?/iu', $antes, $c) ? $c[1] : null;
            $antes = preg_replace('/\(?\s*C[óo]d(?:igo)?\.?\s*:?\s*[\w.-]*\s*\)?/iu', "\n", $antes) ?? $antes;
            $linhas = array_values(array_filter(array_map('trim', explode("\n", $antes)), fn ($l) => $l !== ''
                && ! preg_match('/^(R\$|Vl\.|UN:|Qtde|Valor|Total|Descri[çc][ãa]o|C[óo]digo)/iu', $l)
                && preg_match('/\p{L}{2}/u', $l)));
            $nome = $this->clean((string) end($linhas));
            if ($nome === '') {
                continue;
            }

            $resto = substr($bloco, $q[0][1]);
            // Sem "UN:" é o resumo da nota ("Qtde total de itens ... Valor total"), não um item.
            if (! preg_match('/\bUN\s*:\s*([A-Za-z]{1,6})/u', $resto, $u)) {
                continue;
            }
            $unidade = $u[1];
            $unit = preg_match('/Vl\.?\s*Unit\.?\s*:?\s*(?:R\$)?\s*([\d.,]+)/iu', $resto, $v) ? $this->number($v[1]) : null;

            $itens[] = [
                'name' => mb_substr($nome, 0, 120),
                'code' => $codigo,
                'quantity' => $qtd,
                'unit' => $this->unit($unidade),
                'unit_price' => $unit ?? round($total / max($qtd, 0.001), 2),
                'total' => $total,
            ];
        }

        $linhas = array_values(array_filter(array_map('trim', explode("\n", $texto)), fn ($l) => $l !== ''));
        $loja = null;
        foreach ($linhas as $i => $linha) {
            if (preg_match('/CNPJ/i', $linha)) {
                $antes = trim(preg_replace('/CNPJ.*$/isu', '', $linha) ?? '');
                $loja = $antes !== '' ? $antes : ($linhas[$i - 1] ?? null);
                break;
            }
        }
        if ($loja !== null && preg_match('/nota fiscal|consumidor eletr|visualiza|fazenda/iu', $loja)) {
            $loja = null;
        }

        $plano = $this->clean($texto);
        $cnpj = preg_match('/CNPJ:?\s*([\d.\/-]{14,18})/', $plano, $m) ? preg_replace('/\D/', '', $m[1]) : null;
        $data = preg_match('/(\d{2}\/\d{2}\/\d{4})\s+(\d{2}:\d{2}(:\d{2})?)/u', $plano, $m)
            ? Carbon::createFromFormat('d/m/Y H:i:s', $m[1].' '.(strlen($m[2]) === 5 ? $m[2].':00' : $m[2]))
            : (preg_match('/(\d{2}\/\d{2}\/\d{4})/', $plano, $m) ? Carbon::createFromFormat('d/m/Y H:i:s', $m[1].' 12:00:00') : null);
        $total = preg_match('/Valor\s+a\s+pagar\s*(?:R\$)?\s*:?\s*(?:R\$)?\s*([\d.,]+)/iu', $plano, $m) ? $this->number($m[1]) : null;
        $chave = preg_match('/(?<!\d)(\d{4}\s?){11}(?!\d)/', $plano, $m) ? preg_replace('/\D/', '', $m[0]) : null;

        return [
            'access_key' => $chave && strlen($chave) === 44 ? $chave : null,
            'store' => $loja ? mb_substr($this->clean($loja), 0, 80) : null,
            'cnpj' => $cnpj && strlen($cnpj) === 14 ? $cnpj : null,
            'date' => $data,
            'total' => $total,
            'items' => $itens,
        ];
    }

    /** Texto visível da página (sem scripts), para a IA ler quando o layout é desconhecido. */
    private function pageText(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<(br|/tr|/p|/div|/li|/h\d)\b[^>]*>#i', "\n", $html) ?? $html;

        return trim(preg_replace("/[ \t]+/", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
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
