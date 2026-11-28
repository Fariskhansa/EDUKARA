<?php

namespace App\Http\Controllers;

use App\Models\AttendancePeriod;
use App\Models\AttendanceSession;
use App\Models\AttendanceSubmission;
use App\Models\AttendanceValidation;
use App\Models\ClassQrCode;
use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TeacherDashboardController extends Controller
{
    /**
     * Menampilkan Dashboard Guru:
     * 1. Presensi Manual Guru (Pilih Siswa -> Isi Status -> Isi Keterangan -> Validasi -> Simpan Presensi)
     * 2. Pemeriksaan Wali Kelas (Dibagi per kartu kelas -> Buka kelas & pilih tanggal -> Periksa & Koreksi -> Simpan Pemeriksaan)
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        $now = Carbon::now('Asia/Jakarta');
        $rawDate = $request->query('date', $now->toDateString());
        try {
            $selectedDate = Carbon::parse($rawDate, 'Asia/Jakarta')->toDateString();
        } catch (\Throwable $e) {
            $selectedDate = $now->toDateString();
        }

        $selectedDateFormatted = Carbon::parse($selectedDate, 'Asia/Jakarta')
            ->locale('id')
            ->translatedFormat('l, d M Y');

        // Ambil seluruh kelas aktif beserta wali kelas dan daftar siswa aktif
        $classes = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        // Ambil seluruh pengajuan presensi pada tanggal terpilih
        $submissionsOnDate = AttendanceSubmission::whereDate('submitted_at', $selectedDate)
            ->orderBy('submitted_at', 'desc')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        // Hitung rekap per kelas untuk kartu kelas
        $classSummaries = [];
        $allActiveStudents = collect();

        foreach ($classes as $schoolClass) {
            $classStudents = $schoolClass->enrollments
                ->map(fn ($enrollment) => $enrollment->student)
                ->filter(fn ($st) => $st && $st->status === 'aktif')
                ->sortBy('full_name')
                ->values();

            $counts = [
                'total' => $classStudents->count(),
                'hadir' => 0,
                'terlambat' => 0,
                'izin_sakit' => 0,
                'belum_alpa' => 0,
            ];

            foreach ($classStudents as $st) {
                $allActiveStudents->push([
                    'id' => $st->id,
                    'nis' => $st->nis,
                    'full_name' => $st->full_name,
                    'class_id' => $schoolClass->id,
                    'class_name' => $schoolClass->name,
                ]);

                $sub = $submissionsOnDate->get($st->id);
                $effType = $this->resolveEffectiveType($sub);

                if ($effType === 'hadir') {
                    $counts['hadir']++;
                } elseif ($effType === 'terlambat') {
                    $counts['terlambat']++;
                } elseif (in_array($effType, ['izin', 'sakit'], true)) {
                    $counts['izin_sakit']++;
                } else {
                    $counts['belum_alpa']++;
                }
            }

            $classSummaries[$schoolClass->id] = [
                'class' => $schoolClass,
                'counts' => $counts,
                'students' => $classStudents,
            ];
        }

        // Kelas yang sedang dibuka untuk Pemeriksaan Wali Kelas
        $selectedClassId = $request->query('class_id');
        $selectedClass = null;
        $selectedClassRoster = collect();

        if ($selectedClassId && isset($classSummaries[(int) $selectedClassId])) {
            $summary = $classSummaries[(int) $selectedClassId];
            $selectedClass = $summary['class'];
            $selectedClassRoster = $summary['students']->map(function ($st) use ($submissionsOnDate) {
                $sub = $submissionsOnDate->get($st->id);
                return [
                    'student' => $st,
                    'submission' => $sub,
                    'effective_type' => $this->resolveEffectiveType($sub),
                    'submitted_time' => $sub ? Carbon::parse($sub->submitted_at)->timezone('Asia/Jakarta')->format('H:i') . ' WIB' : null,
                    'distance_m' => $sub && $sub->distance_from_school_m !== null ? (int) round($sub->distance_from_school_m) : null,
                    'notes' => $sub?->notes ?? '',
                ];
            });
        }

        return view('teacher.dashboard', [
            'teacher' => $teacher,
            'user' => $user,
            'classes' => $classes,
            'classSummaries' => $classSummaries,
            'allActiveStudents' => $allActiveStudents->sortBy(['class_name', 'full_name'])->values(),
            'selectedClass' => $selectedClass,
            'selectedClassRoster' => $selectedClassRoster,
            'selectedDate' => $selectedDate,
            'selectedDateFormatted' => $selectedDateFormatted,
            'todayDate' => $now->toDateString(),
        ]);
    }

    /**
     * Modul 1 — Presensi Manual Guru:
     * Pilih Siswa -> Isi Status -> Isi Keterangan -> Validasi -> Simpan Presensi
     */
    public function storeManualAttendance(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'date' => ['nullable', 'date'],
            'attendance_type' => ['required', 'in:hadir,terlambat,izin,sakit,alpa'],
            'notes' => ['required', 'string', 'max:500'],
            'is_validated' => ['required', 'accepted'],
        ], [
            'student_id.required' => 'Silakan pilih siswa terlebih dahulu.',
            'attendance_type.required' => 'Status kehadiran wajib dipilih.',
            'notes.required' => 'Keterangan presensi manual wajib diisi.',
            'is_validated.required' => 'Centang konfirmasi validasi guru sebelum menyimpan presensi.',
            'is_validated.accepted' => 'Centang konfirmasi validasi guru sebelum menyimpan presensi.',
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $currentClass = $student->currentClass();
        $classId = $currentClass ? $currentClass->id : (SchoolClass::first()?->id ?? 1);

        $now = Carbon::now('Asia/Jakarta');
        $targetDate = !empty($validated['date'])
            ? Carbon::parse($validated['date'], 'Asia/Jakarta')->toDateString()
            : $now->toDateString();

        $submission = $this->upsertStudentAttendanceForDate(
            studentId: $student->id,
            classId: $classId,
            targetDate: $targetDate,
            attendanceType: $validated['attendance_type'],
            notes: $validated['notes'],
            validatorUserId: Auth::id(),
            actionTag: 'Presensi Manual Guru',
            request: $request
        );

        $msg = "Presensi manual untuk {$student->full_name} ({$student->nis}) dengan status " . strtoupper($validated['attendance_type']) . " berhasil divalidasi dan disimpan.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'data' => [
                    'submission_id' => $submission->id,
                    'student_id' => $student->id,
                    'attendance_type' => $submission->attendance_type,
                    'notes' => $submission->notes,
                ],
            ], 201);
        }

        return redirect()
            ->route('teacher.dashboard', ['class_id' => $classId, 'date' => $targetDate])
            ->with('status', $msg);
    }

    /**
     * Modul 2 — Pemeriksaan Wali Kelas:
     * Lihat Rekap Per Kelas -> Buka Kelas & Pilih Tanggal -> Periksa Data -> Koreksi Jika Ada Ketidaksesuaian -> Simpan Pemeriksaan
     */
    public function storeClassInspection(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'date' => ['required', 'date'],
            'students' => ['required', 'array'],
            'students.*.attendance_type' => ['nullable', 'in:hadir,terlambat,izin,sakit,alpa,belum'],
            'students.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::findOrFail($classId);
        $targetDate = Carbon::parse($validated['date'], 'Asia/Jakarta')->toDateString();
        $savedCount = 0;

        foreach ($validated['students'] as $studentId => $row) {
            $type = $row['attendance_type'] ?? 'belum';
            $notes = isset($row['notes']) ? trim((string) $row['notes']) : '';

            $existing = AttendanceSubmission::where('student_id', (int) $studentId)
                ->whereDate('submitted_at', $targetDate)
                ->first();

            if ($type === 'belum' && !$existing) {
                continue;
            }

            $effectiveType = $type === 'belum'
                ? $this->resolveEffectiveType($existing)
                : $type;

            if ($effectiveType === 'belum') {
                continue;
            }

            $this->upsertStudentAttendanceForDate(
                studentId: (int) $studentId,
                classId: $classId,
                targetDate: $targetDate,
                attendanceType: $effectiveType,
                notes: $notes !== '' ? $notes : ($existing?->notes ?? 'Telah diperiksa oleh Wali Kelas / Guru'),
                validatorUserId: Auth::id(),
                actionTag: 'Pemeriksaan Wali Kelas',
                request: $request
            );

            $savedCount++;
        }

        $formattedDate = Carbon::parse($targetDate, 'Asia/Jakarta')->locale('id')->translatedFormat('d M Y');
        $msg = "Hasil pemeriksaan dan koreksi kehadiran Kelas {$schoolClass->name} untuk tanggal {$formattedDate} ({$savedCount} data siswa) berhasil disimpan.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'saved_count' => $savedCount,
            ], 200);
        }

        return redirect()
            ->route('teacher.dashboard', ['class_id' => $classId, 'date' => $targetDate])
            ->with('status', $msg);
    }

    /**
     * Menyimpan atau memperbarui data presensi siswa pada tanggal tertentu
     * sekaligus mencatat log validasi guru di tabel attendance_validations.
     */
    private function upsertStudentAttendanceForDate(
        int $studentId,
        int $classId,
        string $targetDate,
        string $attendanceType,
        string $notes,
        int $validatorUserId,
        string $actionTag,
        Request $request
    ): AttendanceSubmission {
        $now = Carbon::now('Asia/Jakarta');

        $period = AttendancePeriod::where('is_active', true)->first()
            ?? AttendancePeriod::firstOrCreate(
                ['name' => 'Masuk'],
                [
                    'opens_at' => '06:00:00',
                    'closes_at' => '12:00:00',
                    'late_after' => StudentDashboardController::LATE_CUTOFF_TIME,
                    'active_days' => [1, 2, 3, 4, 5],
                    'is_active' => true,
                ]
            );

        $session = AttendanceSession::firstOrCreate(
            [
                'attendance_period_id' => $period->id,
                'session_date' => $targetDate,
            ],
            [
                'opens_at' => $targetDate . ' ' . ($period->opens_at ?? '06:00:00'),
                'closes_at' => $targetDate . ' ' . ($period->closes_at ?? '12:00:00'),
                'late_after' => $targetDate . ' ' . StudentDashboardController::LATE_CUTOFF_TIME,
                'status' => 'open',
            ]
        );

        $qrCode = ClassQrCode::firstOrCreate(
            [
                'class_id' => $classId,
                'is_active' => true,
            ],
            [
                'token' => Str::random(32),
                'generated_by' => $validatorUserId,
                'generated_at' => $now,
            ]
        );

        $isLate = $attendanceType === 'terlambat';
        $dbStatus = $attendanceType === 'alpa' ? 'rejected' : 'accepted';

        $existing = AttendanceSubmission::where('student_id', $studentId)
            ->whereDate('submitted_at', $targetDate)
            ->latest('submitted_at')
            ->first();

        $fromStatus = $existing ? $existing->status : 'pending';
        $submittedTimestamp = $existing
            ? $existing->submitted_at
            : Carbon::parse($targetDate . ' ' . ($isLate ? '06:35:00' : '06:20:00'), 'Asia/Jakarta');

        if ($existing) {
            $existing->update([
                'class_id' => $classId,
                'attendance_session_id' => $session->id,
                'attendance_type' => $attendanceType,
                'is_late' => $isLate,
                'status' => $dbStatus,
                'notes' => $notes,
                'lock_version' => $existing->lock_version + 1,
            ]);
            $submission = $existing;
            $valAction = 'revise';
        } else {
            $submission = AttendanceSubmission::create([
                'uuid' => (string) Str::uuid(),
                'student_id' => $studentId,
                'class_id' => $classId,
                'attendance_session_id' => $session->id,
                'class_qr_code_id' => $qrCode->id,
                'submitted_at' => $submittedTimestamp,
                'latitude' => StudentDashboardController::DEFAULT_LAT,
                'longitude' => StudentDashboardController::DEFAULT_LNG,
                'gps_accuracy_m' => 5.0,
                'gps_captured_at_client' => $now,
                'distance_from_school_m' => 0.0,
                'street_name' => StudentDashboardController::SCHOOL_STREET,
                'address' => StudentDashboardController::SCHOOL_ADDRESS,
                'geofence_flag' => 'inside',
                'attendance_type' => $attendanceType,
                'is_late' => $isLate,
                'status' => $dbStatus,
                'notes' => $notes,
                'lock_version' => 0,
                'idempotency_key' => hash('sha256', $studentId . '|' . $targetDate . '|' . Str::uuid()),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            $valAction = $dbStatus === 'rejected' ? 'reject' : 'accept';
        }

        AttendanceValidation::create([
            'attendance_submission_id' => $submission->id,
            'validator_id' => $validatorUserId,
            'action' => $valAction,
            'from_status' => $fromStatus,
            'to_status' => $dbStatus,
            'reason' => "[{$actionTag}] Status: " . strtoupper($attendanceType) . " — {$notes}",
            'decided_at' => $now,
            'ip_address' => $request->ip(),
        ]);

        return $submission;
    }

    /**
     * Menentukan tipe status kehadiran efektif dari record AttendanceSubmission.
     */
    private function resolveEffectiveType(?AttendanceSubmission $sub): string
    {
        if (!$sub) {
            return 'belum';
        }

        if (!empty($sub->attendance_type) && in_array($sub->attendance_type, ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'], true)) {
            return $sub->attendance_type;
        }

        if ($sub->status === 'rejected') {
            return 'alpa';
        }

        return $sub->is_late ? 'terlambat' : 'hadir';
    }
}
