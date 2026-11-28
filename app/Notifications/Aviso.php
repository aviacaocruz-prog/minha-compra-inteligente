<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Aviso dentro do app (sino no topo): promoção vantajosa, estoque baixo, vencimento.
 */
class Aviso extends Notification
{
    public const TIPOS = [
        'oferta' => 'Promoção vantajosa',
        'estoque' => 'Estoque baixo',
        'validade' => 'Vencimento',
    ];

    public function __construct(
        public string $tipo,
        public int $familyId,
        public string $titulo,
        public string $texto,
        public ?string $url = null,
        public ?string $chave = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => $this->tipo,
            'family_id' => $this->familyId,
            'titulo' => $this->titulo,
            'texto' => $this->texto,
            'url' => $this->url,
            'chave' => $this->chave,
        ];
    }
}
