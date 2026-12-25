<?php

namespace App\Services;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ViolationPointService
{
    /**
     * Memetakan kelas aktif siswa berdasarkan pendaftaran aktif terbaru.
     */
    public function resolveStudentClassId(Student $student): ?int
    {
        $activeEnrollment = $student->currentEnrollment();
        if ($activeEnrollment) {
            return (int) $activeEnrollment->class_id;
        }

        $fallbackId = $student->enrollments()
            ->whereNull('left_at')
            ->latest('enrolled_at')
            ->value('class_id');

        if ($fallbackId) {
            return (int) $fallbackId;
        }

        $anyClassId = $student->enrollments()
            ->latest('enrolled_at')
            ->value('class_id');

        return $anyClassId ? (int) $anyClassId : null;
    }

    /**
     * Menerapkan filter standar (status recorded, periode tanggal, kelas, pencarian) pada query Eloquent.
     */
    public function applyFilters(Builder $query, array $filters = []): Builder
    {
        $query->where('student_violations.status', 'recorded');

        if (!empty($filters['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $filters['month'])) {
            try {
                $mStart = Carbon::createFromFormat('Y-m-d', $filters['month'] . '-01', 'Asia/Jakarta')->startOfMonth();
                $mEnd = $mStart->copy()->endOfMonth();
                $query->where('student_violations.occurred_at', '>=', $mStart)
                    ->where('student_violations.occurred_at', '<=', $mEnd);
            } catch (\Throwable $e) {
                // Abaikan format bulan yang tidak valid
            }
        }

        if (!empty($filters['start_date'])) {
            $start = Carbon::parse($filters['start_date'], 'Asia/Jakarta')->startOfDay();
            $query->where('student_violations.occurred_at', '>=', $start);
        }

        if (!empty($filters['end_date'])) {
            $end = Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay();
            $query->where('student_violations.occurred_at', '<=', $end);
        }

        if (!empty($filters['grade_level']) && in_array((int) $filters['grade_level'], [10, 11, 12], true)) {
            $gradeLevel = (int) $filters['grade_level'];
            $query->whereHas('schoolClass', function (Builder $cq) use ($gradeLevel) {
                $cq->where('grade_level', $gradeLevel);
            });
        }

        if (!empty($filters['class_id'])) {
            $query->where('student_violations.class_id', (int) $filters['class_id']);
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim((string) $filters['search']) . '%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('student_violations.description', 'like', $term)
                    ->orWhereHas('student', function (Builder $sq) use ($term) {
                        $sq->where('full_name', 'like', $term)
                            ->orWhere('nis', 'like', $term);
                    })
                    ->orWhereHas('category', function (Builder $cq) use ($term) {
                        $cq->where('name', 'like', $term)
                            ->orWhere('code', 'like', $term);
                    });
            });
        }

        return $query;
    }

    /**
     * Menerapkan filter periode & kelas pada query builder tabel student_violations (alias sv).
     */
    private function baseDbQuery(array $filters = []): QueryBuilder
    {
        $query = DB::table('student_violations as sv')
            ->where('sv.status', 'recorded');

        if (!empty($filters['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $filters['month'])) {
            try {
                $mStart = Carbon::createFromFormat('Y-m-d', $filters['month'] . '-01', 'Asia/Jakarta')->startOfMonth()->format('Y-m-d H:i:s');
                $mEnd = Carbon::createFromFormat('Y-m-d', $filters['month'] . '-01', 'Asia/Jakarta')->endOfMonth()->format('Y-m-d H:i:s');
                $query->where('sv.occurred_at', '>=', $mStart)
                    ->where('sv.occurred_at', '<=', $mEnd);
            } catch (\Throwable $e) {
                // Abaikan format bulan yang tidak valid
            }
        }

        if (!empty($filters['start_date'])) {
            $start = Carbon::parse($filters['start_date'], 'Asia/Jakarta')->startOfDay()->format('Y-m-d H:i:s');
            $query->where('sv.occurred_at', '>=', $start);
        }

        if (!empty($filters['end_date'])) {
            $end = Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay()->format('Y-m-d H:i:s');
            $query->where('sv.occurred_at', '<=', $end);
        }

        if (!empty($filters['grade_level']) && in_array((int) $filters['grade_level'], [10, 11, 12], true)) {
            $query->join('classes as cls_grade_filter', 'cls_grade_filter.id', '=', 'sv.class_id')
                ->where('cls_grade_filter.grade_level', (int) $filters['grade_level']);
        }

        if (!empty($filters['class_id'])) {
            $query->where('sv.class_id', (int) $filters['class_id']);
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim((string) $filters['search']) . '%';
            $query->join('students as st_search', 'st_search.id', '=', 'sv.student_id')
                ->join('violation_categories as vc_search', 'vc_search.id', '=', 'sv.violation_category_id')
                ->where(function (QueryBuilder $q) use ($term) {
                    $q->where('sv.description', 'like', $term)
                        ->orWhere('st_search.full_name', 'like', $term)
                        ->orWhere('st_search.nis', 'like', $term)
                        ->orWhere('vc_search.name', 'like', $term)
                        ->orWhere('vc_search.code', 'like', $term);
                });
        }

        return $query;
    }

    /**
     * Menghitung total akumulasi poin seorang siswa berdasarkan snapshot poin catatan tercatat.
     */
    public function getStudentTotalPoints(int $studentId, array $filters = []): int
    {
        return (int) $this->baseDbQuery($filters)
            ->where('sv.student_id', $studentId)
            ->sum('sv.points');
    }

    /**
     * Peta akumulasi poin seluruh siswa dalam satu query agregasi (menghindari N+1).
     *
     * @return array<int, array{total_points: int, violations_count: int}>
     */
    public function getAllStudentPointsMap(array $filters = []): array
    {
        $rows = $this->baseDbQuery($filters)
            ->selectRaw('sv.student_id, COUNT(sv.id) as violations_count, COALESCE(SUM(sv.points), 0) as total_points')
            ->groupBy('sv.student_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->student_id] = [
                'total_points' => (int) $row->total_points,
                'violations_count' => (int) $row->violations_count,
            ];
        }

        return $map;
    }

    /**
     * Ringkasan 4 metrik utama untuk Laporan & Dashboard Pelanggaran.
     *
     * @return array{total_violations: int, total_points: int, students_with_violations: int, distinct_categories_recorded: int}
     */
    public function getSummaryMetrics(array $filters = []): array
    {
        $row = $this->baseDbQuery($filters)
            ->selectRaw('
                COUNT(sv.id) as total_violations,
                COALESCE(SUM(sv.points), 0) as total_points,
                COUNT(DISTINCT sv.student_id) as students_with_violations,
                COUNT(DISTINCT sv.violation_category_id) as distinct_categories_recorded
            ')
            ->first();

        return [
            'total_violations' => (int) ($row->total_violations ?? 0),
            'total_points' => (int) ($row->total_points ?? 0),
            'students_with_violations' => (int) ($row->students_with_violations ?? 0),
            'distinct_categories_recorded' => (int) ($row->distinct_categories_recorded ?? 0),
        ];
    }

    /**
     * Rekap akumulasi poin per siswa sesuai filter aktif.
     */
    public function getStudentAccumulationRecap(array $filters = []): Collection
    {
        return $this->baseDbQuery($filters)
            ->join('students as s', 's.id', '=', 'sv.student_id')
            ->leftJoin('classes as c', 'c.id', '=', 'sv.class_id')
            ->selectRaw('
                s.id as student_id,
                s.nis,
                s.full_name,
                COALESCE(MAX(c.name), "-") as class_name,
                COUNT(sv.id) as violations_count,
                COALESCE(SUM(sv.points), 0) as total_points
            ')
            ->groupBy('s.id', 's.nis', 's.full_name')
            ->orderByDesc('total_points')
            ->orderByDesc('violations_count')
            ->orderBy('s.full_name')
            ->get()
            ->map(function ($row) {
                $row->student_id = (int) $row->student_id;
                $row->violations_count = (int) $row->violations_count;
                $row->total_points = (int) $row->total_points;
                return $row;
            });
    }

    /**
     * Data 4 grafik aktual dari database MySQL untuk Dashboard Pelanggaran (FR-18).
     */
    public function getDashboardChartData(array $filters = []): array
    {
        // 1. Tren jumlah pelanggaran berdasarkan periode (harian bila rentang <= 45 hari, bulanan bila lebih luas)
        $useDaily = false;
        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $start = Carbon::parse($filters['start_date'], 'Asia/Jakarta');
            $end = Carbon::parse($filters['end_date'], 'Asia/Jakarta');
            $useDaily = $start->diffInDays($end) <= 45;
        }

        $periodExpr = $useDaily
            ? 'DATE(sv.occurred_at)'
            : "DATE_FORMAT(sv.occurred_at, '%Y-%m')";

        $periodRows = $this->baseDbQuery($filters)
            ->selectRaw("{$periodExpr} as period_key, COUNT(sv.id) as total_cases, COALESCE(SUM(sv.points), 0) as total_points")
            ->groupBy(DB::raw($periodExpr))
            ->orderByRaw("{$periodExpr} ASC")
            ->get();

        $monthShort = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $periodLabels = [];
        $periodCounts = [];
        $periodPoints = [];
        foreach ($periodRows as $row) {
            $key = (string) $row->period_key;
            if ($useDaily) {
                $dt = Carbon::parse($key, 'Asia/Jakarta');
                $label = $dt->format('d') . ' ' . ($monthShort[$dt->month] ?? $dt->format('M')) . ' ' . $dt->format('Y');
            } else {
                $parts = explode('-', $key);
                $yr = $parts[0] ?? '';
                $mo = (int) ($parts[1] ?? 1);
                $label = ($monthShort[$mo] ?? $mo) . ' ' . $yr;
            }
            $periodLabels[] = $label;
            $periodCounts[] = (int) $row->total_cases;
            $periodPoints[] = (int) $row->total_points;
        }

        // 2. Jenis pelanggaran paling sering terjadi
        $categoryRows = $this->baseDbQuery($filters)
            ->join('violation_categories as vc', 'vc.id', '=', 'sv.violation_category_id')
            ->selectRaw('vc.id, vc.code, vc.name, COUNT(sv.id) as total_cases, COALESCE(SUM(sv.points), 0) as total_points')
            ->groupBy('vc.id', 'vc.code', 'vc.name')
            ->orderByDesc('total_cases')
            ->orderByDesc('total_points')
            ->get();

        $categoryLabels = [];
        $categoryCodes = [];
        $categoryCounts = [];
        $categoryPoints = [];
        foreach ($categoryRows as $row) {
            $categoryLabels[] = (string) $row->name;
            $categoryCodes[] = (string) $row->code;
            $categoryCounts[] = (int) $row->total_cases;
            $categoryPoints[] = (int) $row->total_points;
        }

        // 3. Akumulasi poin berdasarkan kelas
        $classStatsRaw = $this->baseDbQuery($filters)
            ->selectRaw('sv.class_id, COUNT(sv.id) as total_cases, COALESCE(SUM(sv.points), 0) as total_points')
            ->groupBy('sv.class_id')
            ->get()
            ->keyBy('class_id');

        $classesQuery = SchoolClass::query()
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name');

        if (!empty($filters['grade_level']) && in_array((int) $filters['grade_level'], [10, 11, 12], true)) {
            $classesQuery->where('grade_level', (int) $filters['grade_level']);
        }

        if (!empty($filters['class_id'])) {
            $classesQuery->where('id', (int) $filters['class_id']);
        }

        $displayClasses = $classesQuery->get();

        // Sertakan kelas historis bila ada pelanggaran tercatat di luar daftar kelas aktif
        $knownIds = $displayClasses->pluck('id')->all();
        $extraClassIds = $classStatsRaw->keys()->filter(fn ($cid) => !in_array((int) $cid, $knownIds, true))->all();
        if (!empty($extraClassIds)) {
            $extraClasses = SchoolClass::whereIn('id', $extraClassIds)->orderBy('grade_level')->orderBy('name')->get();
            $displayClasses = $displayClasses->concat($extraClasses);
        }

        $classLabels = [];
        $classPoints = [];
        $classCounts = [];
        foreach ($displayClasses as $cls) {
            $stat = $classStatsRaw->get($cls->id);
            $classLabels[] = (string) $cls->name;
            $classPoints[] = (int) ($stat->total_points ?? 0);
            $classCounts[] = (int) ($stat->total_cases ?? 0);
        }

        // 4. Jumlah siswa berdasarkan rentang total poin pelanggaran
        $recap = $this->getStudentAccumulationRecap($filters);
        $brackets = [
            '1–10 Poin (Ringan)' => 0,
            '11–25 Poin (Sedang)' => 0,
            '26–49 Poin (Tinggi)' => 0,
            '≥ 50 Poin (Berat)' => 0,
        ];

        foreach ($recap as $studentRow) {
            $pts = (int) $studentRow->total_points;
            if ($pts <= 0) {
                continue;
            }
            if ($pts <= 10) {
                $brackets['1–10 Poin (Ringan)']++;
            } elseif ($pts <= 25) {
                $brackets['11–25 Poin (Sedang)']++;
            } elseif ($pts <= 49) {
                $brackets['26–49 Poin (Tinggi)']++;
            } else {
                $brackets['≥ 50 Poin (Berat)']++;
            }
        }

        return [
            'periodTrend' => [
                'granularity' => $useDaily ? 'Harian' : 'Bulanan',
                'labels' => $periodLabels,
                'counts' => $periodCounts,
                'points' => $periodPoints,
            ],
            'topCategories' => [
                'labels' => $categoryLabels,
                'codes' => $categoryCodes,
                'counts' => $categoryCounts,
                'points' => $categoryPoints,
            ],
            'pointsByClass' => [
                'labels' => $classLabels,
                'points' => $classPoints,
                'counts' => $classCounts,
            ],
            'studentsByPointBracket' => [
                'labels' => array_keys($brackets),
                'counts' => array_values($brackets),
            ],
        ];
    }
}
