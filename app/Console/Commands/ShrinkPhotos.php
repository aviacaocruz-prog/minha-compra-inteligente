<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\Imagem;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('fotos:reduzir')]
#[Description('Reduz as fotos de produtos que ficaram pesadas (enviadas antes da redução automática).')]
class ShrinkPhotos extends Command
{
    /** Fotos acima deste tamanho são reduzidas. */
    private const LIMITE = 400 * 1024;

    public function handle(): int
    {
        $disco = Storage::disk('public');
        $reduzidas = 0;

        Product::withoutGlobalScopes()->whereNotNull('photo_path')->lazyById()->each(function (Product $produto) use ($disco, &$reduzidas) {
            $caminho = $produto->photo_path;
            if (! $disco->exists($caminho) || $disco->size($caminho) <= self::LIMITE) {
                return;
            }

            $leve = Imagem::reduzir($disco->get($caminho));
            if ($leve === null || strlen($leve) >= $disco->size($caminho)) {
                return;
            }

            $novo = dirname($caminho).'/'.Str::random(40).'.jpg';
            $disco->put($novo, $leve);
            $produto->forceFill(['photo_path' => $novo])->saveQuietly();
            $disco->delete($caminho);
            $reduzidas++;
        });

        $this->info("Fotos reduzidas: {$reduzidas}");

        return self::SUCCESS;
    }
}
