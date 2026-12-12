<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureViolationAccess
{
    /**
     * Memastikan pengguna terautentikasi, aktif, dan memiliki salah satu izin RBAC pelanggaran.
     */
    public function handle(Request $request, Closure $next, string $permissions = 'violation.view'): Response
    {
        if (!Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi autentikasi berakhir. Silakan login kembali.',
                ], 401);
            }

            return redirect()->route('teacher.login');
        }

        $user = Auth::user();
        $teacher = $user->teacher;

        if (!$user->is_active || ($teacher && !$teacher->is_active)) {
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun Anda tidak aktif. Hubungi Administrator SMAN Situraja.',
                ], 403);
            }

            return redirect()->route('teacher.login')
                ->withErrors(['nip' => 'Status akun tidak aktif. Silakan hubungi Administrator SMAN Situraja.']);
        }

        $requiredPermissions = array_filter(explode('|', $permissions));
        $allowed = false;

        foreach ($requiredPermissions as $permission) {
            if ($user->hasPermission(trim($permission))) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            abort(403, 'Akses ditolak. Anda tidak memiliki hak akses untuk fitur pelanggaran ini.');
        }

        return $next($request);
    }
}
