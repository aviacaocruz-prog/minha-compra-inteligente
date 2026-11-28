<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\Store;
use App\Notifications\Aviso;
use App\Services\Ai\Assistant;
use App\Services\Ai\Prompts;
use App\Services\Ai\Schemas;
use App\Services\Nfce\ProductMatcher;
use App\Services\Notifier;
use App\Services\OfferEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Ofertas de encartes e promoções, sempre com o preço anunciado pela loja,
 * comparadas com o histórico de preços da própria família.
 */
class OfferController extends Controller
{
    private const SESSAO = 'encarte_rascunho';

    public const FILTROS = ['todas' => 'Em vigor', 'vantajosas' => 'Vantajosas', 'encerradas' => 'Encerradas'];

    public function index(Request $request, OfferEvaluator $avaliador, Assistant $ia): View
    {
        $filtro = array_key_exists($request->query('filtro'), self::FILTROS) ? $request->query('filtro') : 'todas';

        $ofertas = Offer::with(['store', 'product'])
            ->when($filtro === 'encerradas', fn ($q) => $q->expired(), fn ($q) => $q->active())
            ->orderBy('valid_until')->latest('id')
            ->limit(300)
            ->get();

        $vereditos = $avaliador->evaluate($ofertas);

        $precisa = $this->neededProductIds();

        $ofertas = $ofertas
            ->when($filtro === 'vantajosas', fn ($c) => $c->filter(fn ($o) => OfferEvaluator::isGood($vereditos[$o->id])))
            ->sortBy(fn (Offer $o) => [
                OfferEvaluator::isGood($vereditos[$o->id]) ? 0 : 1,
                $o->product_id && $precisa->contains($o->product_id) ? 0 : 1,
                $o->valid_until?->timestamp ?? PHP_INT_MAX,
            ])->values();

        $vantajosas = Offer::active()->get()->pipe(fn ($c) => $avaliador->evaluate($c))->filter(fn ($v) => OfferEvaluator::isGood($v))->count();

        return view('offers.index', [
            'ofertas' => $ofertas,
            'vereditos' => $vereditos,
            'precisa' => $precisa,
            'filtro' => $filtro,
            'vantajosas' => $vantajosas,
            'produtos' => Product::orderBy('name')->get(['id', 'name', 'unit']),
            'iaAtiva' => $ia->enabled(),
        ]);
    }

    public function create(Assistant $ia): View
    {
        return view('offers.create', [
            'iaAtiva' => $ia->enabled(),
            'produtos' => Product::orderBy('name')->get(['id', 'name', 'unit']),
            'lojas' => Store::orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request, OfferEvaluator $avaliador, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'store_name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'string', 'max:16'],
            'unit' => ['required', Rule::in(array_keys(Product::UNITS))],
            'size' => ['nullable', 'string', 'max:40'],
            'conditions' => ['nullable', 'string', 'max:200'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'product_id' => ['nullable', 'integer'],
        ], [], ['name' => 'o produto', 'store_name' => 'a loja', 'price' => 'o preço', 'valid_until' => 'a validade']);

        $preco = parse_brl($data['price']);
        if ($preco === null || $preco <= 0) {
            throw ValidationException::withMessages(['price' => 'Informe o preço anunciado, por exemplo 12,90.']);
        }

        $oferta = Offer::create([
            'store_id' => Store::findOrCreateByName($data['store_name'])?->id,
            'product_id' => $this->ownProductId($data['product_id'] ?? null),
            'created_by' => $request->user()->id,
            'name' => trim($data['name']),
            'size' => $data['size'] ?? null,
            'price' => $preco,
            'unit' => $data['unit'],
            'conditions' => $data['conditions'] ?? null,
            'valid_until' => $data['valid_until'] ?? null,
            'source' => 'manual',
        ]);

        $this->notifyGoodOffers(collect([$oferta]), $avaliador, $notifier, $request);

        return redirect()->route('ofertas')->with('status', 'Oferta cadastrada.');
    }

    /**
     * Foto ou PDF de um encarte: a IA lista os produtos e preços para revisão.
     */
    public function import(Request $request, Assistant $ia): RedirectResponse
    {
        $request->validate([
            'arquivo' => ['required', 'file', 'max:20480', 'mimetypes:'.implode(',', Assistant::TIPOS_ACEITOS)],
        ], [
            'arquivo.required' => 'Escolha a foto ou o PDF do encarte.',
            'arquivo.mimetypes' => 'Envie uma foto (JPG, PNG ou WEBP) ou um PDF.',
            'arquivo.max' => 'O arquivo pode ter no máximo 20 MB.',
        ]);

        @set_time_limit(240);

        try {
            $lido = $ia->json(Prompts::flyer(today()->format('Y-m-d')), Schemas::flyer(), [$request->file('arquivo')], 32000);
        } catch (RuntimeException $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        $itens = collect($lido['items'] ?? [])
            ->filter(fn ($i) => trim((string) ($i['name'] ?? '')) !== '' && (float) ($i['price'] ?? 0) > 0)
            ->map(fn ($i) => [
                'name' => mb_substr(trim($i['name']), 0, 120),
                'brand' => isset($i['brand']) ? mb_substr(trim($i['brand']), 0, 60) : null,
                'size' => isset($i['size']) ? mb_substr(trim($i['size']), 0, 40) : null,
                'price' => round((float) $i['price'], 2),
                'unit' => array_key_exists($i['unit'] ?? '', Product::UNITS) ? $i['unit'] : 'un',
                'conditions' => isset($i['conditions']) ? mb_substr(trim($i['conditions']), 0, 200) : null,
            ])->values()->all();

        if ($itens === []) {
            return back()->withErrors(['arquivo' => 'Não encontrei produtos com preço neste arquivo. Tente uma foto mais nítida ou outra página.']);
        }

        session([self::SESSAO => [
            'store' => isset($lido['store']) ? mb_substr(trim($lido['store']), 0, 80) : null,
            'valid_from' => $this->date($lido['valid_from'] ?? null),
            'valid_until' => $this->date($lido['valid_until'] ?? null),
            'items' => $itens,
        ]]);

        return redirect()->route('ofertas.encarte.revisar')->with('status', count($itens).' ofertas lidas. Confira os preços com o encarte antes de salvar.');
    }

    public function review(Request $request): View|RedirectResponse
    {
        $rascunho = $request->session()->get(self::SESSAO);
        if (! $rascunho) {
            return redirect()->route('ofertas.nova');
        }

        $matcher = new ProductMatcher;

        return view('offers.review', [
            'rascunho' => $rascunho,
            'itens' => collect($rascunho['items'])->map(fn ($i) => $i + ['match' => $matcher->match($i['name'].' '.$i['brand'])?->id]),
            'produtos' => Product::orderBy('name')->get(['id', 'name', 'unit']),
            'lojas' => Store::orderBy('name')->pluck('name'),
        ]);
    }

    public function storeImported(Request $request, OfferEvaluator $avaliador, Notifier $notifier): RedirectResponse
    {
        abort_unless($request->session()->has(self::SESSAO), 410, 'A leitura do encarte expirou. Envie de novo.');

        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:80'],
            'valid_until' => ['nullable', 'date'],
            'items' => ['required', 'array', 'max:400'],
            'items.*.incluir' => ['nullable', 'boolean'],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.size' => ['nullable', 'string', 'max:40'],
            'items.*.price' => ['nullable', 'string', 'max:16'],
            'items.*.unit' => ['nullable', Rule::in(array_keys(Product::UNITS))],
            'items.*.conditions' => ['nullable', 'string', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer'],
        ], [], ['store_name' => 'a loja', 'valid_until' => 'a validade']);

        $rascunho = $request->session()->get(self::SESSAO);
        $linhas = [];
        $erros = [];
        foreach ($data['items'] as $i => $item) {
            if (empty($item['incluir']) || trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }
            $preco = parse_brl($item['price'] ?? null);
            if ($preco === null || $preco <= 0) {
                $erros["items.$i.price"] = 'Preço inválido em "'.$item['name'].'".';
            }
            $linhas[] = $item + ['preco' => $preco];
        }
        if ($linhas === []) {
            $erros['items'] = 'Marque pelo menos uma oferta para salvar.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        $ofertas = DB::transaction(function () use ($data, $linhas, $rascunho, $request) {
            $loja = Store::findOrCreateByName($data['store_name']);

            return collect($linhas)->map(fn ($l) => Offer::create([
                'store_id' => $loja?->id,
                'product_id' => $this->ownProductId($l['product_id'] ?? null),
                'created_by' => $request->user()->id,
                'name' => trim($l['name']),
                'size' => $l['size'] ?? null,
                'price' => $l['preco'],
                'unit' => $l['unit'] ?? 'un',
                'conditions' => $l['conditions'] ?? null,
                'valid_from' => $rascunho['valid_from'] ?? null,
                'valid_until' => $data['valid_until'] ?? null,
                'source' => 'encarte',
            ]));
        });

        $request->session()->forget(self::SESSAO);
        $boas = $this->notifyGoodOffers($ofertas, $avaliador, $notifier, $request);

        return redirect()->route('ofertas')->with('status', $ofertas->count().' ofertas salvas'.($boas ? ", {$boas} vantajosas pelo seu histórico." : '.'));
    }

    public function discard(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSAO);

        return redirect()->route('ofertas')->with('status', 'Leitura do encarte descartada.');
    }

    public function update(Request $request, Offer $offer): RedirectResponse
    {
        $data = $request->validate(['product_id' => ['nullable', 'integer']]);
        $offer->update(['product_id' => $this->ownProductId($data['product_id'] ?? null)]);

        return back()->with('status', $offer->product_id ? 'Oferta ligada a '.$offer->product->name.'.' : 'Oferta desligada do produto.');
    }

    public function destroy(Offer $offer): RedirectResponse
    {
        $offer->delete();

        return back()->with('status', 'Oferta removida.');
    }

    public function addToList(Request $request, Offer $offer): RedirectResponse
    {
        $lista = ShoppingList::currentOrNew($request->user()->id);
        $item = $lista->addItem($offer->name, 1, $offer->unit, $offer->product);
        $nota = 'Oferta '.brl($offer->price).($offer->store ? ' em '.$offer->store->name : '').($offer->valid_until ? ' até '.$offer->valid_until->format('d/m') : '');
        $item->update(['notes' => mb_substr($nota, 0, 200)]);

        return back()->with('status', '"'.$item->name.'" adicionado à '.$lista->name.'.');
    }

    /**
     * Produtos que a família precisa: acabando ou numa lista ativa.
     *
     * @return Collection<int, int>
     */
    private function neededProductIds(): Collection
    {
        $naLista = ShoppingList::active()->with('items:id,shopping_list_id,product_id')->get()
            ->flatMap(fn ($l) => $l->items->pluck('product_id'))->filter();

        return Product::lowStock()->pluck('id')->merge($naLista)->unique()->values();
    }

    private function ownProductId(mixed $id): ?int
    {
        return $id ? Product::whereKey((int) $id)->value('id') : null;
    }

    private function date(?string $texto): ?string
    {
        return $texto && preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) && strtotime($texto) ? $texto : null;
    }

    /**
     * Avisa a família das ofertas que batem o próprio histórico de preços.
     *
     * @param  Collection<int, Offer>  $ofertas
     */
    private function notifyGoodOffers(Collection $ofertas, OfferEvaluator $avaliador, Notifier $notifier, Request $request): int
    {
        $vereditos = $avaliador->evaluate($ofertas);
        $boas = $ofertas->filter(fn ($o) => OfferEvaluator::isGood($vereditos[$o->id]));

        if ($boas->isEmpty()) {
            return 0;
        }

        $primeira = $boas->first();
        $familia = $request->user()->currentFamily;
        $texto = $boas->take(3)->map(fn ($o) => $o->name.' por '.brl($o->price))->implode(', ')
            .($boas->count() > 3 ? ' e mais '.($boas->count() - 3) : '')
            .($primeira->store ? ' em '.$primeira->store->name : '').'.';

        $notifier->send($familia, new Aviso(
            'oferta', $familia->id,
            $boas->count() === 1 ? 'Promoção abaixo do que você costuma pagar' : $boas->count().' promoções abaixo do que você costuma pagar',
            $texto,
            route('ofertas', ['filtro' => 'vantajosas']),
            'oferta:'.$boas->pluck('id')->implode('-'),
        ));

        return $boas->count();
    }
}
