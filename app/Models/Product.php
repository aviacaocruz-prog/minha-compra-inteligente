<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use App\Services\SmartList;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'category', 'brand', 'location', 'buy_at', 'unit', 'quantity', 'min_quantity', 'package_size', 'package_unit',
    'barcode', 'expires_at', 'frozen_at', 'last_price', 'last_store_id', 'photo_path', 'notes', 'family_id',
])]
class Product extends Model
{
    use BelongsToFamily, HasFactory;

    public const LOCATIONS = [
        'despensa' => 'Despensa',
        'geladeira' => 'Geladeira',
        'freezer' => 'Freezer',
        'limpeza' => 'Limpeza',
        'higiene' => 'Higiene',
    ];

    public const UNITS = [
        'un' => 'unidade',
        'pct' => 'pacote',
        'cx' => 'caixa',
        'dz' => 'dúzia',
        'kg' => 'kg',
        'g' => 'g',
        'l' => 'litro',
        'ml' => 'ml',
    ];

    /** Onde a família costuma comprar: define em qual lista o produto entra. */
    public const BUY_AT = [
        'mercado' => 'Mercado',
        'sacolao' => 'Sacolão / hortifrúti',
        'acougue' => 'Açougue',
    ];

    public const PACKAGE_UNITS = ['g' => 'g', 'kg' => 'kg', 'ml' => 'ml', 'l' => 'L', 'un' => 'un'];

    /** Dias de antecedência para avisar sobre vencimento. */
    public const EXPIRY_WARNING_DAYS = 7;

    /** Quando o estoque chega ao mínimo, o produto entra sozinho na lista de compras. */
    protected static function booted(): void
    {
        static::saved(fn () => self::forgetGroups());
        static::deleted(fn () => self::forgetGroups());

        static::saving(function (Product $product) {
            if (! $product->exists || $product->isDirty('category') || $product->category === null) {
                $product->category = $product->normalizedCategory();
            }
        });

        static::created(fn (Product $product) => app(SmartList::class)->addIfLow($product));

        static::updated(function (Product $product) {
            if ($product->wasChanged('buy_at')) {
                // Mudou de mercado para sacolão (ou o contrário): troca de lista.
                app(SmartList::class)->moveToRightList($product);

                return;
            }

            if (! $product->wasChanged(['quantity', 'min_quantity'])) {
                return;
            }

            if ($product->needsBuying()) {
                app(SmartList::class)->addIfLow($product);
            } elseif ($product->estavaZerado()) {
                // Voltou a ter em casa (comprou ou corrigiu o estoque): não precisa mais comprar.
                app(SmartList::class)->removeIfRestocked($product);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'min_quantity' => 'decimal:3',
            'package_size' => 'decimal:3',
            'last_price' => 'decimal:2',
            'expires_at' => 'date',
            'frozen_at' => 'date',
        ];
    }

    public function lastStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'last_store_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * Produtos acabando. O mesmo produto de marcas diferentes (mesmo nome e unidade)
     * conta junto: 2 molhos de uma marca + 1 de outra = 3 em casa.
     */
    public function scopeToBuy(Builder $query): Builder
    {
        $ids = static::query()->get(['id', 'family_id', 'name', 'unit', 'quantity', 'min_quantity'])
            ->groupBy(fn (Product $p) => $p->family_id.'|'.$p->groupKey())
            ->filter(fn ($grupo) => (float) $grupo->max(fn ($p) => (float) $p->min_quantity) > 0
                && $grupo->sum(fn ($p) => (float) $p->quantity) <= 0)
            ->flatten()->pluck('id');

        return $query->whereIn($query->qualifyColumn('id'), $ids->all());
    }

    public function scopeLowStock(Builder $query): Builder
    {
        $ids = static::query()->get(['id', 'family_id', 'name', 'unit', 'quantity', 'min_quantity'])
            ->groupBy(fn (Product $p) => $p->family_id.'|'.$p->groupKey())
            ->filter(function ($grupo) {
                $min = (float) $grupo->max(fn ($p) => (float) $p->min_quantity);

                return $min > 0 && $grupo->sum(fn ($p) => (float) $p->quantity) < $min;
            })
            ->flatten()->pluck('id');

        return $query->whereIn($query->qualifyColumn('id'), $ids->all());
    }

    /** Chave que junta o mesmo produto de marcas diferentes: nome (sem acento/caixa) + unidade. */
    public function groupKey(): string
    {
        return ShoppingList::normalize((string) $this->name).'|'.$this->unit;
    }

    /** Este produto e os de mesmo nome e unidade (outras marcas) da família. */
    public function siblings(): Collection
    {
        if (! $this->family_id) {
            return collect([$this]);
        }

        $chave = $this->groupKey();
        $todos = self::$grupos[$this->family_id] ??= static::withoutGlobalScope('family')
            ->where('family_id', $this->family_id)
            ->get(['id', 'family_id', 'name', 'unit', 'quantity', 'min_quantity']);

        $irmaos = $todos->filter(fn (Product $p) => $p->id !== $this->id && $p->groupKey() === $chave);

        return $irmaos->push($this)->values();
    }

    /** Cache dos produtos por família durante a requisição (limpo a cada alteração). */
    private static array $grupos = [];

    public static function forgetGroups(): void
    {
        self::$grupos = [];
    }

    /** Quantidade em casa somando as marcas do mesmo produto. */
    public function groupQuantity(): float
    {
        return (float) $this->siblings()->sum(fn ($p) => (float) $p->quantity);
    }

    /** Mínimo do produto: o maior mínimo definido entre as marcas. */
    public function groupMin(): float
    {
        return (float) $this->siblings()->max(fn ($p) => (float) $p->min_quantity);
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')
            ->where('quantity', '>', 0)
            ->whereDate('expires_at', '<=', now()->addDays(self::EXPIRY_WARNING_DAYS));
    }

    /**
     * Nomes em que a primeira palavra sozinha juntaria coisas diferentes
     * (leite com leite em pó, creme de leite com creme dental...).
     * Chave: início do nome sem acento e minúsculo. Valor: categoria.
     */
    public const CATEGORIAS_COMPOSTAS = [
        'leite em po' => 'Leite em pó',
        'leite po' => 'Leite em pó',
        'leite condensado' => 'Leite condensado',
        'leite de coco' => 'Leite de coco',
        'leite coco' => 'Leite de coco',
        'leite fermentado' => 'Leite fermentado',
        'doce de leite' => 'Doce de leite',
        'creme de leite' => 'Creme de leite',
        'creme dental' => 'Creme dental',
        'creme de cabelo' => 'Creme de cabelo',
        'creme para pentear' => 'Creme de cabelo',
        'farinha de trigo' => 'Farinha de trigo',
        'farinha de mandioca' => 'Farinha de mandioca',
        'farinha de milho' => 'Farinha de milho',
        'farinha de rosca' => 'Farinha de rosca',
        'farinha lactea' => 'Farinha láctea',
        'papel higienico' => 'Papel higiênico',
        'papel toalha' => 'Papel toalha',
        'papel aluminio' => 'Papel alumínio',
        'papel manteiga' => 'Papel manteiga',
        'sabao em po' => 'Sabão em pó',
        'sabao liquido' => 'Sabão líquido',
        'sabao em barra' => 'Sabão em barra',
        'agua sanitaria' => 'Água sanitária',
        'agua mineral' => 'Água mineral',
        'agua de coco' => 'Água de coco',
        'pao de forma' => 'Pão de forma',
        'pao de queijo' => 'Pão de queijo',
        'pao de alho' => 'Pão de alho',
        'pao frances' => 'Pão francês',
        'extrato de tomate' => 'Extrato de tomate',
        'oleo de coco' => 'Óleo de coco',
        'azeite de dende' => 'Azeite de dendê',
        'milho verde' => 'Milho verde',
        'milho de pipoca' => 'Milho de pipoca',
        'batata palha' => 'Batata palha',
        'queijo ralado' => 'Queijo ralado',
        'peito de frango' => 'Frango',
        'file de frango' => 'Frango',
        'coxa de frango' => 'Frango',
        'sobrecoxa de frango' => 'Frango',
        'asa de frango' => 'Frango',
        'carne moida' => 'Carne',
        'file de peixe' => 'Peixe',
    ];

    /**
     * Categoria sugerida pelo nome: um nome composto conhecido ("Leite em pó Ninho"
     * vira "Leite em pó") ou a primeira palavra ("Molho de tomate" vira "Molho").
     * Serve para agrupar a despensa; o usuário pode trocar.
     */
    public static function guessCategory(?string $name): ?string
    {
        $chave = ShoppingList::normalize((string) $name).' ';
        foreach (self::CATEGORIAS_COMPOSTAS as $inicio => $categoria) {
            if (str_starts_with($chave, $inicio.' ')) {
                return $categoria;
            }
        }

        return self::firstWordCategory($name);
    }

    /** Primeira palavra do nome, como categoria. */
    public static function firstWordCategory(?string $name): ?string
    {
        $palavra = Str::of((string) $name)->squish()->before(' ')->replaceMatches('/[^\pL\pN-]/u', '')->toString();

        return mb_strlen($palavra) >= 2 ? self::tidyCategory($palavra) : null;
    }

    /** "  MOLHOS de tomate " vira "Molhos de tomate". */
    public static function tidyCategory(string $categoria): string
    {
        $categoria = mb_strtolower(Str::squish($categoria));

        return mb_strtoupper(mb_substr($categoria, 0, 1)).mb_substr($categoria, 1);
    }

    /** Categoria a salvar: a informada (com a grafia já usada na família) ou a sugerida pelo nome. */
    public function normalizedCategory(): ?string
    {
        $informada = trim((string) $this->category);
        if ($informada === '') {
            $informada = (string) self::guessCategory($this->name);
        }
        if ($informada === '') {
            return null;
        }

        $chave = ShoppingList::normalize($informada);
        $existente = static::withoutGlobalScope('family')
            ->where('family_id', $this->family_id)
            ->whereNotNull('category')
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->distinct()->pluck('category')
            ->first(fn ($c) => ShoppingList::normalize($c) === $chave);

        return $existente ?? self::tidyCategory($informada);
    }

    /**
     * Vai para a lista de compras: acabou (0 em casa, somando as marcas) e tem estoque mínimo.
     * Sem mínimo cadastrado o produto nunca entra sozinho.
     */
    public function needsBuying(): bool
    {
        return $this->groupMin() > 0 && $this->groupQuantity() <= 0;
    }

    /** Se, antes da última alteração salva, o produto estava zerado (e com mínimo). */
    public function estavaZerado(): bool
    {
        $outros = $this->siblings()->reject(fn ($p) => $p->id === $this->id);
        $min = max((float) $this->getOriginal('min_quantity'), (float) $outros->max(fn ($p) => (float) $p->min_quantity));
        $qtd = (float) $this->getOriginal('quantity') + (float) $outros->sum(fn ($p) => (float) $p->quantity);

        return $min > 0 && $qtd <= 0;
    }

    /** Se, antes da última alteração salva, o estoque estava abaixo do mínimo. */
    public function estavaBaixo(): bool
    {
        $outros = $this->siblings()->reject(fn ($p) => $p->id === $this->id);
        $min = max((float) $this->getOriginal('min_quantity'), (float) $outros->max(fn ($p) => (float) $p->min_quantity));
        $qtd = (float) $this->getOriginal('quantity') + (float) $outros->sum(fn ($p) => (float) $p->quantity);

        return $min > 0 && $qtd < $min;
    }

    public function isLow(): bool
    {
        $min = $this->groupMin();

        return $min > 0 && $this->groupQuantity() < $min;
    }

    public function daysToExpire(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at, false) : null;
    }

    public function expiryLabel(): ?string
    {
        $dias = $this->daysToExpire();

        return match (true) {
            $dias === null => null,
            $dias < 0 => 'Vencido há '.abs($dias).' '.(abs($dias) === 1 ? 'dia' : 'dias'),
            $dias === 0 => 'Vence hoje',
            $dias === 1 => 'Vence amanhã',
            $dias <= self::EXPIRY_WARNING_DAYS => "Vence em {$dias} dias",
            default => 'Validade '.$this->expires_at->format('d/m/Y'),
        };
    }

    /** Dias no freezer a partir dos quais o app sugere consumir logo. */
    public const FREEZER_WARNING_DAYS = 90;

    public function daysFrozen(): ?int
    {
        return $this->frozen_at ? (int) $this->frozen_at->diffInDays(now()->startOfDay()) : null;
    }

    public function frozenLabel(): ?string
    {
        $dias = $this->daysFrozen();

        return match (true) {
            $dias === null => null,
            $dias === 0 => 'Congelado hoje',
            $dias === 1 => 'Congelado ontem',
            $dias < 60 => "Congelado há {$dias} dias",
            default => 'Congelado há '.intdiv($dias, 30).' meses',
        };
    }

    public function unitLabel(): string
    {
        return $this->unit;
    }

    public function packageLabel(): ?string
    {
        if (! $this->package_size) {
            return null;
        }

        return qtd($this->package_size).' '.(self::PACKAGE_UNITS[$this->package_unit] ?? $this->package_unit);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function locationLabel(): string
    {
        return self::LOCATIONS[$this->location] ?? $this->location;
    }

    /**
     * Código de barras de verdade (EAN-8, UPC-12, EAN-13 ou GTIN-14, com dígito verificador certo).
     * Códigos internos da loja que vêm na nota (ex.: "2001") devolvem null.
     */
    public static function gtin(?string $codigo): ?string
    {
        $codigo = preg_replace('/\D/', '', (string) $codigo);
        if (! in_array(strlen($codigo), [8, 12, 13, 14], true) || ltrim($codigo, '0') === '') {
            return null;
        }

        $digitos = array_map('intval', str_split(substr($codigo, 0, -1)));
        $soma = 0;
        foreach (array_reverse($digitos) as $i => $d) {
            $soma += $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $soma % 10) % 10 === (int) substr($codigo, -1) ? $codigo : null;
    }

    /**
     * Quanto falta para voltar ao estoque mínimo (arredonda para cima em itens contáveis).
     */
    public function missingQuantity(): float
    {
        $falta = max($this->groupMin() - $this->groupQuantity(), 0);

        if ($falta > 0 && in_array($this->unit, ['un', 'pct', 'cx', 'dz'], true)) {
            $falta = ceil($falta);
        }

        if ($falta === 0.0 && $this->isLow()) {
            $falta = in_array($this->unit, ['un', 'pct', 'cx', 'dz'], true) ? 1.0 : $this->groupMin();
        }

        return $falta;
    }

    /**
     * Altera o estoque e registra o movimento. Quantidade positiva repõe, negativa consome.
     */
    public function moveStock(float $delta, string $type, ?string $note = null): StockMovement
    {
        $novo = max(round((float) $this->quantity + $delta, 3), 0);
        $efetivo = $novo - (float) $this->quantity;

        $this->forceFill(['quantity' => $novo])->save();

        return $this->movements()->create([
            'family_id' => $this->family_id,
            'user_id' => Auth::id(),
            'type' => $type,
            'quantity' => $efetivo,
            'quantity_after' => $novo,
            'note' => $note,
        ]);
    }
}
