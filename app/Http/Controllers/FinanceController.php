<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\MonthlySavings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public const PERIODOS = [
        'mes' => 'Este mês',
        'mes_passado' => 'Mês passado',
        '3meses' => 'Últimos 3 meses',
        'ano' => 'Este ano',
        'personalizado' => 'Personalizado',
    ];

    public function __invoke(Request $request, MonthlySavings $savings): View
    {
        $periodo = array_key_exists($request->query('periodo'), self::PERIODOS) ? $request->query('periodo') : 'mes';
        [$de, $ate] = $this->range($periodo, $request);

        $compras = Purchase::whereBetween('purchased_at', [$de, $ate])->with('store')->get();
        $ids = $compras->pluck('id');
        $total = round((float) $compras->sum('total'), 2);

        $itens = PurchaseItem::whereIn('purchase_id', $ids)->with('product:id,location')->get();
        $porCategoria = $itens->groupBy(fn ($i) => $i->product ? Product::LOCATIONS[$i->product->location] ?? 'Outros' : 'Sem categoria')
            ->map(fn ($g) => round((float) $g->sum('total'), 2))
            ->sortDesc();

        $porLoja = $compras->groupBy(fn ($c) => $c->store?->name ?? 'Sem estabelecimento')
            ->map(fn ($g) => ['total' => round((float) $g->sum('total'), 2), 'compras' => $g->count()])
            ->sortByDesc('total');

        // Evolução mensal: sempre os últimos 6 meses, para dar contexto ao período escolhido.
        $inicio = now()->startOfMonth()->subMonths(5);
        $mensal = Purchase::where('purchased_at', '>=', $inicio)->get(['purchased_at', 'total'])
            ->groupBy(fn ($c) => $c->purchased_at->format('Y-m'));
        $meses = collect(range(0, 5))->map(function ($i) use ($inicio, $mensal) {
            $mes = $inicio->copy()->addMonths($i);

            return [
                'rotulo' => ucfirst($mes->locale('pt_BR')->translatedFormat('M')),
                'nome' => ucfirst($mes->locale('pt_BR')->translatedFormat('F \d\e Y')),
                'total' => round((float) ($mensal->get($mes->format('Y-m'))?->sum('total') ?? 0), 2),
            ];
        });

        $family = $request->user()->activeFamily();

        return view('finance.index', [
            'periodo' => $periodo,
            'de' => $de,
            'ate' => $ate,
            'total' => $total,
            'quantidade' => $compras->count(),
            'ticket' => $compras->count() ? round($total / $compras->count(), 2) : null,
            'porCategoria' => $porCategoria,
            'porLoja' => $porLoja,
            'meses' => $meses,
            'orcamento' => $family->monthly_budget,
            'economia' => $savings->calculate(),
            'maisCaros' => $itens->groupBy(fn ($i) => $i->name)->map(fn ($g, $nome) => ['nome' => $nome, 'total' => round((float) $g->sum('total'), 2)])->sortByDesc('total')->take(5)->values(),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(string $periodo, Request $request): array
    {
        return match ($periodo) {
            'mes_passado' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '3meses' => [now()->subMonthsNoOverflow(2)->startOfMonth(), now()->endOfMonth()],
            'ano' => [now()->startOfYear(), now()->endOfYear()],
            'personalizado' => $this->customRange($request),
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function customRange(Request $request): array
    {
        try {
            $de = Carbon::parse($request->query('de', now()->startOfMonth()))->startOfDay();
            $ate = Carbon::parse($request->query('ate', now()))->endOfDay();
        } catch (\Throwable) {
            return [now()->startOfMonth(), now()->endOfMonth()];
        }

        return $de->lte($ate) ? [$de, $ate] : [$ate->copy()->startOfDay(), $de->copy()->endOfDay()];
    }
}
