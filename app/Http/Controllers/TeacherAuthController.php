<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class TeacherAuthController extends Controller
{
    /**
     * Menampilkan halaman Login Guru (NIP & Password).
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()->hasRole('admin_sistem')) {
            return redirect()->route('admin.dashboard');
        }

        if (Auth::check() && Auth::user()->teacher) {
            return redirect()->route('teacher.dashboard');
        }

        if (Auth::check() && Auth::user()->hasPermission('violation.view')) {
            return redirect()->route('violations.dashboard');
        }

        return view('auth.login-guru');
    }

    /**
     * Memproses autentikasi Guru menggunakan NIP dan Password.
     */
    public function login(Request $request): RedirectResponse
    {
        $throttleKey = 'teacher-login:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withInput($request->only('nip'))
                ->withErrors([
                    'nip' => "Terlalu banyak percobaan masuk. Mohon tunggu {$seconds} detik sebelum mencoba kembali.",
                ]);
        }

        $request->validate([
            'nip' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string'],
        ], [
            'nip.required' => 'Nomor Induk Pegawai (NIP) wajib diisi.',
            'password.required' => 'Password akun guru wajib diisi.',
        ]);

        $nip = trim($request->input('nip'));
        $password = (string) $request->input('password');

        $teacher = Teacher::with('user')->where('nip', $nip)->first();

        if (!$teacher) {
            $staffUser = User::where('username', $nip)
                ->whereDoesntHave('teacher')
                ->whereDoesntHave('student')
                ->first();

            if ($staffUser && Hash::check($password, (string) $staffUser->password) && ($staffUser->hasRole('admin_sistem') || $staffUser->hasPermission('violation.view'))) {
                if (!$staffUser->is_active) {
                    RateLimiter::hit($throttleKey, 60);

                    return back()
                        ->withInput($request->only('nip'))
                        ->withErrors([
                            'nip' => 'Status akun staf tidak aktif. Silakan hubungi Administrator SMAN Situraja.',
                        ]);
                }

                RateLimiter::clear($throttleKey);
                $staffUser->update(['last_login_at' => now()]);

                if (class_exists(ActivityLog::class)) {
                    ActivityLog::record('auth.staff_login.success', $staffUser->id, $staffUser, [
                        'ip' => $request->ip(),
                    ]);
                }

                Auth::login($staffUser);
                $request->session()->regenerate();

                $targetRoute = $staffUser->hasRole('admin_sistem') ? 'admin.dashboard' : 'violations.dashboard';

                return redirect()->route($targetRoute)
                    ->with('status', 'Selamat datang, ' . $staffUser->name . '!');
            }
        }

        if (!$teacher || !$teacher->user || !Hash::check($password, (string) $teacher->user->password)) {
            RateLimiter::hit($throttleKey, 60);

            if (class_exists(ActivityLog::class)) {
                ActivityLog::record('auth.teacher_login.failed', null, null, [
                    'nip' => $nip,
                    'reason' => 'NIP atau Password tidak sesuai',
                    'ip' => $request->ip(),
                ]);
            }

            return back()
                ->withInput($request->only('nip'))
                ->withErrors([
                    'nip' => 'NIP atau Password yang dimasukkan tidak sesuai.',
                ]);
        }

        if (!$teacher->is_active || !$teacher->user->is_active) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('nip'))
                ->withErrors([
                    'nip' => 'Status akun Guru tidak aktif. Silakan hubungi bagian Tata Usaha / Administrator SMAN Situraja.',
                ]);
        }

        RateLimiter::clear($throttleKey);

        $user = $teacher->user;
        $user->update(['last_login_at' => now()]);

        if (class_exists(ActivityLog::class)) {
            ActivityLog::record('auth.teacher_login.success', $user->id, $teacher, [
                'ip' => $request->ip(),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('teacher.dashboard')
            ->with('status', 'Selamat datang, ' . $teacher->full_name . '!');
    }

    /**
     * Mengakhiri sesi login Guru.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('teacher.login')
            ->with('status', 'Anda telah berhasil keluar dari Portal Guru.');
    }
}
