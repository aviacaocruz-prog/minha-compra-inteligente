<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FamilyController extends Controller
{
    public function create(Request $request): View
    {
        return view('family.create', [
            'hasFamilies' => $request->user()->families()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $data) {
            $family = Family::create(['name' => $data['name'], 'owner_id' => $user->id]);
            $family->addMember($user, Family::ROLE_OWNER);
            $user->switchFamily($family);
        });

        return redirect()->route('inicio')->with('status', 'Família criada. Convide quem mora com você pelo Perfil.');
    }

    public function join(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $code = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $data['code']));
        $family = Family::where('invite_code', $code)->first();

        if (! $family) {
            return back()->withErrors(['code' => 'Código de convite inválido ou expirado.'])->withInput();
        }

        return $this->addToFamily($request->user(), $family);
    }

    public function showInvite(Request $request, string $code): View|RedirectResponse
    {
        $family = Family::where('invite_code', Str::upper($code))->first();

        if (! $family) {
            return redirect()->route('inicio')->withErrors(['code' => 'Convite inválido ou expirado.']);
        }

        return view('family.invite', ['family' => $family, 'code' => $family->invite_code]);
    }

    public function acceptInvite(Request $request, string $code): RedirectResponse
    {
        $family = Family::where('invite_code', Str::upper($code))->first();

        if (! $family) {
            return redirect()->route('inicio')->withErrors(['code' => 'Convite inválido ou expirado.']);
        }

        return $this->addToFamily($request->user(), $family);
    }

    public function switch(Request $request, Family $family): RedirectResponse
    {
        abort_unless($family->hasMember($request->user()), 403);

        $request->user()->switchFamily($family);

        return redirect()->route('inicio')->with('status', "Agora você está em {$family->name}.");
    }

    public function update(Request $request): RedirectResponse
    {
        $family = $request->user()->activeFamily();
        abort_unless($request->user()->ownsFamily($family), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'monthly_budget' => ['nullable', 'string', 'max:20'],
        ]);

        $family->update([
            'name' => $data['name'],
            'monthly_budget' => parse_brl($data['monthly_budget'] ?? null),
        ]);

        return back()->with('status', 'Dados da família atualizados.');
    }

    public function regenerateInvite(Request $request): RedirectResponse
    {
        $family = $request->user()->activeFamily();
        abort_unless($request->user()->ownsFamily($family), 403);

        $family->regenerateInviteCode();

        return back()->with('status', 'Novo código de convite gerado. O anterior deixou de funcionar.');
    }

    public function removeMember(Request $request, User $member): RedirectResponse
    {
        $family = $request->user()->activeFamily();
        abort_unless($request->user()->ownsFamily($family), 403);
        abort_if($member->id === $family->owner_id, 422, 'O dono não pode ser removido.');
        abort_unless($family->hasMember($member), 404);

        $family->members()->detach($member->id);

        if ($member->current_family_id === $family->id) {
            $member->forceFill(['current_family_id' => null])->save();
        }

        return back()->with('status', "{$member->name} saiu da família.");
    }

    public function leave(Request $request): RedirectResponse
    {
        $user = $request->user();
        $family = $user->activeFamily();

        if ($user->ownsFamily($family)) {
            return back()->withErrors(['family' => 'Você é o dono desta família e não pode sair dela.']);
        }

        $family->members()->detach($user->id);
        $user->forceFill(['current_family_id' => null])->save();

        return redirect()->route('inicio')->with('status', "Você saiu de {$family->name}.");
    }

    private function addToFamily(User $user, Family $family): RedirectResponse
    {
        if (! $family->hasMember($user)) {
            $family->addMember($user);
        }

        $user->switchFamily($family);

        return redirect()->route('inicio')->with('status', "Bem-vindo(a) à {$family->name}!");
    }
}
