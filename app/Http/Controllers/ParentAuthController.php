<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SchoolSetting;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ParentAuthController extends Controller
{
    /**
     * Menampilkan halaman Login Orang Tua (khusus input NIS siswa).
     */
    public function showLoginForm(Request $request): View|RedirectResponse
    {
        $studentId = $request->session()->get('parent_portal.student_id');
        if (!empty($studentId)) {
            $activeStudent = Student::where('id', (int) $studentId)
                ->where('status', 'aktif')
                ->first();

            if ($activeStudent && $activeStudent->hasActiveGuardian()) {
                return redirect()->route('parent.dashboard');
            }

            $request->session()->forget('parent_portal');
        }

        return view('auth.login-orang-tua');
    }

    /**
     * Memproses login Orang Tua menggunakan NIS siswa dengan Rate Limiting dan isolasi session.
     */
    public function login(Request $request): RedirectResponse
    {
        $throttleKey = 'parent-login:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withInput($request->only('nis'))
                ->withErrors([
                    'nis' => "Terlalu banyak percobaan masuk. Mohon tunggu {$seconds} detik sebelum mencoba kembali.",
                ]);
        }

        $request->validate([
            'nis' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9]+$/',
            ],
        ], [
            'nis.required' => 'Nomor Induk Siswa (NIS) wajib diisi.',
            'nis.regex' => 'Format NIS tidak valid. NIS hanya terdiri dari angka.',
            'nis.max' => 'NIS maksimal terdiri dari 20 digit angka.',
        ]);

        $nis = trim((string) $request->input('nis'));

        $student = Student::where('nis', $nis)->first();

        if (!$student) {
            RateLimiter::hit($throttleKey, 60);

            if (class_exists(ActivityLog::class)) {
                ActivityLog::record('auth.parent_login.failed', null, null, [
                    'nis' => $nis,
                    'reason' => 'NIS tidak ditemukan',
                    'ip' => $request->ip(),
                ]);
            }

            return back()
                ->withInput($request->only('nis'))
                ->withErrors([
                    'nis' => 'Nomor Induk Siswa (NIS) tidak terdaftar dalam sistem.',
                ]);
        }

        $schoolName = SchoolSetting::schoolProfile()['name'];

        if ($student->status !== 'aktif') {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('nis'))
                ->withErrors([
                    'nis' => 'Status kesiswaan siswa tidak aktif (' . ucfirst($student->status) . '). Silakan hubungi pihak ' . $schoolName . '.',
                ]);
        }

        if (!$student->hasActiveGuardian()) {
            RateLimiter::hit($throttleKey, 60);

            if (class_exists(ActivityLog::class)) {
                ActivityLog::record('auth.parent_login.failed', null, $student, [
                    'nis' => $nis,
                    'reason' => 'Akun orang tua belum terdaftar atau nonaktif',
                    'ip' => $request->ip(),
                ]);
            }

            return back()
                ->withInput($request->only('nis'))
                ->withErrors([
                    'nis' => 'Akun Orang Tua untuk siswa ini belum terdaftar atau sedang dinonaktifkan. Silakan hubungi pihak ' . $schoolName . '.',
                ]);
        }

        RateLimiter::clear($throttleKey);

        // Pastikan sesi Orang Tua terpisah secara logis dari sesi role lain (Siswa/Guru/Admin)
        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->regenerate();
        $request->session()->put('parent_portal', [
            'student_id' => (int) $student->id,
            'nis' => (string) $student->nis,
            'logged_in_at' => now('Asia/Jakarta')->toIso8601String(),
        ]);

        if (class_exists(ActivityLog::class)) {
            ActivityLog::record('auth.parent_login.success', null, $student, [
                'nis' => $student->nis,
                'ip' => $request->ip(),
            ]);
        }

        return redirect()->route('parent.dashboard')
            ->with('status', 'Selamat datang di Portal Orang Tua. Menampilkan data ananda ' . $student->full_name . '.');
    }

    /**
     * Mengakhiri session Portal Orang Tua secara aman.
     */
    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('parent_portal');

        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('parent.login')
            ->with('status', 'Anda telah berhasil keluar dari Portal Orang Tua.');
    }
}
