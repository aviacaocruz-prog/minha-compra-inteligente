<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Avisos dentro do app, separados por família.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', ['avisos' => self::forCurrentFamily($request)]);
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $aviso = $request->user()->notifications()->findOrFail($id);
        $aviso->markAsRead();

        return redirect($aviso->data['url'] ?? route('avisos'));
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        self::forCurrentFamily($request)->whereNull('read_at')->each->markAsRead();

        return back()->with('status', 'Avisos marcados como lidos.');
    }

    /**
     * @return Collection<int, DatabaseNotification>
     */
    public static function forCurrentFamily(Request $request, int $limite = 60): Collection
    {
        $user = $request->user();

        return $user->notifications()->latest()->limit($limite)->get()
            ->filter(fn ($n) => (int) ($n->data['family_id'] ?? 0) === (int) $user->current_family_id)
            ->values();
    }
}
