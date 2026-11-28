<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\PriceStats;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PriceController extends Controller
{
    public function index(Request $request, PriceStats $stats): View
    {
        $busca = trim((string) $request->query('q'));
        $ordem = $request->query('ordem', 'nome');

        $produtos = Product::query()
            ->whereHas('purchaseItems')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$busca}%")->orWhere('brand', 'like', "%{$busca}%")->orWhere('barcode', $busca)))
            ->orderBy('name')
            ->get();

        $historico = $stats->history($produtos->pluck('id'));

        $linhas = $produtos->map(fn (Product $p) => [
            'product' => $p,
            'stats' => $stats->summarize($p, $historico->get($p->id, collect())),
        ]);

        $linhas = match ($ordem) {
            'subiu' => $linhas->sortByDesc(fn ($l) => $l['stats']['variation'] ?? -INF),
            'caiu' => $linhas->sortBy(fn ($l) => $l['stats']['variation'] ?? INF),
            default => $linhas,
        };

        return view('prices.index', [
            'linhas' => $linhas->values(),
            'busca' => $busca,
            'ordem' => $ordem,
            'semPreco' => Product::whereDoesntHave('purchaseItems')->count(),
        ]);
    }
}
