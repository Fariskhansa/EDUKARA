<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendancePeriod;
use App\Models\AttendanceSession;
use App\Models\AttendanceSubmission;
use App\Models\AttendanceValidation;
use App\Models\ClassQrCode;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PjStudentDashboardController extends Controller
{
    /**
     * Menampilkan Dashboard PJ Siswa (Absensi Harian Kelas + Import Excel Siswa Kelas).
     * Seluruh siswa kelas otomatis diset default "Hadir" jika belum ada catatan pada tanggal terpilih.
     */
    public function index(Request $request): View
    {
        [$user, $student, $pjClass] = $this->resolvePjContext($request);

        $now = Carbon::now('Asia/Jakarta');
        $todayDate = $now->toDateString();

        $rawDate = (string) $request->input('date', $todayDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            $selectedDate = $todayDate;
        } else {
            try {
                $parsed = Carbon::createFromFormat('Y-m-d', $rawDate, 'Asia/Jakarta');
                $selectedDate = $parsed && $parsed->toDateString() <= $todayDate ? $parsed->toDateString() : $todayDate;
            } catch (\Throwable $e) {
                $selectedDate = $todayDate;
            }
        }

        $pjClass->load([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ]);

        $classStudents = $pjClass->enrollments
            ->map(fn ($e) => $e->student)
            ->filter(fn ($st) => $st && $st->status === 'aktif')
            ->unique('id')
            ->sortBy('full_name')
            ->values();

        $studentIds = $classStudents->pluck('id')->all();

        $submissionsByStudent = empty($studentIds)
            ? collect()
            : AttendanceSubmission::whereIn('student_id', $studentIds)
                ->whereDate('submitted_at', $selectedDate)
                ->orderByDesc('submitted_at')
                ->get()
                ->groupBy('student_id')
                ->map(fn ($items) => $items->first());

        $counts = [
            'total_students' => $classStudents->count(),
            'recorded_count' => 0,
            'hadir' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
            'terlambat' => 0,
        ];

        $roster = [];
        foreach ($classStudents as $st) {
            /** @var AttendanceSubmission|null $sub */
            $sub = $submissionsByStudent->get($st->id);
            $isRecorded = $sub !== null;
            $effectiveType = $isRecorded ? $this->resolveEffectiveType($sub) : 'hadir';

            if ($isRecorded) {
                $counts['recorded_count']++;
            }
            if (isset($counts[$effectiveType])) {
                $counts[$effectiveType]++;
            }

            $roster[] = [
                'student' => $st,
                'submission' => $sub,
                'is_recorded' => $isRecorded,
                'attendance_type' => $effectiveType,
                'notes' => $sub?->notes ?? '',
            ];
        }

        $selectedDateObj = Carbon::parse($selectedDate, 'Asia/Jakarta');
        $selectedDateFormatted = $selectedDateObj->locale('id')->translatedFormat('l, d F Y');

        return view('student.pj-dashboard', [
            'user' => $user,
            'student' => $student,
            'pjClass' => $pjClass,
            'hasStudentRole' => $user->hasRole('siswa'),
            'selectedDate' => $selectedDate,
            'selectedDateFormatted' => $selectedDateFormatted,
            'todayDate' => $todayDate,
            'roster' => $roster,
            'counts' => $counts,
            'isSavedForDate' => $counts['recorded_count'] > 0,
        ]);
    }

    /**
     * Menyimpan absensi harian kelas yang diinput oleh PJ Siswa.
     */
    public function storeClassAttendance(Request $request): JsonResponse|RedirectResponse
    {
        [$user, $student, $pjClass] = $this->resolvePjContext($request);

        $now = Carbon::now('Asia/Jakarta');
        $todayDate = $now->toDateString();

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'students' => ['required', 'array', 'min:1'],
            'students.*.attendance_type' => ['required', 'in:hadir,terlambat,izin,sakit,alpa'],
            'students.*.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'date.required' => 'Tanggal absensi wajib diisi.',
            'students.required' => 'Daftar kehadiran siswa tidak boleh kosong.',
            'students.*.attendance_type.in' => 'Status kehadiran harus Hadir, Sakit, Izin, Alpa, atau Terlambat.',
        ]);

        $targetDate = Carbon::parse($validated['date'], 'Asia/Jakarta')->toDateString();
        if ($targetDate > $todayDate) {
            $err = 'Tanggal absensi tidak boleh melebihi hari ini.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->withErrors(['date' => $err]);
        }

        // Kunci ketat hanya pada siswa aktif yang terdaftar di kelas PJ Siswa ini
        $allowedStudentIds = $pjClass->enrollments()
            ->whereNull('left_at')
            ->whereHas('student', fn ($q) => $q->where('status', 'aktif'))
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allowedMap = array_flip($allowedStudentIds);

        $counts = [
            'hadir' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
            'terlambat' => 0,
        ];
        $savedCount = 0;

        DB::transaction(function () use (
            $validated,
            $allowedMap,
            $pjClass,
            $targetDate,
            $todayDate,
            $now,
            $user,
            $student,
            $request,
            &$counts,
            &$savedCount
        ) {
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
                    'class_id' => $pjClass->id,
                    'is_active' => true,
                ],
                [
                    'token' => Str::random(32),
                    'generated_by' => $user->id,
                    'generated_at' => $now,
                ]
            );

            foreach ($validated['students'] as $studentId => $row) {
                $sid = (int) $studentId;
                if (!isset($allowedMap[$sid])) {
                    continue;
                }

                $type = (string) ($row['attendance_type'] ?? 'hadir');
                $rawNotes = isset($row['notes']) ? trim((string) $row['notes']) : '';
                $notes = $rawNotes !== '' ? mb_substr($rawNotes, 0, 500) : "Dicatat oleh PJ Siswa ({$student->full_name})";

                $isLate = $type === 'terlambat';
                $dbStatus = $type === 'alpa' ? 'rejected' : 'accepted';

                $existing = AttendanceSubmission::where('student_id', $sid)
                    ->whereDate('submitted_at', $targetDate)
                    ->latest('submitted_at')
                    ->first();

                $fromStatus = $existing ? $existing->status : 'pending';
                $submittedAt = $existing
                    ? $existing->submitted_at
                    : ($targetDate === $todayDate
                        ? $now
                        : Carbon::parse($targetDate . ' 07:00:00', 'Asia/Jakarta'));

                if ($existing) {
                    $existing->update([
                        'class_id' => $pjClass->id,
                        'attendance_session_id' => $session->id,
                        'attendance_type' => $type,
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
                        'student_id' => $sid,
                        'class_id' => $pjClass->id,
                        'attendance_session_id' => $session->id,
                        'class_qr_code_id' => $qrCode->id,
                        'submitted_at' => $submittedAt,
                        'latitude' => StudentDashboardController::DEFAULT_LAT,
                        'longitude' => StudentDashboardController::DEFAULT_LNG,
                        'gps_accuracy_m' => null,
                        'gps_captured_at_client' => $now,
                        'distance_from_school_m' => 0.0,
                        'street_name' => StudentDashboardController::SCHOOL_STREET,
                        'address' => StudentDashboardController::SCHOOL_ADDRESS,
                        'geofence_flag' => 'inside',
                        'attendance_type' => $type,
                        'is_late' => $isLate,
                        'status' => $dbStatus,
                        'notes' => $notes,
                        'lock_version' => 0,
                        'idempotency_key' => hash('sha256', $sid . '|' . $targetDate . '|' . Str::uuid()),
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                    $valAction = $dbStatus === 'rejected' ? 'reject' : 'accept';
                }

                AttendanceValidation::create([
                    'attendance_submission_id' => $submission->id,
                    'validator_id' => $user->id,
                    'action' => $valAction,
                    'from_status' => $fromStatus,
                    'to_status' => $dbStatus,
                    'reason' => '[Absensi PJ Siswa] Status: ' . strtoupper($type) . " — {$notes}",
                    'decided_at' => $now,
                    'ip_address' => $request->ip(),
                ]);

                if (isset($counts[$type])) {
                    $counts[$type]++;
                }
                $savedCount++;
            }

            ActivityLog::record('pj_siswa.attendance.saved', $user->id, $pjClass, [
                'date' => $targetDate,
                'saved_count' => $savedCount,
                'counts' => $counts,
            ]);
        });

        $formattedDate = Carbon::parse($targetDate, 'Asia/Jakarta')->locale('id')->translatedFormat('d M Y');
        $msg = "Absensi Kelas {$pjClass->name} tanggal {$formattedDate} berhasil disimpan ({$counts['hadir']} Hadir, {$counts['sakit']} Sakit, {$counts['izin']} Izin, {$counts['alpa']} Alpa, {$counts['terlambat']} Terlambat).";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'saved_count' => $savedCount,
                'counts' => $counts,
            ], 200);
        }

        return redirect()
            ->route('pj.dashboard', ['date' => $targetDate])
            ->with('status', $msg);
    }

    /**
     * Memastikan pengguna adalah siswa aktif yang ditugaskan sebagai PJ Siswa pada kelas aktif.
     *
     * @return array{0: User, 1: Student, 2: SchoolClass}
     */
    private function resolvePjContext(Request $request): array
    {
        /** @var User $user */
        $user = Auth::user();
        /** @var Student|null $student */
        $student = $user->student;
        $pjClass = $student?->managedClass();

        if (!$student || !$pjClass) {
            $msg = 'Akses ditolak. Akun Anda tidak ditugaskan sebagai PJ Siswa pada kelas aktif mana pun.';
            abort(403, $msg);
        }

        // Sinkronisasi defensif: pastikan role RBAC 'pj_siswa' terpasang pada user PJ
        if (!$user->hasRole('pj_siswa')) {
            $pjRoleId = Role::where('name', 'pj_siswa')->value('id');
            if ($pjRoleId) {
                $user->roles()->syncWithoutDetaching([
                    $pjRoleId => ['assigned_by' => null, 'assigned_at' => now()],
                ]);
                $user->unsetRelation('roles');
            }
        }

        return [$user, $student, $pjClass];
    }

    /**
     * Menentukan status kehadiran efektif dari record AttendanceSubmission.
     */
    private function resolveEffectiveType(?AttendanceSubmission $sub): string
    {
        if (!$sub) {
            return 'hadir';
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
