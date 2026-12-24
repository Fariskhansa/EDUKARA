<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSubmission;
use App\Models\SchoolClass;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TeacherClassRankingController extends Controller
{
    /**
     * Menampilkan halaman Peringkat & Grafik Akumulasi Semua Kelas di Portal Guru.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        $now = Carbon::now('Asia/Jakarta');
        $currentMonth = $now->format('Y-m');

        $rawMonth = trim((string) $request->input('month', $currentMonth));
        $isAllPeriods = ($rawMonth === 'all');

        $monthStart = null;
        $monthEnd = null;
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
        }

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

        // Ambil seluruh kelas aktif beserta wali kelas dan siswa aktif
        $classes = SchoolClass::with([
            'homeroomTeacher',
            'academicYear',
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        // Petakan siswa aktif per kelas
        $classDataMap = [];
        $studentToClassMap = [];
        $allStudentIds = [];

        foreach ($classes as $schoolClass) {
            $activeStudents = $schoolClass->enrollments
                ->map(fn ($enrollment) => $enrollment->student)
                ->filter(fn ($st) => $st && $st->status === 'aktif')
                ->unique('id')
                ->values();

            $sIds = $activeStudents->pluck('id')->all();
            foreach ($sIds as $sid) {
                $studentToClassMap[$sid] = $schoolClass->id;
                $allStudentIds[$sid] = true;
            }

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

        $allStudentIdList = array_keys($allStudentIds);

        // Hitung akumulasi kehadiran (deduplikasi per siswa per tanggal, ambil terbaru)
        if (!empty($allStudentIdList)) {
            $subQuery = AttendanceSubmission::whereIn('student_id', $allStudentIdList)
                ->orderBy('submitted_at', 'desc');

            if (!$isAllPeriods && $monthStart && $monthEnd) {
                $subQuery
                    ->whereDate('submitted_at', '>=', $monthStart->toDateString())
                    ->whereDate('submitted_at', '<=', $monthEnd->toDateString());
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
            }
        }

        // Hitung akumulasi pelanggaran (hanya status = recorded)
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

            if (!$isAllPeriods && $monthStart && $monthEnd) {
                $violQuery
                    ->whereDate('occurred_at', '>=', $monthStart->toDateString())
                    ->whereDate('occurred_at', '<=', $monthEnd->toDateString());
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
            }
        }

        // Kalkulasi metrik & skor kedisiplinan per kelas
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

        // Urutkan peringkat: punya data dulu, skor tertinggi, % hadir tertinggi, poin terendah, nama kelas A-Z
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

        // Payload grafik Chart.js
        $chartPayload = [
            'period' => $selectedMonth,
            'period_label' => $periodLabel,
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
            'periodLabel' => $periodLabel,
            'availableMonths' => $availableMonths,
            'rankedClasses' => $rankedClasses,
            'bestOverallClass' => $bestOverallClass,
            'bestAttendanceClass' => $bestAttendanceClass,
            'mostDisciplinedClass' => $mostDisciplinedClass,
            'schoolTotals' => $schoolTotals,
            'chartPayload' => $chartPayload,
            'canViewViolation' => $canViewViolation,
            'totalViolationsBadge' => $totalViolationsBadge,
            'activeWarningsBadge' => $activeWarningsBadge,
        ]);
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
