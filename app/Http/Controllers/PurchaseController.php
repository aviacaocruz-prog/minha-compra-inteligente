<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function show(Purchase $purchase): View
    {
        $purchase->load('items.product', 'store', 'user');

        return view('shopping.purchase', ['purchase' => $purchase]);
    }
}
