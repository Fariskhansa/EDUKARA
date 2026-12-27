<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSubmission;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\ViolationCategory;
use App\Services\ViolationPointService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParentDashboardController extends Controller
{
    /**
     * Menampilkan Dashboard Orang Tua (Read-Only) yang terikat murni pada NIS di session.
     */
    public function index(Request $request, ViolationPointService $pointService): View
    {
        /** @var Student $student */
        $student = $request->attributes->get('parent_student');

        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'attendance_status' => ['nullable', 'in:hadir,terlambat,izin,sakit,alpa'],
            'violation_category_id' => ['nullable', 'integer', 'exists:violation_categories,id'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
        ]);

        $filters = [
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'attendance_status' => $validated['attendance_status'] ?? null,
            'violation_category_id' => !empty($validated['violation_category_id']) ? (int) $validated['violation_category_id'] : null,
        ];

        $violationCategories = ViolationCategory::query()
            ->orderBy('default_points')
            ->orderBy('name')
            ->get(['id', 'name', 'default_points']);

        // Informasi kelas, tahun ajaran, wali kelas, dan data wali/orang tua
        $enrollment = $student->currentEnrollment();
        $currentClass = $enrollment?->schoolClass?->load(['academicYear', 'homeroomTeacher']);
        $primaryGuardian = $student->guardians()
            ->where('guardians.is_active', true)
            ->where(function ($query) {
                $query->whereNull('guardians.user_id')
                    ->orWhereHas('user', fn ($u) => $u->where('is_active', true));
            })
            ->orderByDesc('guardian_student.is_primary_contact')
            ->first();

        // ------------------------------------------------------------------
        // A. Statistik & Riwayat Presensi Siswa (Terkunci ke $student->id)
        // ------------------------------------------------------------------
        $attendanceStatsQuery = AttendanceSubmission::query()
            ->where('student_id', $student->id)
            ->where('status', '!=', 'pending');

        if (!empty($filters['start_date'])) {
            $attendanceStatsQuery->where(
                'submitted_at',
                '>=',
                Carbon::parse($filters['start_date'], 'Asia/Jakarta')->startOfDay()
            );
        }
        if (!empty($filters['end_date'])) {
            $attendanceStatsQuery->where(
                'submitted_at',
                '<=',
                Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay()
            );
        }

        $attendanceRowsForStats = (clone $attendanceStatsQuery)
            ->select(['id', 'attendance_type', 'is_late', 'status'])
            ->get();

        $attendanceSummary = [
            'hadir_tepat' => 0,
            'terlambat' => 0,
            'izin' => 0,
            'sakit' => 0,
            'izin_sakit' => 0,
            'alpa' => 0,
            'total_kehadiran' => 0,
            'total_records' => $attendanceRowsForStats->count(),
            'persentase_kehadiran' => 0.0,
        ];

        foreach ($attendanceRowsForStats as $row) {
            $eff = $this->resolveAttendanceStatus($row);
            if ($eff === 'hadir') {
                $attendanceSummary['hadir_tepat']++;
            } elseif ($eff === 'terlambat') {
                $attendanceSummary['terlambat']++;
            } elseif ($eff === 'izin') {
                $attendanceSummary['izin']++;
            } elseif ($eff === 'sakit') {
                $attendanceSummary['sakit']++;
            } else {
                $attendanceSummary['alpa']++;
            }
        }

        $attendanceSummary['izin_sakit'] = $attendanceSummary['izin'] + $attendanceSummary['sakit'];
        $attendanceSummary['total_kehadiran'] = $attendanceSummary['hadir_tepat'] + $attendanceSummary['terlambat'];
        if ($attendanceSummary['total_records'] > 0) {
            $attendanceSummary['persentase_kehadiran'] = round(
                ($attendanceSummary['total_kehadiran'] / $attendanceSummary['total_records']) * 100,
                1
            );
        }

        $attendanceHistoryQuery = (clone $attendanceStatsQuery)
            ->with('schoolClass');

        if (!empty($filters['attendance_status'])) {
            $stFilter = $filters['attendance_status'];
            if ($stFilter === 'hadir') {
                $attendanceHistoryQuery->where('attendance_type', 'hadir')
                    ->where('is_late', false)
                    ->where('status', '!=', 'rejected');
            } elseif ($stFilter === 'terlambat') {
                $attendanceHistoryQuery->where('status', '!=', 'rejected')
                    ->where(function ($q) {
                        $q->where('attendance_type', 'terlambat')
                            ->orWhere(function ($q2) {
                                $q2->where('attendance_type', 'hadir')->where('is_late', true);
                            });
                    });
            } elseif ($stFilter === 'izin') {
                $attendanceHistoryQuery->where('attendance_type', 'izin');
            } elseif ($stFilter === 'sakit') {
                $attendanceHistoryQuery->where('attendance_type', 'sakit');
            } elseif ($stFilter === 'alpa') {
                $attendanceHistoryQuery->where(function ($q) {
                    $q->where('attendance_type', 'alpa')->orWhere('status', 'rejected');
                });
            }
        }

        $appendParams = $request->only(['start_date', 'end_date', 'attendance_status', 'violation_category_id']);

        $attendanceHistory = $attendanceHistoryQuery
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'a_page')
            ->appends($appendParams)
            ->fragment('riwayatPresensi');

        // ------------------------------------------------------------------
        // B. Statistik & Riwayat Pelanggaran Siswa (Menggunakan aturan EDUKARA)
        // ------------------------------------------------------------------
        $violationStatsFilters = [
            'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'],
        ];

        $violationBaseQuery = StudentViolation::query()
            ->where('student_violations.student_id', $student->id);

        $pointService->applyFilters($violationBaseQuery, $violationStatsFilters);

        $totalViolationPoints = (int) (clone $violationBaseQuery)->sum('student_violations.points');
        $totalViolationsCount = (int) (clone $violationBaseQuery)->count();

        $latestViolation = (clone $violationBaseQuery)
            ->with(['category', 'reporter.teacher'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        $violationHistoryQuery = StudentViolation::query()
            ->where('student_violations.student_id', $student->id)
            ->with(['category', 'schoolClass', 'reporter.teacher']);

        $pointService->applyFilters($violationHistoryQuery, $violationStatsFilters);

        if (!empty($filters['violation_category_id'])) {
            $violationHistoryQuery->where('student_violations.violation_category_id', (int) $filters['violation_category_id']);
        }

        $violationHistory = $violationHistoryQuery
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'v_page')
            ->appends($appendParams)
            ->fragment('riwayatPelanggaran');

        $warningLetters = $student->warningLetters()
            ->with('issuer.teacher')
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('issued_date')
            ->orderByDesc('id')
            ->get();
        $activeWarnings = $warningLetters->where('status', 'active')->values();

        $now = Carbon::now('Asia/Jakarta');

        return view('parent.dashboard', [
            'student' => $student,
            'currentClass' => $currentClass,
            'primaryGuardian' => $primaryGuardian,
            'filters' => $filters,
            'violationCategories' => $violationCategories,
            'attendanceSummary' => $attendanceSummary,
            'attendanceHistory' => $attendanceHistory,
            'totalViolationPoints' => $totalViolationPoints,
            'totalViolationsCount' => $totalViolationsCount,
            'latestViolation' => $latestViolation,
            'violationHistory' => $violationHistory,
            'warningLetters' => $warningLetters,
            'activeWarnings' => $activeWarnings,
            'todayFormatted' => $now->locale('id')->translatedFormat('l, d M Y'),
        ]);
    }

    /**
     * Mengklasifikasikan status kehadiran sesuai aturan EDUKARA pada Dashboard Guru & Siswa.
     */
    private function resolveAttendanceStatus(AttendanceSubmission $sub): string
    {
        $type = (string) ($sub->attendance_type ?? '');

        if ($type === 'sakit') {
            return 'sakit';
        }
        if ($type === 'izin') {
            return 'izin';
        }
        if ($type === 'alpa' || $sub->status === 'rejected') {
            return 'alpa';
        }
        if ($type === 'terlambat' || $sub->is_late === true) {
            return 'terlambat';
        }

        return 'hadir';
    }
}
