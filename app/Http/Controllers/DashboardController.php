<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Services\MonthlySavings;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MonthlySavings $savings): View
    {
        $family = $request->user()->activeFamily();
        $comprasMes = Purchase::inMonth()->count();

        return view('dashboard', [
            'family' => $family,
            'budget' => $family->monthly_budget,
            'spentThisMonth' => (float) Purchase::inMonth()->sum('total'),
            'purchasesThisMonth' => $comprasMes,
            'saved' => $savings->calculate(),
            'lowStock' => Product::lowStock()->orderBy('name')->limit(6)->get(),
            'lowStockCount' => Product::lowStock()->count(),
            'expiring' => Product::expiringSoon()->orderBy('expires_at')->limit(6)->get(),
            'expiringCount' => Product::expiringSoon()->count(),
            'lists' => ShoppingList::active()->withCount('items')->latest('updated_at')->limit(3)->get(),
            'productCount' => Product::count(),
        ]);
    }
}
