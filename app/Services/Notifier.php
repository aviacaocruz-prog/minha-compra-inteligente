<?php

namespace App\Services;

use App\Models\Family;
use App\Notifications\Aviso;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Envia avisos aos membros de uma família sem repetir o mesmo aviso em poucos dias.
 */
class Notifier
{
    public function send(Family $familia, Aviso $aviso, int $naoRepetirPorDias = 3): bool
    {
        if ($aviso->chave && $this->alreadySent($familia, $aviso->chave, $naoRepetirPorDias)) {
            return false;
        }

        foreach ($familia->members as $membro) {
            $membro->notify($aviso);
        }

        return true;
    }

    private function alreadySent(Family $familia, string $chave, int $dias): bool
    {
        return DatabaseNotification::query()
            ->whereIn('notifiable_id', $familia->members->pluck('id'))
            ->where('created_at', '>=', now()->subDays($dias))
            ->where('data', 'like', '%"chave":"'.addcslashes($chave, '%_').'"%')
            ->exists();
    }
}
