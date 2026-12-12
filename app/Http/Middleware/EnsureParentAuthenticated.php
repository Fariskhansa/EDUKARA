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

        if (!$student) {
            $request->session()->forget('parent_portal');

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi berakhir atau data kesiswaan anak sudah tidak aktif.',
                ], 401);
            }

            return redirect()->route('parent.login')
                ->withErrors(['nis' => 'Sesi berakhir atau status kesiswaan siswa tidak aktif.']);
        }

        // Menyematkan objek Student tervalidasi pada request agar tidak bergantung pada parameter URL
        $request->attributes->set('parent_student', $student);

        return $next($request);
    }
}
