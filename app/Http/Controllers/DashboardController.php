<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Services\MonthlySavings;
use App\Services\OfferEvaluator;
use App\Services\SmartList;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MonthlySavings $savings, OfferEvaluator $avaliador): View
    {
        $ofertas = Offer::active()->with('store')->latest('id')->limit(200)->get();
        $vereditos = $avaliador->evaluate($ofertas);
        $boas = $ofertas->filter(fn ($o) => OfferEvaluator::isGood($vereditos[$o->id]))
            ->sortByDesc(fn ($o) => $vereditos[$o->id]['pct'] ?? 0)->values();

        $family = $request->user()->activeFamily();
        $comprasMes = Purchase::inMonth()->count();

        app(SmartList::class)->sync();

        // Marcas diferentes do mesmo produto contam como um item acabando.
        $acabando = Product::lowStock()->orderBy('name')->get()->unique(fn (Product $p) => $p->groupKey())->values();

        return view('dashboard', [
            'family' => $family,
            'budget' => $family->monthly_budget,
            'spentThisMonth' => (float) Purchase::inMonth()->sum('total'),
            'purchasesThisMonth' => $comprasMes,
            'saved' => $savings->calculate(),
            'lowStock' => $acabando->take(6),
            'lowStockCount' => $acabando->count(),
            'expiring' => Product::expiringSoon()->orderBy('expires_at')->limit(6)->get(),
            'expiringCount' => Product::expiringSoon()->count(),
            'lists' => ShoppingList::active()->withCount('items')->latest('updated_at')->limit(3)->get(),
            'productCount' => Product::count(),
            'offerCount' => $ofertas->count(),
            'goodOffers' => $boas->take(4),
            'goodOfferCount' => $boas->count(),
            'offerVerdicts' => $vereditos,
        ]);
    }
}
