<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendancePeriod;
use App\Models\AttendanceSession;
use App\Models\AttendanceSubmission;
use App\Models\AttendanceValidation;
use App\Models\ClassQrCode;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
use App\Models\User;
use App\Models\ViolationCategory;
use App\Services\ViolationPointService;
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
     * Menampilkan Dashboard Guru — Halaman Monitoring & Pemeriksaan Absensi Kelas.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        if (!$user->hasPermission('attendance.view_all')) {
            if ($user->hasPermission('violation.view')) {
                return redirect()->route('teacher.violations');
            }
            if (StudentWarningLetter::canUserView($user)) {
                return redirect()->route('teacher.warnings.index');
            }
            return redirect()->route('teacher.profile.index');
        }

        $now = Carbon::now('Asia/Jakarta');
        $rawDate = $request->input('date', $now->toDateString());
        try {
            $selectedDate = Carbon::parse($rawDate, 'Asia/Jakarta')->toDateString();
        } catch (\Throwable $e) {
            $selectedDate = $now->toDateString();
        }

        $selectedDateFormatted = Carbon::parse($selectedDate, 'Asia/Jakarta')
            ->locale('id')
            ->translatedFormat('l, d M Y');

        $scope = $this->resolveHomeroomScope($user);
        $restrictToHomeroomOnly = $scope['restrict'];
        $homeroomClassIds = $scope['homeroom_class_ids'];

        // Ambil kelas aktif sesuai cakupan (Wali Kelas: khusus kelas perwaliannya; Guru non-wali/Pimpinan: semua kelas)
        $classes = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->when($restrictToHomeroomOnly, fn ($q) => $q->whereIn('id', $homeroomClassIds))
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
                'pending' => 0,
            ];

            foreach ($classStudents as $st) {
                $sub = $submissionsOnDate->get($st->id);
                if ($sub && $sub->status === 'pending') {
                    $counts['pending']++;
                }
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
        $selectedClassId = $request->input('class_id');
        if ($restrictToHomeroomOnly && !$request->filled('class_id') && !$request->boolean('close') && $classes->count() === 1) {
            $selectedClassId = $classes->first()->id;
        }
        $selectedClass = null;
        $selectedClassRoster = collect();

        $canVerifySelectedClass = false;
        if ($selectedClassId && isset($classSummaries[(int) $selectedClassId])) {
            $summary = $classSummaries[(int) $selectedClassId];
            $selectedClass = $summary['class'];
            $canVerifySelectedClass = $selectedClass->homeroom_teacher_id !== null
                ? ((int) ($teacher?->id) === (int) $selectedClass->homeroom_teacher_id)
                : ($user->hasPermission('attendance.validate') || $user->hasPermission('attendance.revise_decision'));
            $selectedClassRoster = $summary['students']->map(function ($st) use ($submissionsOnDate) {
                $sub = $submissionsOnDate->get($st->id);
                return [
                    'student' => $st,
                    'submission' => $sub,
                    'is_pending' => $sub && $sub->status === 'pending',
                    'is_verified' => $sub && $sub->status !== 'pending',
                    'effective_type' => $this->resolveEffectiveType($sub),
                    'submitted_time' => $sub ? Carbon::parse($sub->submitted_at)->timezone('Asia/Jakarta')->format('H:i') . ' WIB' : null,
                    'distance_m' => $sub && $sub->distance_from_school_m !== null ? (int) round($sub->distance_from_school_m) : null,
                    'notes' => $sub?->notes ?? '',
                ];
            });
        }

        $selectedMonth = Carbon::parse($selectedDate, 'Asia/Jakarta')->format('Y-m');
        $availableMonths = [];
        $startMonthCursor = Carbon::create(2026, 7, 1, 0, 0, 0, 'Asia/Jakarta');
        for ($m = 0; $m < 12; $m++) {
            $cursor = $startMonthCursor->copy()->addMonths($m);
            $availableMonths[$cursor->format('Y-m')] = $cursor->locale('id')->translatedFormat('F Y');
        }
        if (!isset($availableMonths[$selectedMonth])) {
            $availableMonths[$selectedMonth] = Carbon::parse($selectedDate, 'Asia/Jakarta')->locale('id')->translatedFormat('F Y');
        }

        // --- Data Grafik Monitoring Kehadiran (Grafik Batang + Grafik Pie, filter per kelas & bulan) ---
        if ($request->query->has('chart_class_id')) {
            $rawChartClassId = $request->input('chart_class_id');
            $chartClassId = ($rawChartClassId !== null && $rawChartClassId !== '' && isset($classSummaries[(int) $rawChartClassId]))
                ? (int) $rawChartClassId
                : null;
        } else {
            $chartClassId = $selectedClass?->id;
        }

        $rawChartMonth = (string) $request->input('chart_month', $selectedMonth);
        if (!preg_match('/^\d{4}-\d{2}$/', $rawChartMonth)) {
            $rawChartMonth = $selectedMonth;
        }
        try {
            $chartMonthStart = Carbon::createFromFormat('Y-m-d', $rawChartMonth . '-01', 'Asia/Jakarta')->startOfMonth();
        } catch (\Throwable $e) {
            $rawChartMonth = $selectedMonth;
            $chartMonthStart = Carbon::createFromFormat('Y-m-d', $rawChartMonth . '-01', 'Asia/Jakarta')->startOfMonth();
        }
        $chartMonthEnd = $chartMonthStart->copy()->endOfMonth();
        $chartMonthLabel = $chartMonthStart->copy()->locale('id')->translatedFormat('F Y');
        if (!isset($availableMonths[$rawChartMonth])) {
            $availableMonths[$rawChartMonth] = $chartMonthLabel;
        }

        $chartClass = $chartClassId ? ($classSummaries[$chartClassId]['class'] ?? null) : null;
        $chartStudentIds = $chartClassId
            ? $classSummaries[$chartClassId]['students']->pluck('id')->all()
            : collect($classSummaries)->flatMap(fn ($s) => $s['students']->pluck('id'))->unique()->values()->all();

        $chartCounts = [
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
        ];

        if (!empty($chartStudentIds)) {
            $chartSubs = AttendanceSubmission::whereIn('student_id', $chartStudentIds)
                ->where('status', '!=', 'pending')
                ->whereDate('submitted_at', '>=', $chartMonthStart->toDateString())
                ->whereDate('submitted_at', '<=', $chartMonthEnd->toDateString())
                ->orderBy('submitted_at', 'desc')
                ->get();

            $seenChartKeys = [];
            foreach ($chartSubs as $sub) {
                $dKey = Carbon::parse($sub->submitted_at)->timezone('Asia/Jakarta')->toDateString();
                $pairKey = $sub->student_id . '|' . $dKey;
                if (isset($seenChartKeys[$pairKey])) {
                    continue;
                }
                $seenChartKeys[$pairKey] = true;

                $eff = $this->resolveEffectiveType($sub);
                if (isset($chartCounts[$eff])) {
                    $chartCounts[$eff]++;
                }
            }
        }

        $attendanceChartData = [
            'class_id' => $chartClassId,
            'class_label' => $chartClass ? ('Kelas ' . $chartClass->name) : ($restrictToHomeroomOnly ? 'Semua Kelas Perwalian' : 'Semua Kelas'),
            'month' => $rawChartMonth,
            'month_label' => $chartMonthLabel,
            'labels' => ['Hadir', 'Terlambat', 'Sakit', 'Izin', 'Alpa'],
            'values' => [
                $chartCounts['hadir'],
                $chartCounts['terlambat'],
                $chartCounts['sakit'],
                $chartCounts['izin'],
                $chartCounts['alpa'],
            ],
            'colors' => ['#16a34a', '#d97706', '#7c3aed', '#0284c7', '#dc2626'],
            'total' => array_sum($chartCounts),
        ];

        $canViewViolation = $user->hasPermission('violation.view');
        $totalViolationsBadge = $canViewViolation
            ? StudentViolation::where('status', 'recorded')->count()
            : 0;
        $activeWarningsBadge = StudentWarningLetter::where('status', 'active')->count();

        return view('teacher.dashboard', [
            'teacher' => $teacher,
            'user' => $user,
            'classes' => $classes,
            'classSummaries' => $classSummaries,
            'selectedClass' => $selectedClass,
            'selectedClassRoster' => $selectedClassRoster,
            'canVerifySelectedClass' => $canVerifySelectedClass,
            'restrictToHomeroomOnly' => $restrictToHomeroomOnly,
            'selectedDate' => $selectedDate,
            'selectedDateFormatted' => $selectedDateFormatted,
            'selectedMonth' => $selectedMonth,
            'availableMonths' => $availableMonths,
            'todayDate' => $now->toDateString(),
            'attendanceChartData' => $attendanceChartData,
            'canViewViolation' => $canViewViolation,
            'totalViolationsBadge' => $totalViolationsBadge,
            'activeWarningsBadge' => $activeWarningsBadge,
        ]);
    }

    /**
     * Menampilkan Halaman Pelanggaran Siswa Terpisah di Portal Guru.
     */
    public function violations(Request $request, ViolationPointService $pointService): View
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        if (!$user->hasPermission('violation.view')) {
            abort(403, 'Anda tidak memiliki izin mengakses modul Pelanggaran Siswa.');
        }

        $canViewViolation = true;
        $canCreateViolation = $user->hasPermission('violation.create');
        $canManageCategories = $user->hasPermission('violation.manage_categories');
        $canExportViolation = $user->hasPermission('report.export');

        $classes = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $vTab = (string) $request->input('v_tab', 'data');
        if (!in_array($vTab, ['data', 'laporan', 'analitik', 'jenis'], true)) {
            $vTab = 'data';
        }
        if ($vTab === 'jenis' && !$canManageCategories) {
            $vTab = 'data';
        }

        $vStartDate = $request->filled('v_start_date') ? (string) $request->input('v_start_date') : null;
        $vEndDate = $request->filled('v_end_date') ? (string) $request->input('v_end_date') : null;
        $vClassId = $request->filled('v_class_id') ? (int) $request->input('v_class_id') : null;
        $vRawGrade = trim((string) $request->input('v_grade_level', ''));
        $vGradeLevel = in_array($vRawGrade, ['10', '11', '12'], true) ? (int) $vRawGrade : null;
        $vMonth = trim((string) $request->input('v_month', ''));
        $vMonth = ($vMonth !== '' && preg_match('/^\d{4}-\d{2}$/', $vMonth)) ? $vMonth : null;
        $vSearch = trim((string) $request->input('v_search', ''));

        if ($vStartDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vStartDate)) {
            $vStartDate = null;
        }
        if ($vEndDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vEndDate)) {
            $vEndDate = null;
        }
        if ($vStartDate && $vEndDate && $vEndDate < $vStartDate) {
            $vEndDate = $vStartDate;
        }

        $vAvailableGrades = [
            10 => 'Kelas X',
            11 => 'Kelas XI',
            12 => 'Kelas XII',
        ];
        $vAvailableMonths = [];
        $vMonthCursor = Carbon::create(2026, 7, 1, 0, 0, 0, 'Asia/Jakarta');
        for ($m = 0; $m < 12; $m++) {
            $cur = $vMonthCursor->copy()->addMonths($m);
            $vAvailableMonths[$cur->format('Y-m')] = $cur->locale('id')->translatedFormat('F Y');
        }
        $nowMonthKey = Carbon::now('Asia/Jakarta')->format('Y-m');
        if (!isset($vAvailableMonths[$nowMonthKey])) {
            $vAvailableMonths[$nowMonthKey] = Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('F Y');
        }
        if ($vMonth && !isset($vAvailableMonths[$vMonth])) {
            try {
                $vAvailableMonths[$vMonth] = Carbon::createFromFormat('Y-m-d', $vMonth . '-01', 'Asia/Jakarta')->locale('id')->translatedFormat('F Y');
            } catch (\Throwable $e) {
                $vMonth = null;
            }
        }
        ksort($vAvailableMonths);

        $vBaseFilters = [
            'start_date' => $vStartDate,
            'end_date' => $vEndDate,
            'class_id' => $vClassId,
            'grade_level' => $vGradeLevel,
            'month' => $vMonth,
        ];
        $vDataFilters = array_merge($vBaseFilters, ['search' => $vSearch]);

        $violationsQuery = StudentViolation::query()
            ->with(['student', 'schoolClass', 'category', 'reporter.teacher']);
        $pointService->applyFilters($violationsQuery, $vDataFilters);
        $violations = $violationsQuery
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'v_page')
            ->withQueryString();

        $reportQuery = StudentViolation::query()
            ->with(['student', 'schoolClass', 'category', 'reporter.teacher']);
        $pointService->applyFilters($reportQuery, $vBaseFilters);
        $violationReportRows = $reportQuery
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $violationSummary = $pointService->getSummaryMetrics($vBaseFilters);
        $violationStudentRecap = $pointService->getStudentAccumulationRecap($vBaseFilters);
        $violationCharts = $pointService->getDashboardChartData($vBaseFilters);
        $studentPointsMap = $pointService->getAllStudentPointsMap();

        $activeViolationCategories = ViolationCategory::query()
            ->where('is_active', true)
            ->orderBy('default_points')
            ->orderBy('name')
            ->get();

        $allViolationCategories = ViolationCategory::query()
            ->withCount([
                'violations as recorded_violations_count' => fn ($q) => $q->where('status', 'recorded'),
                'violations as total_usage_count',
            ])
            ->orderBy('default_points')
            ->orderBy('name')
            ->get();

        $violationStudentOptions = $classes
            ->flatMap(function ($cls) use ($studentPointsMap) {
                return $cls->enrollments
                    ->map(fn ($enrollment) => $enrollment->student)
                    ->filter(fn ($st) => $st && $st->status === 'aktif')
                    ->map(function ($st) use ($cls, $studentPointsMap) {
                        return [
                            'id' => (int) $st->id,
                            'nis' => (string) $st->nis,
                            'full_name' => (string) $st->full_name,
                            'class_id' => (int) $cls->id,
                            'class_name' => (string) $cls->name,
                            'total_points' => (int) ($studentPointsMap[$st->id]['total_points'] ?? 0),
                        ];
                    });
            })
            ->sortBy('full_name')
            ->values();

        return view('teacher.violations', [
            'teacher' => $teacher,
            'user' => $user,
            'classes' => $classes,
            'canViewViolation' => $canViewViolation,
            'canCreateViolation' => $canCreateViolation,
            'canManageCategories' => $canManageCategories,
            'canExportViolation' => $canExportViolation,
            'totalViolationsBadge' => StudentViolation::where('status', 'recorded')->count(),
            'activeWarningsBadge' => StudentWarningLetter::where('status', 'active')->count(),
            'vTab' => $vTab,
            'vFilters' => $vDataFilters,
            'vAvailableGrades' => $vAvailableGrades,
            'vAvailableMonths' => $vAvailableMonths,
            'violations' => $violations,
            'violationReportRows' => $violationReportRows,
            'violationSummary' => $violationSummary,
            'violationStudentRecap' => $violationStudentRecap,
            'violationCharts' => $violationCharts,
            'studentPointsMap' => $studentPointsMap,
            'activeViolationCategories' => $activeViolationCategories,
            'allViolationCategories' => $allViolationCategories,
            'violationStudentOptions' => $violationStudentOptions,
        ]);
    }

    /**
     * Pemeriksaan Wali Kelas:
     * Lihat Rekap Per Kelas -> Buka Kelas & Pilih Tanggal -> Periksa Data -> Koreksi Jika Ada Ketidaksesuaian -> Simpan Pemeriksaan
     */
    public function storeClassInspection(Request $request): JsonResponse|RedirectResponse
    {
        $authUser = Auth::user();
        if (!$authUser->hasPermission('attendance.validate') && !$authUser->hasPermission('attendance.revise_decision')) {
            abort(403, 'Anda tidak memiliki izin memvalidasi atau mengubah status presensi siswa.');
        }

        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'date' => ['required', 'date'],
            'students' => ['required', 'array'],
            'students.*.attendance_type' => ['nullable', 'in:hadir,terlambat,izin,sakit,alpa,belum'],
            'students.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::with('homeroomTeacher')->findOrFail($classId);

        if ($schoolClass->homeroom_teacher_id !== null) {
            if ((int) ($authUser->teacher?->id) !== (int) $schoolClass->homeroom_teacher_id) {
                $err = "Hanya Wali Kelas {$schoolClass->name} ({$schoolClass->homeroomTeacher?->full_name}) yang berwenang memverifikasi absensi kelas ini.";
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $err], 403)
                    : back()->withErrors(['class_id' => $err]);
            }
        }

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

        ActivityLog::record('teacher.attendance.verified', Auth::id(), $schoolClass, [
            'date' => $targetDate,
            'verified_count' => $savedCount,
        ]);

        $formattedDate = Carbon::parse($targetDate, 'Asia/Jakarta')->locale('id')->translatedFormat('d M Y');
        $msg = "Absensi Kelas {$schoolClass->name} tanggal {$formattedDate} ({$savedCount} siswa) berhasil diverifikasi oleh Wali Kelas dan kini sudah masuk ke monitoring akun siswa & orang tua.";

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
     * Export ke Excel (.xlsx) data Pemeriksaan Wali Kelas selama 1 bulan penuh
     * sesuai format:
     * Baris 1-5 : Kosong
     * Baris 6   : ,,Bulan <Nama Bulan Tahun>
     * Baris 7   : ,,Minggu 1,,,,,Minggu 2,,,,,Minggu 3,,,,,Minggu 4,,,,,Minggu 5,,,,
     * Baris 8   : Daftar NIS Siswa,Daftar Nama Siswa,senin,selasa,rabu,kamis,jumat (x5 minggu)
     * Baris 9+  : <NIS>,<Nama>,<Status per hari Senin-Jumat dalam sebulan>
     */
    public function exportClassInspection(Request $request)
    {
        $authUser = Auth::user();
        $scope = $this->resolveHomeroomScope($authUser);

        $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'date' => ['nullable', 'date'],
        ]);

        $targetClassId = (int) $request->input('class_id');
        if ($scope['restrict']) {
            if (!in_array($targetClassId, $scope['homeroom_class_ids'], true)) {
                abort(403, 'Wali Kelas hanya dapat mengekspor data absensi kelas perwaliannya.');
            }
        } elseif (!$authUser->hasPermission('report.export') || !$authUser->hasPermission('attendance.view_all')) {
            abort(403, 'Anda tidak memiliki izin mengekspor data presensi kelas.');
        }

        $now = Carbon::now('Asia/Jakarta');
        $rawMonth = $request->input('month');
        $rawDate = $request->input('date', $now->toDateString());

        try {
            if (!empty($rawMonth)) {
                $targetDateObj = Carbon::parse($rawMonth . '-01', 'Asia/Jakarta');
            } else {
                $targetDateObj = Carbon::parse($rawDate, 'Asia/Jakarta');
            }
        } catch (\Throwable $e) {
            $targetDateObj = $now->copy();
        }

        $selectedMonthYm = $targetDateObj->format('Y-m');
        $monthStart = $targetDateObj->copy()->startOfMonth();
        $monthEnd = $targetDateObj->copy()->endOfMonth();
        $monthLabel = $targetDateObj->copy()->locale('id')->translatedFormat('F Y');

        // Cari hari kerja (Senin-Jumat) pertama di bulan tersebut sebagai patokan Minggu 1
        $firstWeekday = $monthStart->copy();
        while ($firstWeekday->isWeekend()) {
            $firstWeekday->addDay();
        }
        $currentMonday = $firstWeekday->copy()->startOfWeek(Carbon::MONDAY);

        // Bentuk seluruh minggu secara dinamis agar semua tanggal hari kerja (Senin-Jumat) dalam 1 bulan terpenuhi
        $slotDates = [];
        $weekHeaders = [];
        $weekIdx = 0;

        while ($currentMonday->lte($monthEnd)) {
            $inMonthDays = [];
            $weekSlots = [];

            for ($day = 0; $day < 5; $day++) {
                $cellDate = $currentMonday->copy()->addDays($day);
                if ($cellDate->month === $monthStart->month) {
                    $inMonthDays[] = $cellDate;
                    $weekSlots[] = $cellDate->toDateString();
                } else {
                    $weekSlots[] = null;
                }
            }

            if (!empty($inMonthDays)) {
                $weekNum = $weekIdx + 1;
                $firstInMonth = $inMonthDays[0];
                $lastInMonth = $inMonthDays[count($inMonthDays) - 1];

                if ($firstInMonth->isSameDay($lastInMonth)) {
                    $rangeStr = $firstInMonth->copy()->locale('id')->translatedFormat('d M Y');
                } else {
                    $rangeStr = $firstInMonth->copy()->locale('id')->translatedFormat('d M')
                        . ' - '
                        . $lastInMonth->copy()->locale('id')->translatedFormat('d M Y');
                }

                $weekHeaders[$weekIdx] = "Minggu {$weekNum} ({$rangeStr})";
                foreach ($weekSlots as $s) {
                    $slotDates[] = $s;
                }
                $weekIdx++;
            }

            $currentMonday->addWeek();
        }

        $schoolClass = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])->findOrFail((int) $request->input('class_id'));

        $classStudents = $schoolClass->enrollments
            ->map(fn ($enrollment) => $enrollment->student)
            ->filter(fn ($st) => $st && $st->status === 'aktif')
            ->sortBy('full_name')
            ->values();

        $studentIds = $classStudents->pluck('id')->all();

        // Ambil seluruh data presensi terverifikasi siswa kelas tersebut pada bulan terpilih
        $monthlySubmissions = AttendanceSubmission::whereIn('student_id', $studentIds)
            ->where('status', '!=', 'pending')
            ->whereDate('submitted_at', '>=', $monthStart->toDateString())
            ->whereDate('submitted_at', '<=', $monthEnd->toDateString())
            ->orderBy('submitted_at', 'desc')
            ->get();

        $submissionsMap = [];
        foreach ($monthlySubmissions as $sub) {
            $dateKey = Carbon::parse($sub->submitted_at)->timezone('Asia/Jakarta')->toDateString();
            if (!isset($submissionsMap[$sub->student_id][$dateKey])) {
                $submissionsMap[$sub->student_id][$dateKey] = $sub;
            }
        }

        $shortStatusLabels = [
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpha',
        ];

        $summaryTotals = [
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
        ];

        $studentRows = [];
        foreach ($classStudents as $st) {
            $rowCells = [
                (string) $st->nis,
                (string) $st->full_name,
            ];

            foreach ($slotDates as $slotDateStr) {
                if ($slotDateStr === null) {
                    $rowCells[] = '';
                    continue;
                }

                $sub = $submissionsMap[$st->id][$slotDateStr] ?? null;
                if (!$sub) {
                    $rowCells[] = '';
                    continue;
                }

                $eff = $this->resolveEffectiveType($sub);
                $rowCells[] = $shortStatusLabels[$eff] ?? '';

                if (isset($summaryTotals[$eff])) {
                    $summaryTotals[$eff]++;
                }
            }

            $studentRows[] = $rowCells;
        }

        $xlsxBinary = $this->generateMonthlyClassInspectionXlsx(
            className: $schoolClass->name,
            monthLabel: $monthLabel,
            weekHeaders: $weekHeaders,
            studentRows: $studentRows,
            summaryTotals: $summaryTotals
        );

        $safeClassName = preg_replace('/[^A-Za-z0-9\-_]/', '_', $schoolClass->name);
        $fileName = "Rekap_Bulanan_Kelas_{$safeClassName}_{$selectedMonthYm}.xlsx";

        return response($xlsxBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Membuat file OpenXML Excel (.xlsx) rekap bulanan per kelas lengkap dengan
     * tabel Summary numeric asli + Native Excel Bar Chart & Pie Chart (OpenXML DrawingML/ChartML).
     */
    private function generateMonthlyClassInspectionXlsx(
        string $className,
        string $monthLabel,
        array $weekHeaders,
        array $studentRows,
        array $summaryTotals
    ): string {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $cleanClass = trim((string) preg_replace('/[\\\\\/\?\*\[\]\:]+/', '-', $className));
        $sheetTitle = mb_substr('Kelas ' . ($cleanClass !== '' ? $cleanClass : 'Siswa'), 0, 31);
        $formulaSheetRef = "'" . str_replace("'", "''", $sheetTitle) . "'";

        $colLetter = function (int $index): string {
            $letter = '';
            $n = $index + 1;
            while ($n > 0) {
                $rem = ($n - 1) % 26;
                $letter = chr(65 + $rem) . $letter;
                $n = intdiv($n - 1, 26);
            }
            return $letter;
        };

        $sheetRowsXml = '';
        $rowNum = 1;
        $numWeeks = max(1, count($weekHeaders));
        $totalCols = 2 + ($numWeeks * 5);

        $addRow = function (array $cells, int $styleIndex = 0, ?int $maxColOverride = null) use (&$sheetRowsXml, &$rowNum, $totalCols, $colLetter, $esc) {
            $colLimit = $maxColOverride ?? $totalCols;
            $sheetRowsXml .= "<row r=\"{$rowNum}\">";
            for ($i = 0; $i < $colLimit; $i++) {
                $val = isset($cells[$i]) ? (string) $cells[$i] : '';
                $colRef = $colLetter($i) . $rowNum;
                $sAttr = $styleIndex > 0 ? " s=\"{$styleIndex}\"" : '';
                if ($val !== '') {
                    $sheetRowsXml .= "<c r=\"{$colRef}\" t=\"inlineStr\"{$sAttr}><is><t>{$esc($val)}</t></is></c>";
                } elseif ($styleIndex > 0) {
                    $sheetRowsXml .= "<c r=\"{$colRef}\"{$sAttr}/>";
                }
            }
            $sheetRowsXml .= '</row>';
            $rowNum++;
        };

        // Baris 1 s.d. 5: Kosong
        for ($emptyIdx = 0; $emptyIdx < 5; $emptyIdx++) {
            $addRow([], 0);
        }

        // Baris 6: ,,Bulan <Bulan Tahun>
        $row6 = array_fill(0, $totalCols, '');
        $row6[2] = "Bulan {$monthLabel}";
        $addRow($row6, 2);

        // Baris 7: Header Minggu 1..N
        $row7 = array_fill(0, $totalCols, '');
        for ($w = 0; $w < $numWeeks; $w++) {
            $row7[2 + ($w * 5)] = $weekHeaders[$w] ?? ('Minggu ' . ($w + 1));
        }
        $addRow($row7, 2);

        // Baris 8: Header Kolom
        $row8 = ['Daftar NIS Siswa', 'Daftar Nama Siswa'];
        $daysOfWeek = ['senin', 'selasa', 'rabu', 'kamis', 'jumat'];
        for ($w = 0; $w < $numWeeks; $w++) {
            foreach ($daysOfWeek as $dayName) {
                $row8[] = $dayName;
            }
        }
        $addRow($row8, 1);

        // Baris 9+: Data Siswa
        foreach ($studentRows as $stRow) {
            $addRow($stRow, 3);
        }

        // Baris spasi sebelum tabel Summary
        $addRow([], 0);

        // Tabel Summary Kehadiran Bulanan (Kolom B ditulis sebagai NUMERIC <v> agar dibaca grafik Excel)
        $summaryHeaderRow = $rowNum;
        $addRow(['Summary Kehadiran Bulanan', 'Total'], 1, 2);

        $summaryItems = [
            ['label' => 'Hadir', 'value' => (int) ($summaryTotals['hadir'] ?? 0), 'color' => '16A34A'],
            ['label' => 'Terlambat', 'value' => (int) ($summaryTotals['terlambat'] ?? 0), 'color' => 'D97706'],
            ['label' => 'Sakit', 'value' => (int) ($summaryTotals['sakit'] ?? 0), 'color' => '7C3AED'],
            ['label' => 'Izin', 'value' => (int) ($summaryTotals['izin'] ?? 0), 'color' => '0284C7'],
            ['label' => 'Alpa', 'value' => (int) ($summaryTotals['alpa'] ?? 0), 'color' => 'DC2626'],
        ];

        $summaryStartRow = $rowNum;
        foreach ($summaryItems as $item) {
            $r = $rowNum;
            $sheetRowsXml .= "<row r=\"{$r}\">"
                . "<c r=\"A{$r}\" t=\"inlineStr\" s=\"3\"><is><t>{$esc($item['label'])}</t></is></c>"
                . "<c r=\"B{$r}\" s=\"3\"><v>{$item['value']}</v></c>"
                . '</row>';
            $rowNum++;
        }
        $summaryEndRow = $rowNum - 1;

        $lastColLetter = $colLetter($totalCols - 1);
        $mergeCount = 1 + $numWeeks;
        $mergeCellsXml = "<mergeCells count=\"{$mergeCount}\">"
            . "<mergeCell ref=\"C6:{$lastColLetter}6\"/>";
        for ($w = 0; $w < $numWeeks; $w++) {
            $startCol = $colLetter(2 + ($w * 5));
            $endCol = $colLetter(2 + ($w * 5) + 4);
            $mergeCellsXml .= "<mergeCell ref=\"{$startCol}7:{$endCol}7\"/>";
        }
        $mergeCellsXml .= '</mergeCells>';

        // Shared XML cache & point colors untuk grafik batang & grafik pie
        $catFormula = "{$formulaSheetRef}!\$A\${$summaryStartRow}:\$A\${$summaryEndRow}";
        $valFormula = "{$formulaSheetRef}!\$B\${$summaryStartRow}:\$B\${$summaryEndRow}";
        $ptCount = count($summaryItems);

        $dPtsXml = '';
        $strPtsXml = '';
        $numPtsXml = '';
        foreach ($summaryItems as $idx => $item) {
            $dPtsXml .= "<c:dPt><c:idx val=\"{$idx}\"/><c:spPr><a:solidFill><a:srgbClr val=\"{$item['color']}\"/></a:solidFill></c:spPr></c:dPt>";
            $strPtsXml .= "<c:pt idx=\"{$idx}\"><c:v>{$esc($item['label'])}</c:v></c:pt>";
            $numPtsXml .= "<c:pt idx=\"{$idx}\"><c:v>{$item['value']}</c:v></c:pt>";
        }

        $barTitle = $esc("Grafik Batang Kehadiran — Kelas {$className} ({$monthLabel})");
        $pieTitle = $esc("Proporsi Kehadiran — Kelas {$className} ({$monthLabel})");

        $chart1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:lang val="id-ID"/>'
            . '<c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr b="1" sz="1200"/></a:pPr><a:r><a:rPr lang="id-ID" b="1" sz="1200"><a:solidFill><a:srgbClr val="092540"/></a:solidFill></a:rPr><a:t>' . $barTitle . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:plotArea><c:layout/>'
            . '<c:barChart>'
            . '<c:barDir val="col"/>'
            . '<c:grouping val="clustered"/>'
            . '<c:varyColors val="1"/>'
            . '<c:ser>'
            . '<c:idx val="0"/><c:order val="0"/>'
            . '<c:tx><c:v>Jumlah Kehadiran</c:v></c:tx>'
            . $dPtsXml
            . '<c:dLbls><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/></c:dLbls>'
            . '<c:cat><c:strRef><c:f>' . $esc($catFormula) . '</c:f><c:strCache><c:ptCount val="' . $ptCount . '"/>' . $strPtsXml . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>' . $esc($valFormula) . '</c:f><c:numCache><c:formatCode>0</c:formatCode><c:ptCount val="' . $ptCount . '"/>' . $numPtsXml . '</c:numCache></c:numRef></c:val>'
            . '</c:ser>'
            . '<c:gapWidth val="80"/>'
            . '<c:axId val="111111"/><c:axId val="222222"/>'
            . '</c:barChart>'
            . '<c:catAx><c:axId val="111111"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="b"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="222222"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/></c:catAx>'
            . '<c:valAx><c:axId val="222222"/><c:scaling><c:orientation val="minMax"/><c:min val="0"/></c:scaling><c:delete val="0"/><c:axPos val="l"/><c:majorGridlines/><c:numFmt formatCode="0" sourceLinked="0"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="111111"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>'
            . '</c:plotArea>'
            . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend>'
            . '<c:plotVisOnly val="1"/>'
            . '</c:chart>'
            . '</c:chartSpace>';

        $chart2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:lang val="id-ID"/>'
            . '<c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr b="1" sz="1200"/></a:pPr><a:r><a:rPr lang="id-ID" b="1" sz="1200"><a:solidFill><a:srgbClr val="092540"/></a:solidFill></a:rPr><a:t>' . $pieTitle . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:plotArea><c:layout/>'
            . '<c:pieChart>'
            . '<c:varyColors val="1"/>'
            . '<c:ser>'
            . '<c:idx val="0"/><c:order val="0"/>'
            . '<c:tx><c:v>Proporsi Kehadiran</c:v></c:tx>'
            . $dPtsXml
            . '<c:dLbls><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="1"/><c:showSerName val="0"/><c:showPercent val="1"/><c:separator> - </c:separator></c:dLbls>'
            . '<c:cat><c:strRef><c:f>' . $esc($catFormula) . '</c:f><c:strCache><c:ptCount val="' . $ptCount . '"/>' . $strPtsXml . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>' . $esc($valFormula) . '</c:f><c:numCache><c:formatCode>0</c:formatCode><c:ptCount val="' . $ptCount . '"/>' . $numPtsXml . '</c:numCache></c:numRef></c:val>'
            . '</c:ser>'
            . '</c:pieChart>'
            . '</c:plotArea>'
            . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend>'
            . '<c:plotVisOnly val="1"/>'
            . '</c:chart>'
            . '</c:chartSpace>';

        $anchorRowStart = max(0, $summaryHeaderRow - 1);
        $anchorRowEnd = $summaryHeaderRow + 15;

        $drawing1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart">'
            . '<xdr:twoCellAnchor>'
            . '<xdr:from><xdr:col>3</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $anchorRowStart . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:to><xdr:col>10</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $anchorRowEnd . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="2" name="Grafik Batang Kehadiran"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
            . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart r:id="rId1"/></a:graphicData></a:graphic>'
            . '</xdr:graphicFrame><xdr:clientData/>'
            . '</xdr:twoCellAnchor>'
            . '<xdr:twoCellAnchor>'
            . '<xdr:from><xdr:col>11</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $anchorRowStart . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:to><xdr:col>17</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $anchorRowEnd . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="3" name="Grafik Pie Kehadiran"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
            . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart r:id="rId2"/></a:graphicData></a:graphic>'
            . '</xdr:graphicFrame><xdr:clientData/>'
            . '</xdr:twoCellAnchor>'
            . '</xdr:wsDr>';

        $drawingRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart2.xml"/>'
            . '</Relationships>';

        $sheet1RelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
            . '<Override PartName="/xl/charts/chart1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>'
            . '<Override PartName="/xl/charts/chart2.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>'
            . '</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $esc($sheetTitle) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF092540"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF092540"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE0F2FE"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        // ECMA-376 strict element sequence: cols -> sheetData -> mergeCells -> drawing
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<cols>'
            . '<col min="1" max="1" width="24" customWidth="1"/>'
            . '<col min="2" max="2" width="28" customWidth="1"/>'
            . '<col min="3" max="' . $totalCols . '" width="11" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . $mergeCellsXml
            . '<drawing r:id="rId1"/>'
            . '</worksheet>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'edukara_xlsx_');
        $zip = new \ZipArchive();
        $zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheet1RelsXml);
        $zip->addFromString('xl/drawings/drawing1.xml', $drawing1Xml);
        $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drawingRelsXml);
        $zip->addFromString('xl/charts/chart1.xml', $chart1Xml);
        $zip->addFromString('xl/charts/chart2.xml', $chart2Xml);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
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
            $valAction = ($fromStatus === 'pending')
                ? ($dbStatus === 'rejected' ? 'reject' : 'accept')
                : 'revise';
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
     * Menentukan apakah tampilan & ekspor Monitoring Absensi dibatasi khusus kelas perwalian guru.
     *
     * @return array{restrict: bool, homeroom_class_ids: array<int, int>}
     */
    private function resolveHomeroomScope(User $user): array
    {
        $isSchoolLeader = $user->hasRole(['wakasek_kesiswaan', 'wakasek_kurikulum', 'kepala_sekolah', 'admin_sistem']);
        $homeroomClassIds = $user->teacher
            ? $user->teacher->homeroomClasses()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        return [
            'restrict' => !$isSchoolLeader && !empty($homeroomClassIds),
            'homeroom_class_ids' => $homeroomClassIds,
        ];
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
