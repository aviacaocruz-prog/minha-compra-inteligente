<?php

namespace App\Services\Nfce;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sugere qual produto da despensa corresponde a um item do cupom.
 * É só uma sugestão: o usuário confirma ou troca na tela de revisão.
 */
class ProductMatcher
{
    /** @var Collection<int, Product> */
    private Collection $produtos;

    public function __construct()
    {
        $this->produtos = Product::get(['id', 'name', 'brand', 'barcode', 'unit', 'location']);
    }

    public function match(string $nome, ?string $codigo = null): ?Product
    {
        if ($codigo && preg_match('/^\d{8,14}$/', $codigo)) {
            $porCodigo = $this->produtos->firstWhere('barcode', $codigo);
            if ($porCodigo) {
                return $porCodigo;
            }
        }

        $alvo = $this->tokens($nome);
        if ($alvo === []) {
            return null;
        }

        $melhor = null;
        $nota = 0.0;

        foreach ($this->produtos as $p) {
            $tokens = $this->tokens($p->name.' '.$p->brand);
            if ($tokens === []) {
                continue;
            }

            $comuns = count(array_intersect($alvo, $tokens));
            $pontos = $comuns / count(array_unique($this->tokens($p->name)) ?: [1]);

            if ($comuns > 0 && $pontos > $nota) {
                $nota = $pontos;
                $melhor = $p;
            }
        }

        return $nota >= 0.99 ? $melhor : null;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $texto): array
    {
        $palavras = preg_split('/[^a-z0-9]+/', Str::of($texto)->ascii()->lower()->toString(), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($palavras, fn ($w) => strlen($w) >= 3 && ! preg_match('/^\d+(g|kg|ml|l|un)?$/', $w)));
    }
}
