<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Recipe;
use App\Models\ShoppingList;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cópia dos dados (backup) e portabilidade (LGPD, art. 18).
 */
class DataExportController extends Controller
{
    public function backup(Request $request): Response
    {
        $user = $request->user();
        $familia = $user->activeFamily();

        $sem = fn (array $campos) => fn ($m) => collect($m->toArray())->except(['family_id', ...$campos])->all();

        $dados = [
            'app' => 'Minha Compra Inteligente',
            'versao' => 1,
            'gerado_em' => now()->toIso8601String(),
            'usuario' => [
                'nome' => $user->name,
                'email' => $user->email,
                'cadastro' => $user->created_at?->toIso8601String(),
                'termos_aceitos_em' => $user->terms_accepted_at?->toIso8601String(),
            ],
            'familia' => [
                'nome' => $familia->name,
                'membros' => $familia->members()->orderBy('name')->pluck('name'),
            ],
            'estabelecimentos' => Store::orderBy('id')->get()->map($sem([])),
            'produtos' => Product::orderBy('id')->get()->map($sem(['photo_path'])),
            'movimentos_estoque' => StockMovement::orderBy('id')->get()->map($sem([])),
            'listas' => ShoppingList::with('items')->orderBy('id')->get()->map($sem([])),
            'compras' => Purchase::with('items')->orderBy('id')->get()->map($sem([])),
            'ofertas' => Offer::orderBy('id')->get()->map($sem([])),
            'receitas' => Recipe::orderBy('id')->get()->map($sem([])),
        ];

        $nome = 'minha-compra-backup-'.now()->format('Y-m-d').'.json';

        return response(json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nome.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function purchasesCsv(Request $request): StreamedResponse
    {
        $familiaId = $request->user()->current_family_id;
        $num = fn ($v, int $casas = 2) => number_format((float) $v, $casas, ',', '');

        return response()->streamDownload(function () use ($familiaId, $num) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel abrir com acentos
            fputcsv($out, ['Data', 'Estabelecimento', 'Item', 'Quantidade', 'Unidade', 'Preço unitário', 'Total do item', 'Origem'], ';', escape: '');

            PurchaseItem::query()
                ->select('purchase_items.*', 'purchases.purchased_at', 'purchases.source', 'stores.name as loja')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->leftJoin('stores', 'stores.id', '=', 'purchases.store_id')
                ->where('purchases.family_id', $familiaId)
                ->orderBy('purchases.purchased_at')->orderBy('purchase_items.id')
                ->chunk(500, function ($itens) use ($out, $num) {
                    foreach ($itens as $i) {
                        fputcsv($out, [
                            substr((string) $i->purchased_at, 0, 10), $i->loja, $i->name, $num($i->quantity, 3), $i->unit,
                            $num($i->unit_price), $num($i->total), $i->source,
                        ], ';', escape: '');
                    }
                });

            fclose($out);
        }, 'minha-compra-compras-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
