<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainActionException;
use App\Services\DivisionSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveDivisionSession
{
    public function __construct(
        private readonly DivisionSessionService $divisionSessionService
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        if (!$user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'login' => 'Akun Anda sedang nonaktif. Hubungi Super Admin.',
            ]);
        }

        if (!$user->isDivisionAdmin()) {
            abort(403, 'Akses khusus Admin Divisi.');
        }

        try {
            $this->divisionSessionService->assertActiveSession($user, $request->session()->getId());
        } catch (DomainActionException $e) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'login' => $e->getMessage(),
            ]);
        }

        return $next($request);
    }
}
