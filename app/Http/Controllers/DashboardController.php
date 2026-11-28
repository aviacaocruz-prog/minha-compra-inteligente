<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $family = $request->user()->activeFamily();

        // Os números reais chegam na etapa 2, quando houver estoque, listas e compras.
        // Até lá nada é estimado: o painel mostra apenas o que foi registrado.
        return view('dashboard', [
            'family' => $family,
            'budget' => $family->monthly_budget,
            'spentThisMonth' => null,
            'saved' => null,
        ]);
    }
}
