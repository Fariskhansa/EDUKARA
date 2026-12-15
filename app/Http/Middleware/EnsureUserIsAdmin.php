<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Memastikan pengguna adalah Administrator Sistem aktif dan (jika disyaratkan) memiliki izin RBAC terkait.
     */
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        if (!Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi autentikasi berakhir.'], 401);
            }
            return redirect()->route('teacher.login');
        }

        $user = Auth::user();

        if (!$user->is_active) {
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            return redirect()->route('teacher.login')
                ->withErrors(['nip' => 'Status akun Administrator tidak aktif.']);
        }

        if (!$user->hasRole('admin_sistem')) {
            abort(403, 'Akses ditolak. Halaman ini khusus untuk Administrator Sistem EDUKARA.');
        }

        if ($permission !== null && trim($permission) !== '' && !$user->hasPermission(trim($permission))) {
            abort(403, 'Akses ditolak. Anda tidak memiliki izin administrasi untuk fitur ini.');
        }

        return $next($request);
    }
}
