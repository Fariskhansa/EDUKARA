<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsTeacher
{
    /**
     * Memastikan pengguna yang mengakses halaman adalah Guru aktif yang terautentikasi.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return redirect()->route('teacher.login');
        }

        $user = Auth::user();
        $teacher = $user->teacher;

        if (!$teacher || !$teacher->is_active || !$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('teacher.login')->withErrors([
                'nip' => 'Sesi berakhir atau akun tidak memiliki akses Portal Guru.',
            ]);
        }

        return $next($request);
    }
}
