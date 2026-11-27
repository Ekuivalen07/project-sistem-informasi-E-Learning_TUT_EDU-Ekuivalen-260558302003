<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Tolak akses dan akhiri sesi apabila akun pengguna yang sedang login berstatus blocked.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::user();

        if ($user !== null && ($user->status ?? 'active') === 'blocked') {
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun kamu sedang diblokir oleh Admin dan tidak dapat mengakses aplikasi.',
                ], 403);
            }

            return redirect()
                ->route('login')
                ->with('blocked_error', 'Akun kamu telah diblokir oleh Admin dan sesi kamu telah diakhiri.');
        }

        return $next($request);
    }
}
