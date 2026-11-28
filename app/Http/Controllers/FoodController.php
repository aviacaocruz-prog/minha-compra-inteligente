<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Recipe;
use App\Models\ShoppingList;
use App\Services\Ai\Assistant;
use App\Services\Ai\Prompts;
use App\Services\Ai\Schemas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * Alimentação: controle de congelados e receitas com o que a família tem em casa.
 */
class FoodController extends Controller
{
    private const SESSAO = 'receitas_sugeridas';

    public function index(Request $request, Assistant $ia): View
    {
        $congelados = Product::where('location', 'freezer')->where('quantity', '>', 0)->get()
            ->sortBy(fn (Product $p) => [$p->frozen_at?->timestamp ?? PHP_INT_MAX, $p->name])->values();

        return view('food.index', [
            'congelados' => $congelados,
            'vencendo' => Product::expiringSoon()->orderBy('expires_at')->limit(8)->get(),
            'receitas' => Recipe::latest()->get(),
            'sugestoes' => $request->session()->get(self::SESSAO, []),
            'iaAtiva' => $ia->enabled(),
        ]);
    }

    public function suggest(Request $request, Assistant $ia): RedirectResponse
    {
        $data = $request->validate(['pedido' => ['nullable', 'string', 'max:200']], [], ['pedido' => 'o pedido']);

        $produtos = Product::where('quantity', '>', 0)
            ->whereNotIn('location', ['limpeza', 'higiene'])
            ->orderByRaw('expires_at is null')->orderBy('expires_at')
            ->limit(150)->get();

        if ($produtos->isEmpty()) {
            return back()->withErrors(['pedido' => 'Cadastre os alimentos da despensa primeiro para receber sugestões.']);
        }

        $lista = $produtos->map(fn (Product $p) => '- '.$p->name.': '.qtd($p->quantity).' '.$p->unit.', '.$p->locationLabel()
            .collect([$p->expiryLabel(), $p->frozenLabel()])->filter()->map(fn ($t) => ', '.mb_strtolower($t))->implode(''))->implode("\n");

        @set_time_limit(180);

        try {
            $resposta = $ia->json(Prompts::recipes($lista, $data['pedido'] ?: 'receitas práticas do dia a dia'), Schemas::recipes(), [], 12000);
        } catch (RuntimeException $e) {
            return back()->withErrors(['pedido' => $e->getMessage()]);
        }

        $receitas = collect($resposta['recipes'] ?? [])
            ->filter(fn ($r) => filled($r['title'] ?? null) && ! empty($r['steps']))
            ->take(4)->values()->all();

        $request->session()->put(self::SESSAO, $receitas);

        return redirect()->to(route('despensa.alimentacao').'#sugestoes')
            ->with('status', $receitas ? count($receitas).' receitas sugeridas com o que você tem.' : 'Não consegui sugerir receitas agora. Tente outro pedido.');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('sugestao')) {
            $sugestao = $request->session()->get(self::SESSAO, [])[$request->integer('sugestao')] ?? null;
            abort_unless($sugestao, 410, 'A sugestão expirou. Peça novas receitas.');

            $receita = Recipe::create([
                'created_by' => $request->user()->id,
                'title' => mb_substr($sugestao['title'], 0, 120),
                'minutes' => $sugestao['minutes'] ?? null,
                'servings' => $sugestao['servings'] ?? null,
                'ingredients' => array_values(array_unique([...($sugestao['uses'] ?? []), ...($sugestao['missing'] ?? [])])),
                'steps' => array_values($sugestao['steps']),
                'source' => 'ia',
            ]);
        } else {
            $data = $request->validate([
                'title' => ['required', 'string', 'max:120'],
                'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
                'servings' => ['nullable', 'integer', 'min:1', 'max:100'],
                'ingredients' => ['required', 'string', 'max:3000'],
                'steps' => ['required', 'string', 'max:6000'],
            ], [], ['title' => 'o nome', 'ingredients' => 'os ingredientes', 'steps' => 'o modo de preparo', 'minutes' => 'o tempo', 'servings' => 'as porções']);

            $receita = Recipe::create([
                'created_by' => $request->user()->id,
                'title' => trim($data['title']),
                'minutes' => $data['minutes'] ?? null,
                'servings' => $data['servings'] ?? null,
                'ingredients' => $this->lines($data['ingredients']),
                'steps' => $this->lines($data['steps']),
                'source' => 'manual',
            ]);
        }

        return redirect()->route('despensa.receitas.show', $receita)->with('status', 'Receita salva.');
    }

    public function show(Recipe $recipe): View
    {
        return view('food.recipe', ['receita' => $recipe, 'ingredientes' => $this->checkPantry($recipe)]);
    }

    public function destroy(Recipe $recipe): RedirectResponse
    {
        $recipe->delete();

        return redirect()->route('despensa.alimentacao')->with('status', 'Receita removida.');
    }

    public function addMissingToList(Request $request, Recipe $recipe): RedirectResponse
    {
        $faltam = $this->checkPantry($recipe)->where('tem', false);

        if ($faltam->isEmpty()) {
            return back()->with('status', 'Você já tem tudo em casa para esta receita.');
        }

        $lista = ShoppingList::currentOrNew($request->user()->id);
        $faltam->each(fn ($i) => $lista->addItem(mb_substr($i['nome'], 0, 120), 1, 'un', $i['produto']));

        return back()->with('status', $faltam->count().' ingredientes adicionados à '.$lista->name.'.');
    }

    /**
     * Marca quais ingredientes a família tem (produto da despensa com quantidade).
     *
     * @return Collection<int, array{nome: string, tem: bool, produto: ?Product}>
     */
    private function checkPantry(Recipe $receita): Collection
    {
        $produtos = Product::get(['id', 'name', 'unit', 'quantity']);

        return collect($receita->ingredients)->map(function (string $nome) use ($produtos) {
            $alvo = $this->key($nome);
            $palavras = explode(' ', $alvo);
            // Primeiro o nome inteiro; depois a palavra principal do produto ("Arroz tipo 1" casa com "2 xícaras de arroz").
            $produto = $produtos->first(fn (Product $p) => $alvo !== '' && ($c = $this->key($p->name)) !== '' && (str_contains($alvo, $c) || str_contains($c, $alvo)))
                ?? $produtos->first(function (Product $p) use ($palavras) {
                    $principal = collect(explode(' ', $this->key($p->name)))->first(fn ($w) => strlen($w) >= 3);

                    return $principal && in_array($principal, $palavras, true);
                });

            return ['nome' => $nome, 'tem' => $produto && (float) $produto->quantity > 0, 'produto' => $produto];
        });
    }

    private function key(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->replaceMatches('/[^a-z ]+/', ' ')->squish()->toString();
    }

    /**
     * @return list<string>
     */
    private function lines(string $texto): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $texto))
            ->map(fn ($l) => trim(preg_replace('/^\s*([-*•]|\d+[.)])\s*/u', '', $l)))
            ->filter()->take(60)->values()->all();
    }
}
