<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreController extends Controller
{
    public function index(): View
    {
        return view('stores.index', [
            'stores' => Store::withCount('purchases')->withSum('purchases', 'total')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if (Store::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
            return back()->withErrors(['name' => 'Este estabelecimento já está cadastrado.'])->withInput();
        }

        Store::create($data);

        return back()->with('status', "{$data['name']} cadastrado.");
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        $data = $this->validated($request);

        if (Store::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->whereKeyNot($store->id)->exists()) {
            return back()->withErrors(['name' => 'Já existe outro estabelecimento com esse nome.']);
        }

        $store->update($data);

        return back()->with('status', 'Estabelecimento atualizado.');
    }

    public function destroy(Store $store): RedirectResponse
    {
        $store->delete();

        return back()->with('status', "{$store->name} removido. As compras feitas lá continuam no histórico.");
    }

    /**
     * @return array{name: string, type: string}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(array_keys(Store::TYPES))],
        ], [], ['type' => 'o tipo']);

        return ['name' => trim($data['name']), 'type' => $data['type']];
    }
}
