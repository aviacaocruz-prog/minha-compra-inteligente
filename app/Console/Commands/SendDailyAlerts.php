<?php

namespace App\Console\Commands;

use App\Models\Family;
use App\Models\Product;
use App\Notifications\Aviso;
use App\Services\Notifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('avisos:diarios')]
#[Description('Avisa as famílias sobre produtos vencendo e estoque baixo')]
class SendDailyAlerts extends Command
{
    public function handle(Notifier $notifier): int
    {
        $enviados = 0;

        Family::with('members')->chunkById(100, function ($familias) use ($notifier, &$enviados) {
            foreach ($familias as $familia) {
                $produtos = Product::where('family_id', $familia->id);

                $vencendo = (clone $produtos)->expiringSoon()->orderBy('expires_at')->get();
                if ($vencendo->isNotEmpty()) {
                    $nomes = $vencendo->take(3)->map(fn ($p) => $p->name.' ('.mb_strtolower($p->expiryLabel()).')')->implode(', ');
                    $resto = $vencendo->count() > 3 ? ' e mais '.($vencendo->count() - 3) : '';
                    $enviados += (int) $notifier->send($familia, new Aviso(
                        'validade', $familia->id,
                        $vencendo->count() === 1 ? '1 produto perto do vencimento' : $vencendo->count().' produtos perto do vencimento',
                        $nomes.$resto.'.',
                        route('despensa', ['filtro' => 'vencendo']),
                        'validade:'.today()->format('Y-m-d'),
                    ), 1);
                }

                $baixo = (clone $produtos)->lowStock()->orderBy('name')->get()->unique(fn (Product $p) => $p->groupKey())->values();
                if ($baixo->isNotEmpty()) {
                    $assinatura = substr(md5($baixo->pluck('id')->implode(',')), 0, 10);
                    $enviados += (int) $notifier->send($familia, new Aviso(
                        'estoque', $familia->id,
                        $baixo->count() === 1 ? '1 produto acabando' : $baixo->count().' produtos acabando',
                        $baixo->take(4)->pluck('name')->implode(', ').($baixo->count() > 4 ? ' e mais '.($baixo->count() - 4) : '').'. Gere a lista de compras com um toque.',
                        route('compras'),
                        'estoque:'.$assinatura,
                    ), 3);
                }
            }
        });

        $this->info("Avisos enviados: {$enviados}");

        return self::SUCCESS;
    }
}
