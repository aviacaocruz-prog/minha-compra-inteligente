<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\Store;
use App\Services\PriceStats;
use App\Support\Imagem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $local = $request->query('local');
        $filtro = $request->query('filtro');
        $busca = trim((string) $request->query('q'));

        // Agrupa por categoria (molho com molho, feijão com feijão); sem categoria vai para o fim.
        $query = Product::query()->orderByRaw('category is null')->orderBy('category')->orderBy('name');

        if ($local && array_key_exists($local, Product::LOCATIONS)) {
            $query->where('location', $local);
        }

        if ($filtro === 'acabando') {
            $query->lowStock();
        } elseif ($filtro === 'vencendo') {
            $query->expiringSoon()->reorder('expires_at');
        }

        if ($busca !== '') {
            $query->where(function ($q) use ($busca) {
                $q->where('name', 'like', "%{$busca}%")
                    ->orWhere('brand', 'like', "%{$busca}%")
                    ->orWhere('barcode', $busca);
            });
        }

        $contagem = Product::query()->selectRaw('location, count(*) as total')->groupBy('location')->pluck('total', 'location');

        return view('pantry.index', [
            'products' => $query->get(),
            'local' => $local,
            'filtro' => $filtro,
            'busca' => $busca,
            'contagem' => $contagem,
            'totalProdutos' => $contagem->sum(),
            'acabando' => Product::lowStock()->count(),
            'vencendo' => Product::expiringSoon()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('pantry.form', [
            'product' => new Product([
                'location' => $request->query('local', 'despensa'),
                'unit' => 'un',
                'quantity' => 1,
                'min_quantity' => 1,
                'barcode' => preg_match('/^\d{6,14}$/', (string) $request->query('codigo')) ? $request->query('codigo') : null,
            ]),
            'stores' => Store::orderBy('name')->pluck('name'),
            'categorias' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $product = Product::create($data);

        if ((float) $product->quantity > 0) {
            $product->movements()->create([
                'family_id' => $product->family_id,
                'user_id' => $request->user()->id,
                'type' => 'ajuste',
                'quantity' => $product->quantity,
                'quantity_after' => $product->quantity,
                'note' => 'Cadastro do produto',
            ]);
        }

        return redirect()->route('despensa', ['local' => $product->location])
            ->with('status', "{$product->name} cadastrado na {$product->locationLabel()}.");
    }

    public function show(Product $product, PriceStats $stats): View
    {
        $historico = $stats->history(collect([$product->id]))->get($product->id, collect());

        return view('pantry.show', [
            'product' => $product,
            'precos' => $historico->reverse()->take(20)->values(),
            'grafico' => $historico->take(-24)->values(),
            'stats' => $stats->summarize($product, $historico),
            'movements' => $product->movements()->with('user')->limit(15)->get(),
            'listaAberta' => ShoppingList::active()->ofKind(ShoppingList::kindFor($product))->latest('id')->first(),
        ]);
    }

    public function edit(Product $product): View
    {
        return view('pantry.form', [
            'product' => $product,
            'stores' => Store::orderBy('name')->pluck('name'),
            'categorias' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $antes = (float) $product->quantity;
        $data = $this->validated($request, $product);
        $novo = (float) $data['quantity'];
        unset($data['quantity']);

        $product->update($data);

        if (abs($novo - $antes) > 0.0005) {
            $product->moveStock($novo - $antes, 'ajuste', 'Ajuste manual');
        }

        return redirect()->route('despensa.produtos.show', $product)->with('status', 'Produto atualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->photo_path) {
            Storage::disk('public')->delete($product->photo_path);
        }

        $nome = $product->name;
        $product->delete();

        return redirect()->route('despensa')->with('status', "{$nome} removido da despensa.");
    }

    /**
     * Registra consumo (usei) ou reposição (repus) de uma quantidade.
     */
    public function move(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(['consumo', 'reposicao'])],
            'quantidade' => ['nullable', 'string', 'max:12'],
        ]);

        $quantidade = parse_decimal($data['quantidade'] ?? '1') ?? 0;

        if ($quantidade <= 0) {
            return back()->withErrors(['quantidade' => 'Informe uma quantidade maior que zero.']);
        }

        $delta = $data['tipo'] === 'consumo' ? -$quantidade : $quantidade;
        $product->moveStock($delta, $data['tipo']);

        $mensagem = $data['tipo'] === 'consumo'
            ? "Consumo registrado: {$product->name} agora tem ".qtd($product->quantity)." {$product->unit}."
            : "Reposição registrada: {$product->name} agora tem ".qtd($product->quantity)." {$product->unit}.";

        if ($data['tipo'] === 'consumo' && $product->isLow()) {
            $mensagem .= ' Ficou abaixo do mínimo e já está na lista de compras.';
        }

        return back()->with('status', $mensagem);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:80'],
            'location' => ['required', Rule::in(array_keys(Product::LOCATIONS))],
            'buy_at' => ['nullable', Rule::in(array_keys(Product::BUY_AT))],
            'unit' => ['required', Rule::in(array_keys(Product::UNITS))],
            'quantity' => ['required', 'string', 'max:12', 'regex:/^\s*\d{1,7}([.,]\d{1,3})?\s*$/'],
            'min_quantity' => ['nullable', 'string', 'max:12', 'regex:/^\s*\d{1,7}([.,]\d{1,3})?\s*$/'],
            'package_size' => ['nullable', 'string', 'max:12', 'regex:/^\s*\d{1,7}([.,]\d{1,3})?\s*$/'],
            'package_unit' => ['nullable', Rule::in(array_keys(Product::PACKAGE_UNITS))],
            'barcode' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]{6,14}$/'],
            'expires_at' => ['nullable', 'date'],
            'frozen_at' => ['nullable', 'date', 'before_or_equal:today'],
            'last_price' => ['nullable', 'string', 'max:16', 'regex:/^\s*(R\$)?\s*\d{1,3}(\.?\d{3})*([.,]\d{1,2})?\s*$/'],
            'store_name' => ['nullable', 'string', 'max:80'],
            'photo' => ['nullable', 'image', 'max:10240'],
            'remove_photo' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'barcode.regex' => 'O código de barras deve ter apenas números (6 a 14 dígitos).',
            'quantity.regex' => 'Informe um número válido, por exemplo 2 ou 1,5.',
            'min_quantity.regex' => 'Informe um número válido, por exemplo 2 ou 1,5.',
            'package_size.regex' => 'Informe um número válido, por exemplo 500 ou 1,5.',
            'last_price.regex' => 'Informe um preço válido, por exemplo 12,90.',
            'photo.max' => 'A foto pode ter no máximo 10 MB.',
        ], [
            'brand' => 'a marca',
            'category' => 'a categoria',
            'location' => 'o local',
            'unit' => 'a unidade',
            'quantity' => 'a quantidade',
            'min_quantity' => 'o estoque mínimo',
            'barcode' => 'o código de barras',
            'expires_at' => 'a validade',
            'frozen_at' => 'a data de congelamento',
            'last_price' => 'o preço',
            'photo' => 'a foto',
        ]);

        $resultado = [
            'name' => trim($data['name']),
            'category' => $data['category'] ?? null,
            'brand' => $data['brand'] ?? null,
            'location' => $data['location'],
            'buy_at' => $data['buy_at'] ?? 'mercado',
            'unit' => $data['unit'],
            'quantity' => parse_decimal($data['quantity']) ?? 0,
            'min_quantity' => parse_decimal($data['min_quantity'] ?? null) ?? 0,
            'package_size' => parse_decimal($data['package_size'] ?? null),
            'package_unit' => ($data['package_size'] ?? '') !== '' ? ($data['package_unit'] ?? null) : null,
            'barcode' => $data['barcode'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'frozen_at' => $data['frozen_at'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        // Preço e estabelecimento só mudam se o usuário informar; nunca são estimados.
        if (($data['last_price'] ?? '') !== '') {
            $resultado['last_price'] = parse_brl($data['last_price']);
        } elseif ($product === null) {
            $resultado['last_price'] = null;
        }

        if (($data['store_name'] ?? '') !== '') {
            $resultado['last_store_id'] = Store::findOrCreateByName($data['store_name'])?->id;
        }

        if ($request->boolean('remove_photo') && $product?->photo_path) {
            Storage::disk('public')->delete($product->photo_path);
            $resultado['photo_path'] = null;
        }

        if ($request->hasFile('photo')) {
            if ($product?->photo_path) {
                Storage::disk('public')->delete($product->photo_path);
            }
            $familia = $request->user()->current_family_id;
            $resultado['photo_path'] = $this->salvarFoto($request->file('photo'), "produtos/{$familia}");
        }

        return $resultado;
    }

    /** Guarda a foto já reduzida (cerca de 100 a 300 KB em vez de vários MB). */
    private function salvarFoto(UploadedFile $foto, string $pasta): string
    {
        $leve = Imagem::reduzir((string) file_get_contents($foto->getRealPath()));
        if ($leve === null) {
            return $foto->store($pasta, 'public');
        }

        $caminho = $pasta.'/'.Str::random(40).'.jpg';
        Storage::disk('public')->put($caminho, $leve);

        return $caminho;
    }
}
