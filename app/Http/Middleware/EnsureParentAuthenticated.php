<?php

namespace App\Http\Middleware;

use App\Models\Student;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureParentAuthenticated
{
    /**
     * Memastikan pengguna memiliki session Orang Tua yang valid dan terikat pada satu siswa aktif.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $studentId = $request->session()->get('parent_portal.student_id');

        if (empty($studentId)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Silakan masuk melalui Portal Orang Tua terlebih dahulu.',
                ], 401);
            }

            return redirect()->route('parent.login');
        }

        $student = Student::where('id', (int) $studentId)
            ->where('status', 'aktif')
            ->first();

        if (!$student || !$student->hasActiveGuardian()) {
            $request->session()->forget('parent_portal');

            $msg = !$student
                ? 'Sesi berakhir atau status kesiswaan siswa tidak aktif.'
                : 'Akses Portal Orang Tua berakhir karena akun Orang Tua belum terhubung atau dinonaktifkan.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 401);
            }

            return redirect()->route('parent.login')
                ->withErrors(['nis' => $msg]);
        }

        // Menyematkan objek Student tervalidasi pada request agar tidak bergantung pada parameter URL
        $request->attributes->set('parent_student', $student);

        return $next($request);
    }
}
