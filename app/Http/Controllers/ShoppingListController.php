<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Store;
use App\Services\FinishPurchase;
use App\Services\PriceStats;
use App\Services\SmartList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ShoppingListController extends Controller
{
    public function index(Request $request, SmartList $smart): View
    {
        $family = $request->user()->activeFamily();
        $smart->sync();

        return view('shopping.index', [
            'ativas' => ShoppingList::active()->withCount('items')->with('items.product')->latest('updated_at')->get(),
            'concluidas' => ShoppingList::where('status', ShoppingList::DONE)->with('purchase')->latest('finished_at')->limit(5)->get(),
            'compras' => Purchase::with('store')->withCount('items')->latest('purchased_at')->limit(10)->get(),
            'sugestoes' => $smart->suggestions(),
            'gastoMes' => (float) Purchase::inMonth()->sum('total'),
            'orcamento' => $family->monthly_budget,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'kind' => ['nullable', 'in:'.implode(',', array_keys(ShoppingList::KINDS))],
        ]);
        $tipo = $data['kind'] ?? 'mercado';

        // Uma lista de cada tipo: se já existe, abre ela.
        if ($existente = ShoppingList::active()->ofKind($tipo)->latest('id')->first()) {
            return redirect()->route('compras.listas.show', $existente);
        }

        $list = ShoppingList::create([
            'name' => $data['name'] ?: ShoppingList::KINDS[$tipo],
            'kind' => $tipo,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('compras.listas.show', $list);
    }

    public function generate(Request $request, SmartList $smart): RedirectResponse
    {
        // Sem lista escolhida: cada produto vai para a sua lista (mercado ou sacolão).
        if (! $request->filled('list_id')) {
            $quantos = $smart->sync();
            $list = ShoppingList::active()->ofKind('mercado')->latest('id')->first()
                ?? ShoppingList::active()->latest('id')->first();

            if (! $list) {
                return back()->with('status', 'Nada a sugerir: nenhum produto abaixo do mínimo.');
            }

            return redirect()->route('compras.listas.show', $list)
                ->with('status', $quantos === 0 ? 'A lista já tem tudo que está abaixo do mínimo.' : ($quantos === 1 ? '1 item adicionado pelo estoque.' : "{$quantos} itens adicionados pelo estoque."));
        }

        $destino = ShoppingList::active()->findOrFail($request->integer('list_id'));

        [$list, $quantos] = $smart->generate($destino, $request->user()->id);

        if ($quantos === 0) {
            if (! $destino && $list->items()->doesntExist()) {
                $list->delete();
            }

            return back()->with('status', 'Nada a sugerir: nenhum produto abaixo do mínimo que já não esteja em uma lista.');
        }

        return redirect()->route('compras.listas.show', $list)
            ->with('status', $quantos === 1 ? '1 item adicionado pelo estoque.' : "{$quantos} itens adicionados pelo estoque.");
    }

    public function show(Request $request, ShoppingList $list, SmartList $smart): View|RedirectResponse
    {
        if ($list->status === ShoppingList::SHOPPING) {
            return redirect()->route('compras.listas.modo', $list);
        }

        if ($list->isActive()) {
            $smart->sync();
        }
        $list->load('items.product', 'purchase.store');

        return view('shopping.show', [
            'list' => $list,
            'precos' => $this->priceSummary($list),
            'estimativa' => $list->estimate(),
            'produtos' => Product::orderBy('name')->get(['id', 'name', 'unit', 'quantity', 'last_price']),
            'sugestoes' => $list->isActive() ? $smart->suggestions() : collect(),
        ]);
    }

    public function update(Request $request, ShoppingList $list): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'budget' => ['nullable', 'string', 'max:16'],
        ]);

        $list->update(['name' => $data['name'], 'budget' => parse_brl($data['budget'] ?? null)]);

        return back()->with('status', 'Lista atualizada.');
    }

    public function destroy(ShoppingList $list): RedirectResponse
    {
        abort_unless($list->isActive(), 422, 'Listas concluídas ficam no histórico.');

        $list->delete();

        return redirect()->route('compras')->with('status', 'Lista excluída.');
    }

    public function addItem(Request $request, ShoppingList $list): RedirectResponse|JsonResponse
    {
        abort_unless($list->isActive(), 422);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'quantity' => ['nullable', 'string', 'max:12'],
            'unit' => ['nullable', 'string', 'max:10'],
        ]);

        $nome = trim($data['name']);
        $quantidade = parse_decimal($data['quantity'] ?? '1') ?: 1;
        $produto = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($nome)])->first();

        $jaTinha = $list->findSameItem($nome, $produto);
        $item = $list->addItem($nome, $quantidade, $data['unit'] ?? 'un', $produto);

        $avisos = [];
        if ($jaTinha) {
            $avisos[] = "{$item->name} já estava na lista: quantidade somada (agora ".qtd($item->quantity).').';
        }

        $outra = ShoppingList::active()->whereKeyNot($list->id)
            ->whereHas('items', fn ($q) => $produto ? $q->where('product_id', $produto->id) : $q->whereRaw('LOWER(name) = ?', [mb_strtolower($nome)]))
            ->first();
        if ($outra) {
            $avisos[] = "Atenção: {$item->name} também está na lista \"{$outra->name}\".";
        }

        if ($produto && $produto->groupQuantity() > 0 && ! $produto->isLow()) {
            $avisos[] = 'Você ainda tem '.qtd($produto->groupQuantity())." {$produto->unit} de {$produto->name} em casa.";
        }

        return back()->with('status', $avisos ? implode(' ', $avisos) : "{$item->name} adicionado.");
    }

    /**
     * Atualização de um item (usada pelo modo compras via fetch e pelos formulários).
     */
    public function updateItem(Request $request, ShoppingList $list, ShoppingListItem $item): RedirectResponse|JsonResponse
    {
        abort_unless($list->isActive(), 422);

        $data = $request->validate([
            'checked' => ['nullable', 'boolean'],
            'quantity' => ['nullable', 'string', 'max:12'],
            'unit_price' => ['nullable', 'string', 'max:16'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $mudancas = [];
        if ($request->has('checked')) {
            $mudancas['checked'] = $request->boolean('checked');
        }
        if ($request->has('quantity')) {
            $q = parse_decimal($data['quantity']);
            if ($q !== null && $q > 0) {
                $mudancas['quantity'] = $q;
            }
        }
        if ($request->has('unit_price')) {
            $mudancas['unit_price'] = parse_brl($data['unit_price']);
        }
        if ($request->has('notes')) {
            $mudancas['notes'] = $data['notes'];
        }

        $item->update($mudancas);

        if ($request->expectsJson()) {
            $list->load('items');

            return response()->json([
                'item' => [
                    'id' => $item->id,
                    'checked' => $item->checked,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => $item->unit_price !== null ? (float) $item->unit_price : null,
                    'line_total' => $item->lineTotal(),
                ],
                'total' => $list->cartTotal(),
            ]);
        }

        return back();
    }

    public function removeItem(ShoppingList $list, ShoppingListItem $item): RedirectResponse
    {
        abort_unless($list->isActive(), 422);

        $item->delete();

        return back()->with('status', "{$item->name} removido da lista.");
    }

    public function shoppingMode(Request $request, ShoppingList $list, SmartList $smart): View|RedirectResponse
    {
        if (! $list->isActive()) {
            return redirect()->route('compras.listas.show', $list);
        }
        $smart->sync();

        if ($list->status !== ShoppingList::SHOPPING) {
            $list->update(['status' => ShoppingList::SHOPPING, 'started_at' => now()]);
        }

        $list->load('items.product', 'store');
        $family = $request->user()->activeFamily();
        $gastoMes = (float) Purchase::inMonth()->sum('total');

        return view('shopping.mode', [
            'list' => $list,
            'precos' => $this->priceSummary($list),
            'stores' => Store::orderBy('name')->get(),
            'restanteMes' => $family->monthly_budget !== null ? (float) $family->monthly_budget - $gastoMes : null,
        ]);
    }

    /**
     * Modo compras: lê o código de barras no mercado. Se o produto já é cadastrado,
     * traz o item da lista (ou acrescenta) para o usuário digitar o preço de hoje.
     */
    public function scan(Request $request, ShoppingList $list): RedirectResponse
    {
        abort_unless($list->isActive(), 422);

        $codigo = preg_replace('/\D/', '', (string) $request->input('codigo'));
        $modo = route('compras.listas.modo', $list);

        if (strlen($codigo) < 6 || strlen($codigo) > 14) {
            return redirect($modo)->with('erro_codigo', 'Código de barras inválido. Tente ler de novo.');
        }

        $produto = Product::where('barcode', $codigo)->first();
        if (! $produto) {
            return redirect($modo)->with('erro_codigo', "Nenhum produto cadastrado com o código {$codigo}.")
                ->with('codigo_novo', $codigo);
        }

        $item = $list->findSameItem($produto->name, $produto)
            ?? $list->items()->whereIn('product_id', $produto->siblings()->pluck('id'))->first();

        $novo = $item === null;
        $item ??= $list->addItem($produto->name, 1, $produto->unit, $produto);

        return redirect($modo.'#item-'.$item->id)
            ->with('destaque', $item->id)
            ->with('status', $novo ? "{$produto->name} adicionado à lista. Digite o preço de hoje." : "{$produto->name} encontrado na lista. Digite o preço de hoje.");
    }

    public function pause(ShoppingList $list): RedirectResponse
    {
        if ($list->status === ShoppingList::SHOPPING) {
            $list->update(['status' => ShoppingList::OPEN]);
        }

        return redirect()->route('compras.listas.show', $list);
    }

    public function finish(Request $request, ShoppingList $list, FinishPurchase $finish): RedirectResponse
    {
        abort_unless($list->isActive(), 422);

        $data = $request->validate([
            'store_name' => ['nullable', 'string', 'max:80'],
            'store_type' => ['nullable', 'string', 'max:20'],
            'purchased_at' => ['nullable', 'date', 'before_or_equal:today'],
        ], [], ['purchased_at' => 'a data da compra', 'store_name' => 'o estabelecimento']);

        if (! $list->items()->where('checked', true)->exists()) {
            return back()->withErrors(['finish' => 'Marque pelo menos um item comprado antes de finalizar.']);
        }

        $tipo = array_key_exists($data['store_type'] ?? '', Store::TYPES) ? $data['store_type'] : 'supermercado';
        $store = Store::findOrCreateByName($data['store_name'] ?? null, $tipo);
        $data_compra = isset($data['purchased_at'])
            ? Carbon::parse($data['purchased_at'])->setTimeFrom(now())
            : now();

        $resultado = $finish->handle($list, $store, $data_compra, $request->user()->id);

        $mensagem = 'Compra registrada: '.brl($resultado['purchase']->total).'. Estoque atualizado.';
        if ($resultado['pending']) {
            $mensagem .= ' Os itens não comprados foram para a lista "'.$resultado['pending']->name.'".';
        }

        return redirect()->route('compras.compras.show', $resultado['purchase'])->with('status', $mensagem);
    }

    /**
     * Para cada produto da lista: o menor preço já pago e onde (vem das notas e compras
     * registradas). Ajuda a decidir em qual sacolão ou mercado comprar.
     *
     * @return array<int, array{min: float, min_store: ?string, min_date: mixed, last: float, last_store: ?string, stores: int}>
     */
    private function priceSummary(ShoppingList $list): array
    {
        $stats = app(PriceStats::class);
        $produtos = $list->items->pluck('product')->filter()->keyBy('id');
        $historico = $stats->history($produtos->keys());

        $resumo = [];
        foreach ($historico as $id => $itens) {
            $r = $stats->summarize($produtos[$id], $itens);
            $resumo[$id] = [
                'min' => $r['min'], 'min_store' => $r['min_store'], 'min_date' => $r['min_date'],
                'last' => $r['last'], 'last_store' => $r['last_store'], 'stores' => $r['stores']->count(),
            ];
        }

        return $resumo;
    }
}
