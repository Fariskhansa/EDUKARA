<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSubmission;
use App\Models\SchoolClass;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TeacherClassRankingController extends Controller
{
    /**
     * Menampilkan halaman Peringkat & Grafik Akumulasi Semua Kelas di Portal Guru.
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
        $currentMonth = $now->format('Y-m');

        $rawMonth = trim((string) $request->input('month', $currentMonth));
        $isAllPeriods = ($rawMonth === 'all');

        $monthStart = null;
        $monthEnd = null;
        $prevMonthStart = null;
        $prevMonthEnd = null;
        $prevMonthLabel = null;

        if ($isAllPeriods) {
            $selectedMonth = 'all';
            $periodLabel = 'Semua Periode';
        } else {
            if (!preg_match('/^\d{4}-\d{2}$/', $rawMonth)) {
                $rawMonth = $currentMonth;
            }
            try {
                $monthStart = Carbon::createFromFormat('Y-m-d', $rawMonth . '-01', 'Asia/Jakarta')->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $selectedMonth = $rawMonth;
                $periodLabel = $monthStart->copy()->locale('id')->translatedFormat('F Y');
            } catch (\Throwable $e) {
                $monthStart = Carbon::createFromFormat('Y-m-d', $currentMonth . '-01', 'Asia/Jakarta')->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $selectedMonth = $currentMonth;
                $periodLabel = $monthStart->copy()->locale('id')->translatedFormat('F Y');
            }

            $prevMonthStart = $monthStart->copy()->subMonthNoOverflow()->startOfMonth();
            $prevMonthEnd = $prevMonthStart->copy()->endOfMonth();
            $prevMonthLabel = $prevMonthStart->copy()->locale('id')->translatedFormat('F Y');
        }

        // Filter tingkat kelas (all / 10 / 11 / 12)
        $availableGrades = [
            '10' => 'Kelas X',
            '11' => 'Kelas XI',
            '12' => 'Kelas XII',
        ];
        $rawGrade = trim((string) $request->input('grade', 'all'));
        $selectedGrade = array_key_exists($rawGrade, $availableGrades) ? $rawGrade : 'all';
        $gradeLabel = $selectedGrade === 'all' ? 'Semua Tingkat' : $availableGrades[$selectedGrade];

        // Daftar pilihan bulan (mulai Juli 2026 — 12 bulan ke depan + bulan aktif & terpilih)
        $availableMonths = [];
        $startMonthCursor = Carbon::create(2026, 7, 1, 0, 0, 0, 'Asia/Jakarta');
        for ($m = 0; $m < 12; $m++) {
            $cursor = $startMonthCursor->copy()->addMonths($m);
            $availableMonths[$cursor->format('Y-m')] = $cursor->locale('id')->translatedFormat('F Y');
        }
        if (!isset($availableMonths[$currentMonth])) {
            $availableMonths[$currentMonth] = $now->copy()->locale('id')->translatedFormat('F Y');
        }
        if (!$isAllPeriods && !isset($availableMonths[$selectedMonth])) {
            $availableMonths[$selectedMonth] = $periodLabel;
        }
        ksort($availableMonths);

        // Ambil kelas aktif sesuai filter tingkat beserta wali kelas dan siswa aktif
        $classes = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->when($selectedGrade !== 'all', fn ($q) => $q->where('grade_level', (int) $selectedGrade))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        // Petakan siswa aktif per kelas
        $studentToClassMap = [];
        $allStudentObjects = [];
        $allStudentIds = [];

        foreach ($classes as $schoolClass) {
            $activeStudents = $schoolClass->enrollments
                ->map(fn ($enrollment) => $enrollment->student)
                ->filter(fn ($st) => $st && $st->status === 'aktif')
                ->unique('id')
                ->values();

            foreach ($activeStudents as $st) {
                $studentToClassMap[$st->id] = $schoolClass->id;
                $allStudentIds[$st->id] = true;
                $allStudentObjects[$st->id] = [
                    'student' => $st,
                    'class' => $schoolClass,
                ];
            }
        }

        $allStudentIdList = array_keys($allStudentIds);

        // Hitung metrik & peringkat periode terpilih
        $currentResult = $this->calculateClassRankings(
            $classes,
            $studentToClassMap,
            $allStudentIdList,
            $isAllPeriods ? null : $monthStart,
            $isAllPeriods ? null : $monthEnd
        );

        $rankedList = $currentResult['ranked'];
        $schoolTotals = $currentResult['totals'];
        $perStudentAttCounts = $currentResult['student_attendance'];
        $perStudentViolStats = $currentResult['student_violations'];

        // Bandingkan peringkat dengan bulan sebelumnya jika periode berupa bulan tertentu
        $prevByClassId = [];
        if (!$isAllPeriods && $prevMonthStart && $prevMonthEnd && $classes->isNotEmpty()) {
            $prevResult = $this->calculateClassRankings(
                $classes,
                $studentToClassMap,
                $allStudentIdList,
                $prevMonthStart,
                $prevMonthEnd
            );
            foreach ($prevResult['ranked'] as $pRow) {
                $prevByClassId[$pRow['class']->id] = [
                    'rank' => $pRow['rank'],
                    'discipline_score' => $pRow['discipline_score'],
                    'has_data' => $pRow['has_data'],
                ];
            }
        }

        foreach ($rankedList as &$item) {
            $cid = $item['class']->id;
            $prev = $prevByClassId[$cid] ?? null;

            if ($isAllPeriods || !$item['has_data']) {
                $item['prev_rank'] = null;
                $item['rank_delta'] = null;
                $item['rank_trend'] = 'none';
                $item['score_delta'] = null;
            } elseif (!$prev || !$prev['has_data'] || $prev['rank'] === null) {
                $item['prev_rank'] = null;
                $item['rank_delta'] = null;
                $item['rank_trend'] = 'new';
                $item['score_delta'] = null;
            } else {
                $delta = $prev['rank'] - $item['rank'];
                $item['prev_rank'] = $prev['rank'];
                $item['rank_delta'] = $delta;
                $item['rank_trend'] = $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'same');
                $item['score_delta'] = round($item['discipline_score'] - $prev['discipline_score'], 1);
            }
        }
        unset($item);

        $rankedClasses = collect($rankedList);
        $classesWithData = $rankedClasses->where('has_data', true);

        $bestOverallClass = $classesWithData->first();

        $bestAttendanceClass = $classesWithData
            ->sort(function (array $a, array $b): int {
                if ($a['attendance_rate'] !== $b['attendance_rate']) {
                    return $b['attendance_rate'] <=> $a['attendance_rate'];
                }
                if ($a['on_time_rate'] !== $b['on_time_rate']) {
                    return $b['on_time_rate'] <=> $a['on_time_rate'];
                }
                if ($a['violation_points'] !== $b['violation_points']) {
                    return $a['violation_points'] <=> $b['violation_points'];
                }
                return strcmp($a['class']->name, $b['class']->name);
            })
            ->first();

        $mostDisciplinedClass = $classesWithData
            ->sort(function (array $a, array $b): int {
                if ($a['violation_points'] !== $b['violation_points']) {
                    return $a['violation_points'] <=> $b['violation_points'];
                }
                if ($a['violation_count'] !== $b['violation_count']) {
                    return $a['violation_count'] <=> $b['violation_count'];
                }
                if ($a['attendance_rate'] !== $b['attendance_rate']) {
                    return $b['attendance_rate'] <=> $a['attendance_rate'];
                }
                return strcmp($a['class']->name, $b['class']->name);
            })
            ->first();

        // Daftar Pantauan Siswa Prioritas (Watchlist Pembinaan)
        $activeSpCounts = [];
        if (!empty($allStudentIdList)) {
            $activeSpCounts = StudentWarningLetter::where('status', 'active')
                ->whereIn('student_id', $allStudentIdList)
                ->selectRaw('student_id, COUNT(*) as cnt')
                ->groupBy('student_id')
                ->pluck('cnt', 'student_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $flaggedStudents = [];
        foreach ($allStudentObjects as $sid => $meta) {
            $att = $perStudentAttCounts[$sid] ?? ['hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
            $viol = $perStudentViolStats[$sid] ?? ['count' => 0, 'points' => 0];

            $violPts = (int) $viol['points'];
            $violCnt = (int) $viol['count'];
            $alpaCnt = (int) $att['alpa'];
            $lateCnt = (int) $att['terlambat'];
            $activeSpCnt = (int) ($activeSpCounts[$sid] ?? 0);

            if (!($violPts > 0 || $alpaCnt > 0 || $lateCnt >= 2 || $activeSpCnt > 0)) {
                continue;
            }

            $priorityScore = $violPts + ($alpaCnt * 15) + ($lateCnt * 5) + ($activeSpCnt * 20);
            if ($violPts >= 30 || $alpaCnt >= 3 || $lateCnt >= 4 || $activeSpCnt > 0) {
                $urgencyKey = 'tinggi';
                $urgencyLabel = 'Prioritas Tinggi';
            } elseif ($violPts >= 15 || $alpaCnt >= 2 || $lateCnt >= 3) {
                $urgencyKey = 'sedang';
                $urgencyLabel = 'Perlu Perhatian';
            } else {
                $urgencyKey = 'awal';
                $urgencyLabel = 'Pantauan Awal';
            }

            $flaggedStudents[] = [
                'student' => $meta['student'],
                'class' => $meta['class'],
                'violation_points' => $violPts,
                'violation_count' => $violCnt,
                'alpa_count' => $alpaCnt,
                'terlambat_count' => $lateCnt,
                'active_sp_count' => $activeSpCnt,
                'priority_score' => $priorityScore,
                'urgency_key' => $urgencyKey,
                'urgency_label' => $urgencyLabel,
            ];
        }

        usort($flaggedStudents, function (array $a, array $b): int {
            if ($a['priority_score'] !== $b['priority_score']) {
                return $b['priority_score'] <=> $a['priority_score'];
            }
            if ($a['violation_points'] !== $b['violation_points']) {
                return $b['violation_points'] <=> $a['violation_points'];
            }
            if ($a['alpa_count'] !== $b['alpa_count']) {
                return $b['alpa_count'] <=> $a['alpa_count'];
            }
            if ($a['terlambat_count'] !== $b['terlambat_count']) {
                return $b['terlambat_count'] <=> $a['terlambat_count'];
            }
            return strcmp($a['student']->full_name, $b['student']->full_name);
        });

        $totalFlaggedStudents = count($flaggedStudents);
        $priorityStudents = collect(array_slice($flaggedStudents, 0, 10));

        // Payload grafik Chart.js
        $chartPayload = [
            'period' => $selectedMonth,
            'period_label' => $periodLabel,
            'grade' => $selectedGrade,
            'grade_label' => $gradeLabel,
            'grade_slug' => $selectedGrade === 'all' ? 'Semua_Tingkat' : ('Kelas_' . $selectedGrade),
            'labels' => $rankedClasses->map(fn ($r) => $r['class']->name)->values()->all(),
            'scores' => $rankedClasses->map(fn ($r) => $r['has_data'] ? $r['discipline_score'] : 0)->values()->all(),
            'score_colors' => $rankedClasses->map(function ($r) {
                if (!$r['has_data']) {
                    return '#cbd5e1';
                }
                return $r['rank'] === 1 ? '#16a34a' : '#1e73be';
            })->values()->all(),
            'has_data' => $rankedClasses->map(fn ($r) => $r['has_data'])->values()->all(),
            'attendance_rates' => $rankedClasses->map(fn ($r) => $r['attendance_rate'])->values()->all(),
            'hadir' => $rankedClasses->pluck('hadir')->values()->all(),
            'terlambat' => $rankedClasses->pluck('terlambat')->values()->all(),
            'sakit' => $rankedClasses->pluck('sakit')->values()->all(),
            'izin' => $rankedClasses->pluck('izin')->values()->all(),
            'alpa' => $rankedClasses->pluck('alpa')->values()->all(),
            'violation_points' => $rankedClasses->pluck('violation_points')->values()->all(),
            'violation_counts' => $rankedClasses->pluck('violation_count')->values()->all(),
            'pie_labels' => ['Hadir', 'Terlambat', 'Sakit', 'Izin', 'Alpa'],
            'pie_values' => [
                $schoolTotals['hadir'],
                $schoolTotals['terlambat'],
                $schoolTotals['sakit'],
                $schoolTotals['izin'],
                $schoolTotals['alpa'],
            ],
            'pie_colors' => ['#16a34a', '#d97706', '#7c3aed', '#0284c7', '#dc2626'],
            'total_records' => $schoolTotals['total_records'],
            'total_violation_points' => $schoolTotals['violation_points'],
            'class_count' => $rankedClasses->count(),
        ];

        $canViewViolation = $user->hasPermission('violation.view');
        $totalViolationsBadge = $canViewViolation
            ? StudentViolation::where('status', 'recorded')->count()
            : 0;
        $activeWarningsBadge = StudentWarningLetter::where('status', 'active')->count();

        return view('teacher.class-ranking', [
            'teacher' => $teacher,
            'user' => $user,
            'selectedMonth' => $selectedMonth,
            'isAllPeriods' => $isAllPeriods,
            'periodLabel' => $periodLabel,
            'prevMonthLabel' => $prevMonthLabel,
            'availableMonths' => $availableMonths,
            'selectedGrade' => $selectedGrade,
            'gradeLabel' => $gradeLabel,
            'availableGrades' => $availableGrades,
            'rankedClasses' => $rankedClasses,
            'bestOverallClass' => $bestOverallClass,
            'bestAttendanceClass' => $bestAttendanceClass,
            'mostDisciplinedClass' => $mostDisciplinedClass,
            'schoolTotals' => $schoolTotals,
            'priorityStudents' => $priorityStudents,
            'totalFlaggedStudents' => $totalFlaggedStudents,
            'chartPayload' => $chartPayload,
            'canViewViolation' => $canViewViolation,
            'totalViolationsBadge' => $totalViolationsBadge,
            'activeWarningsBadge' => $activeWarningsBadge,
        ]);
    }

    /**
     * Menghitung peringkat kelas, total sekolah, serta ringkasan per siswa pada rentang tanggal tertentu.
     *
     * @param  Collection<int, SchoolClass>  $classes
     * @param  array<int, int>  $studentToClassMap
     * @param  array<int, int>  $allStudentIdList
     * @return array{
     *   ranked: array<int, array<string, mixed>>,
     *   totals: array<string, int|float>,
     *   student_attendance: array<int, array<string, int>>,
     *   student_violations: array<int, array{count: int, points: int}>
     * }
     */
    private function calculateClassRankings(
        Collection $classes,
        array $studentToClassMap,
        array $allStudentIdList,
        ?Carbon $start,
        ?Carbon $end
    ): array {
        $classDataMap = [];
        foreach ($classes as $schoolClass) {
            $activeStudents = $schoolClass->enrollments
                ->map(fn ($enrollment) => $enrollment->student)
                ->filter(fn ($st) => $st && $st->status === 'aktif')
                ->unique('id')
                ->values();

            $classDataMap[$schoolClass->id] = [
                'class' => $schoolClass,
                'student_count' => $activeStudents->count(),
                'hadir' => 0,
                'terlambat' => 0,
                'sakit' => 0,
                'izin' => 0,
                'alpa' => 0,
                'violation_count' => 0,
                'violation_points' => 0,
            ];
        }

        $perStudentAttCounts = [];
        if (!empty($allStudentIdList)) {
            $subQuery = AttendanceSubmission::whereIn('student_id', $allStudentIdList)
                ->where('status', '!=', 'pending')
                ->orderBy('submitted_at', 'desc');

            if ($start && $end) {
                $subQuery
                    ->whereDate('submitted_at', '>=', $start->toDateString())
                    ->whereDate('submitted_at', '<=', $end->toDateString());
            }

            $submissions = $subQuery->get(['student_id', 'submitted_at', 'attendance_type', 'is_late', 'status']);
            $seenPairs = [];

            foreach ($submissions as $sub) {
                $dKey = Carbon::parse($sub->submitted_at)->timezone('Asia/Jakarta')->toDateString();
                $pairKey = $sub->student_id . '|' . $dKey;
                if (isset($seenPairs[$pairKey])) {
                    continue;
                }
                $seenPairs[$pairKey] = true;

                $classId = $studentToClassMap[$sub->student_id] ?? null;
                if ($classId === null || !isset($classDataMap[$classId])) {
                    continue;
                }

                $eff = $this->resolveEffectiveType($sub);
                if (isset($classDataMap[$classId][$eff])) {
                    $classDataMap[$classId][$eff]++;
                }
                if (!isset($perStudentAttCounts[$sub->student_id])) {
                    $perStudentAttCounts[$sub->student_id] = [
                        'hadir' => 0,
                        'terlambat' => 0,
                        'sakit' => 0,
                        'izin' => 0,
                        'alpa' => 0,
                    ];
                }
                if (isset($perStudentAttCounts[$sub->student_id][$eff])) {
                    $perStudentAttCounts[$sub->student_id][$eff]++;
                }
            }
        }

        $perStudentViolStats = [];
        if (!empty($classDataMap)) {
            $classIdList = array_keys($classDataMap);
            $violQuery = StudentViolation::recorded()
                ->where(function ($q) use ($classIdList, $allStudentIdList) {
                    $q->whereIn('class_id', $classIdList);
                    if (!empty($allStudentIdList)) {
                        $q->orWhere(function ($sq) use ($allStudentIdList) {
                            $sq->whereNull('class_id')->whereIn('student_id', $allStudentIdList);
                        });
                    }
                });

            if ($start && $end) {
                $violQuery
                    ->whereDate('occurred_at', '>=', $start->toDateString())
                    ->whereDate('occurred_at', '<=', $end->toDateString());
            }

            $violations = $violQuery->get(['class_id', 'student_id', 'points']);
            foreach ($violations as $viol) {
                $targetClassId = $viol->class_id;
                if (!$targetClassId || !isset($classDataMap[$targetClassId])) {
                    $targetClassId = $studentToClassMap[$viol->student_id] ?? null;
                }
                if ($targetClassId !== null && isset($classDataMap[$targetClassId])) {
                    $classDataMap[$targetClassId]['violation_count']++;
                    $classDataMap[$targetClassId]['violation_points'] += (int) $viol->points;
                }
                if (isset($studentToClassMap[$viol->student_id])) {
                    if (!isset($perStudentViolStats[$viol->student_id])) {
                        $perStudentViolStats[$viol->student_id] = ['count' => 0, 'points' => 0];
                    }
                    $perStudentViolStats[$viol->student_id]['count']++;
                    $perStudentViolStats[$viol->student_id]['points'] += (int) $viol->points;
                }
            }
        }

        $rankedList = [];
        $schoolTotals = [
            'classes' => count($classDataMap),
            'classes_with_data' => 0,
            'students' => 0,
            'total_records' => 0,
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
            'violation_count' => 0,
            'violation_points' => 0,
            'attendance_rate' => 0.0,
        ];

        foreach ($classDataMap as $row) {
            $hadir = (int) $row['hadir'];
            $terlambat = (int) $row['terlambat'];
            $sakit = (int) $row['sakit'];
            $izin = (int) $row['izin'];
            $alpa = (int) $row['alpa'];
            $totalRecords = $hadir + $terlambat + $sakit + $izin + $alpa;
            $studentCount = (int) $row['student_count'];
            $violationCount = (int) $row['violation_count'];
            $violationPoints = (int) $row['violation_points'];

            $attendanceRate = $totalRecords > 0 ? round((($hadir + $terlambat) / $totalRecords) * 100, 1) : 0.0;
            $onTimeRate = $totalRecords > 0 ? round(($hadir / $totalRecords) * 100, 1) : 0.0;
            $avgPointsPerStudent = $studentCount > 0 ? round($violationPoints / $studentCount, 2) : 0.0;
            $hasData = $totalRecords > 0;

            $disciplineScore = null;
            if ($hasData) {
                $latePenalty = ($terlambat / $totalRecords) * 10.0;
                $violationPenalty = min(40.0, $avgPointsPerStudent * 2.0);
                $disciplineScore = max(0.0, min(100.0, round($attendanceRate - $violationPenalty - $latePenalty, 1)));
                $schoolTotals['classes_with_data']++;
            }

            $schoolTotals['students'] += $studentCount;
            $schoolTotals['total_records'] += $totalRecords;
            $schoolTotals['hadir'] += $hadir;
            $schoolTotals['terlambat'] += $terlambat;
            $schoolTotals['sakit'] += $sakit;
            $schoolTotals['izin'] += $izin;
            $schoolTotals['alpa'] += $alpa;
            $schoolTotals['violation_count'] += $violationCount;
            $schoolTotals['violation_points'] += $violationPoints;

            $rankedList[] = [
                'class' => $row['class'],
                'student_count' => $studentCount,
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'sakit' => $sakit,
                'izin' => $izin,
                'alpa' => $alpa,
                'total_records' => $totalRecords,
                'attendance_rate' => $attendanceRate,
                'on_time_rate' => $onTimeRate,
                'violation_count' => $violationCount,
                'violation_points' => $violationPoints,
                'avg_points_per_student' => $avgPointsPerStudent,
                'discipline_score' => $disciplineScore,
                'has_data' => $hasData,
                'rank' => null,
            ];
        }

        if ($schoolTotals['total_records'] > 0) {
            $schoolTotals['attendance_rate'] = round(
                (($schoolTotals['hadir'] + $schoolTotals['terlambat']) / $schoolTotals['total_records']) * 100,
                1
            );
        }

        usort($rankedList, function (array $a, array $b): int {
            if ($a['has_data'] !== $b['has_data']) {
                return $b['has_data'] <=> $a['has_data'];
            }
            if ($a['discipline_score'] !== $b['discipline_score']) {
                return ($b['discipline_score'] ?? -1) <=> ($a['discipline_score'] ?? -1);
            }
            if ($a['attendance_rate'] !== $b['attendance_rate']) {
                return $b['attendance_rate'] <=> $a['attendance_rate'];
            }
            if ($a['violation_points'] !== $b['violation_points']) {
                return $a['violation_points'] <=> $b['violation_points'];
            }
            return strcmp($a['class']->name, $b['class']->name);
        });

        $rankCounter = 1;
        foreach ($rankedList as &$item) {
            if ($item['has_data']) {
                $item['rank'] = $rankCounter++;
            }
        }
        unset($item);

        return [
            'ranked' => $rankedList,
            'totals' => $schoolTotals,
            'student_attendance' => $perStudentAttCounts,
            'student_violations' => $perStudentViolStats,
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
