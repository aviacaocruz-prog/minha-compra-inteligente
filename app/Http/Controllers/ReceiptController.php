<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Services\Ai\Assistant;
use App\Services\Ai\Prompts;
use App\Services\Ai\Schemas;
use App\Services\Nfce\NfceReader;
use App\Services\Nfce\ProductMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Cupom fiscal: lê a NFC-e pelo QR Code, mostra os itens para revisão e só então
 * registra a despesa e atualiza o estoque.
 */
class ReceiptController extends Controller
{
    private const SESSAO = 'cupom_rascunho';

    public function create(Request $request, Assistant $ia): View
    {
        return view('receipts.create', [
            'iaAtiva' => $ia->enabled(),
            'colarUrl' => $request->session()->get('cupom_colar_url'),
        ]);
    }

    /**
     * Foto de um cupom em papel: a IA transcreve os itens e tudo vai para a revisão.
     */
    public function photo(Request $request, Assistant $ia): RedirectResponse
    {
        $request->validate([
            'foto' => ['required', 'file', 'max:12288', 'mimetypes:'.implode(',', Assistant::TIPOS_ACEITOS)],
        ], [
            'foto.required' => 'Escolha ou tire uma foto do cupom.',
            'foto.mimetypes' => 'Envie uma foto (JPG, PNG ou WEBP) ou um PDF.',
            'foto.max' => 'A foto pode ter no máximo 12 MB.',
        ]);

        @set_time_limit(180);

        try {
            $lido = $ia->json(Prompts::receipt(), Schemas::receipt(), [$request->file('foto')]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['foto' => $e->getMessage()]);
        }

        $itens = $this->cleanAiItems($lido['items'] ?? []);

        if (empty($lido['legivel']) && $itens === []) {
            return back()->withErrors(['foto' => 'Não consegui ler um cupom nesta foto. Tente com mais luz, sem dobras e com o cupom inteiro no quadro.']);
        }

        $data = null;
        if (! empty($lido['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $lido['date'])) {
            $data = Carbon::parse($lido['date']);
            $data = $data->isFuture() ? null : $data;
        }

        $cnpj = preg_replace('/\D/', '', (string) ($lido['cnpj'] ?? ''));

        $this->saveDraft([
            'source' => 'foto',
            'access_key' => null,
            'store' => $lido['store'] ? mb_substr(trim($lido['store']), 0, 80) : null,
            'cnpj' => strlen($cnpj) === 14 ? $cnpj : null,
            'date' => $data ?? now(),
            'total' => isset($lido['total']) ? round((float) $lido['total'], 2) : null,
            'items' => $itens,
        ]);

        return redirect()->route('compras.cupom.revisar')->with('status', count($itens).' itens lidos da foto. Confira com o cupom antes de salvar: a leitura pode errar.');
    }

    public function read(Request $request, NfceReader $reader, Assistant $ia): RedirectResponse
    {
        $request->validate(['url' => ['required', 'string', 'max:1000']], [], ['url' => 'o endereço do QR Code']);

        try {
            $url = $reader->validateUrl($request->input('url'));
            $chave = $reader->accessKey($url);

            if ($chave && ($existente = Purchase::where('access_key', $chave)->first())) {
                return redirect()->route('compras.compras.show', $existente)
                    ->with('status', 'Este cupom já foi lançado. Nada foi duplicado.');
            }

            $dados = $reader->read($url);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        if ($dados['access_key'] && Purchase::where('access_key', $dados['access_key'])->exists()) {
            return back()->withErrors(['url' => 'Este cupom já foi lançado.']);
        }

        // Site com "Não sou um robô" (Minas Gerais): a pessoa abre a nota e cola o texto aqui.
        if (! empty($dados['captcha'])) {
            session(['cupom_colar_url' => $url]);

            return redirect()->route('compras.cupom')->with('status', 'O site da Fazenda do seu estado pede "Não sou um robô" antes de mostrar a nota. Siga os passos abaixo para colar os itens.');
        }
        unset($dados['captcha']);

        // Layout de estado que o app não conhece: pede à IA para ler o texto da página.
        $pelaIa = false;
        if ($dados['items'] === [] && ($dados['text'] ?? '') !== '' && $ia->enabled()) {
            @set_time_limit(180);
            try {
                $lido = $ia->json(Prompts::receiptPage($dados['text']), Schemas::receipt(), [], 16000);
                $dados['items'] = $this->cleanAiItems($lido['items'] ?? []);
                $dados['store'] ??= isset($lido['store']) ? mb_substr(trim((string) $lido['store']), 0, 80) : null;
                $dados['total'] ??= isset($lido['total']) ? round((float) $lido['total'], 2) : null;
                $pelaIa = $dados['items'] !== [];
            } catch (RuntimeException) {
                // segue para o lançamento manual
            }
        }
        unset($dados['text']);

        $this->saveDraft($dados);

        $mensagem = match (true) {
            $pelaIa => count($dados['items']).' itens lidos (com ajuda da IA). Confira com o cupom antes de salvar.',
            count($dados['items']) > 0 => count($dados['items']).' itens lidos. Confira antes de salvar.',
            default => 'Não consegui ler os itens deste cupom (o site do seu estado usa outro formato). Você pode lançar os itens abaixo ou usar "Foto do cupom".',
        };

        return redirect()->route('compras.cupom.revisar')->with('status', $mensagem);
    }

    /**
     * Texto da nota copiado do site da Fazenda (Selecionar tudo + Copiar), para sites com reCAPTCHA.
     */
    public function paste(Request $request, NfceReader $reader, Assistant $ia): RedirectResponse
    {
        $request->validate(['texto' => ['required', 'string', 'max:100000']], [
            'texto.required' => 'Cole aqui o texto da página da nota.',
        ]);

        $texto = (string) $request->input('texto');
        $dados = $reader->parseText($texto);
        $url = (string) $request->session()->get('cupom_colar_url', '');
        $dados['access_key'] ??= $url !== '' ? $reader->accessKey($url) : null;

        if ($dados['access_key'] && ($existente = Purchase::where('access_key', $dados['access_key'])->first())) {
            $request->session()->forget('cupom_colar_url');

            return redirect()->route('compras.compras.show', $existente)->with('status', 'Este cupom já foi lançado. Nada foi duplicado.');
        }

        $pelaIa = false;
        if ($dados['items'] === [] && $ia->enabled()) {
            @set_time_limit(180);
            try {
                $lido = $ia->json(Prompts::receiptPage(mb_substr($texto, 0, 60000)), Schemas::receipt(), [], 16000);
                $dados['items'] = $this->cleanAiItems($lido['items'] ?? []);
                $dados['store'] ??= isset($lido['store']) ? mb_substr(trim((string) $lido['store']), 0, 80) : null;
                $dados['total'] ??= isset($lido['total']) ? round((float) $lido['total'], 2) : null;
                $pelaIa = $dados['items'] !== [];
            } catch (RuntimeException) {
                // segue para a mensagem abaixo
            }
        }

        if ($dados['items'] === []) {
            return back()->withInput()->withErrors(['texto' => 'Não encontrei produtos nesse texto. Confira se a lista de produtos da nota estava aberta na tela quando você copiou.']);
        }

        if ($dados['date'] instanceof Carbon && $dados['date']->isFuture()) {
            $dados['date'] = null;
        }
        $dados['source'] = 'nfce';
        $dados['date'] ??= now();
        $request->session()->forget('cupom_colar_url');
        $this->saveDraft($dados);

        return redirect()->route('compras.cupom.revisar')->with('status', count($dados['items']).' itens lidos'.($pelaIa ? ' (com ajuda da IA)' : '').'. Confira com o cupom antes de salvar.');
    }

    public function manual(): RedirectResponse
    {
        $this->saveDraft(['source' => 'manual', 'access_key' => null, 'store' => null, 'cnpj' => null, 'date' => now(), 'total' => null, 'items' => []]);

        return redirect()->route('compras.cupom.revisar');
    }

    public function review(Request $request): View|RedirectResponse
    {
        $rascunho = $request->session()->get(self::SESSAO);

        if (! $rascunho) {
            return redirect()->route('compras.cupom');
        }

        $matcher = new ProductMatcher;
        $itens = collect($rascunho['items'])->map(function ($item) use ($matcher) {
            $produto = $matcher->match($item['name'], $item['code'] ?? null);
            $item['match'] = $produto?->id;

            return $item;
        });

        return view('receipts.review', [
            'rascunho' => $rascunho,
            'itens' => $itens,
            'produtos' => Product::orderBy('name')->get(['id', 'name', 'unit']),
            'lojas' => Store::orderBy('name')->pluck('name'),
            'somaItens' => round($itens->sum('total'), 2),
            // Nota de sacolão: produtos novos já vão para Hortifrúti (e para a lista do sacolão).
            'localPadrao' => match ($this->storeKind($rascunho['store'] ?? null)) {
                'sacolao' => 'geladeira',
                'acougue' => 'freezer',
                default => 'despensa',
            },
        ]);
    }

    /** Tipo de loja da nota (sacolão, açougue ou mercado), pelo cadastro ou pelo nome. */
    private function storeKind(?string $nome): string
    {
        $nome = trim((string) $nome);
        if ($nome === '') {
            return 'mercado';
        }
        $tipo = Store::whereRaw('LOWER(name) = ?', [mb_strtolower($nome)])->value('type');
        if (in_array($tipo, ['sacolao', 'acougue'], true)) {
            return $tipo;
        }

        $ascii = Str::ascii($nome);

        return match (true) {
            (bool) preg_match('/acougue|casa de carne|carnes|boutique de carne|frigorifico/i', $ascii) => 'acougue',
            (bool) preg_match('/sacol|hortifr|horti fr|verdur|feira|quitand|frutas/i', $ascii) => 'sacolao',
            default => 'mercado',
        };
    }

    public function store(Request $request): RedirectResponse
    {
        $rascunho = $request->session()->get(self::SESSAO);
        abort_unless($rascunho, 410, 'O rascunho do cupom expirou. Leia o QR Code de novo.');

        $data = $request->validate([
            'store_name' => ['nullable', 'string', 'max:80'],
            'purchased_at' => ['required', 'date', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.incluir' => ['nullable', 'boolean'],
            'items.*.name' => ['required_with:items.*.incluir', 'nullable', 'string', 'max:120'],
            'items.*.quantity' => ['nullable', 'string', 'max:12'],
            'items.*.unit' => ['nullable', Rule::in(array_keys(Product::UNITS))],
            'items.*.unit_price' => ['nullable', 'string', 'max:16'],
            'items.*.destino' => ['nullable', 'string', 'max:20'],
            'items.*.local' => ['nullable', Rule::in(array_keys(Product::LOCATIONS))],
            'items.*.code' => ['nullable', 'string', 'max:32'],
        ], [
            'items.required' => 'Inclua pelo menos um item.',
        ], ['purchased_at' => 'a data da compra']);

        $linhas = [];
        $erros = [];
        foreach ($data['items'] as $i => $item) {
            if (empty($item['incluir']) || trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }
            $qtd = parse_decimal($item['quantity'] ?? null);
            $preco = parse_brl($item['unit_price'] ?? null);
            if ($qtd === null || $qtd <= 0) {
                $erros["items.$i.quantity"] = 'Quantidade inválida em "'.$item['name'].'".';
            }
            if ($preco === null || $preco < 0) {
                $erros["items.$i.unit_price"] = 'Preço inválido em "'.$item['name'].'".';
            }
            $linhas[] = $item + ['qtd' => $qtd, 'preco' => $preco];
        }

        if ($linhas === []) {
            $erros['items'] = 'Marque pelo menos um item para salvar.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        $chave = $rascunho['access_key'] ?? null;
        if ($chave && Purchase::where('access_key', $chave)->exists()) {
            $request->session()->forget(self::SESSAO);

            return redirect()->route('compras')->withErrors(['code' => 'Este cupom já foi lançado.']);
        }

        $tipoLoja = $this->storeKind($data['store_name'] ?? null);

        $purchase = DB::transaction(function () use ($data, $linhas, $rascunho, $chave, $request, $tipoLoja) {
            $store = Store::findOrCreateByName($data['store_name'] ?? null);
            if ($store && ! $store->cnpj && ! empty($rascunho['cnpj'])) {
                $store->update(['cnpj' => $rascunho['cnpj']]);
            }

            $quando = Carbon::parse($data['purchased_at']);
            if (! empty($rascunho['date']) && Carbon::parse($rascunho['date'])->isSameDay($quando)) {
                $quando = Carbon::parse($rascunho['date']);
            } else {
                $quando->setTime(12, 0);
            }

            $purchase = Purchase::create([
                'store_id' => $store?->id,
                'user_id' => $request->user()->id,
                'purchased_at' => $quando,
                'total' => 0,
                'source' => $rascunho['source'] ?? 'nfce',
                'access_key' => $chave,
            ]);

            $total = 0.0;
            foreach ($linhas as $l) {
                $produto = null;
                $unidade = $l['unit'] ?? 'un';

                if (ctype_digit((string) ($l['destino'] ?? ''))) {
                    $produto = Product::find((int) $l['destino']);
                } elseif (($l['destino'] ?? '') === 'novo') {
                    $produto = Product::create([
                        'name' => mb_convert_case(mb_strtolower(trim($l['name'])), MB_CASE_TITLE),
                        'location' => $l['local'] ?? 'despensa',
                        'buy_at' => $tipoLoja,
                        'unit' => $unidade,
                        'barcode' => Product::gtin($l['code'] ?? null),
                        'quantity' => 0,
                        'min_quantity' => 0,
                    ]);
                }

                $linha = round($l['preco'] * $l['qtd'], 2);
                $total += $linha;

                $purchase->items()->create([
                    'product_id' => $produto?->id,
                    'name' => trim($l['name']),
                    'quantity' => $l['qtd'],
                    'unit' => $produto?->unit ?? $unidade,
                    'unit_price' => $l['preco'],
                    'total' => $linha,
                ]);

                if ($produto) {
                    $produto->moveStock($l['qtd'], 'compra', 'Cupom'.($store ? ' de '.$store->name : ''));
                    $extra = [];
                    // Produto que já existia sem código: aproveita o código de barras da nota.
                    if (! $produto->barcode && ($gtin = Product::gtin($l['code'] ?? null))) {
                        $extra['barcode'] = $gtin;
                    }
                    $produto->forceFill(['last_price' => $l['preco'], 'last_store_id' => $store?->id] + $extra)->save();
                }
            }

            $purchase->update(['total' => round($total, 2)]);

            return $purchase;
        });

        $request->session()->forget(self::SESSAO);

        return redirect()->route('compras.compras.show', $purchase)
            ->with('status', 'Cupom salvo: '.brl($purchase->total).'. Despesa registrada e estoque atualizado.');
    }

    public function discard(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSAO);

        return redirect()->route('compras')->with('status', 'Leitura do cupom descartada.');
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    /** Itens devolvidos pela IA, validados e no formato do rascunho. */
    private function cleanAiItems(array $itens): array
    {
        return collect($itens)
            ->filter(fn ($i) => trim((string) ($i['name'] ?? '')) !== '' && (float) ($i['quantity'] ?? 0) > 0 && (float) ($i['unit_price'] ?? -1) >= 0)
            ->map(fn ($i) => [
                'name' => mb_substr(trim($i['name']), 0, 120),
                'code' => $i['code'] ?? null,
                'quantity' => round((float) $i['quantity'], 3),
                'unit' => array_key_exists($i['unit'] ?? '', Product::UNITS) ? $i['unit'] : 'un',
                'unit_price' => round((float) $i['unit_price'], 2),
                'total' => round((float) ($i['total'] ?? 0), 2),
            ])->values()->all();
    }

    private function saveDraft(array $dados): void
    {
        $dados['date'] = $dados['date'] instanceof Carbon ? $dados['date']->toIso8601String() : $dados['date'];
        session([self::SESSAO => $dados]);
    }
}
