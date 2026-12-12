<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Services\ViolationPointService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ViolationDashboardController extends Controller
{
    /**
     * Halaman 3 — Dashboard Pelanggaran Siswa (FR-18).
     * Berfokus murni pada data pelanggaran siswa (tanpa data presensi).
     */
    public function index(Request $request, ViolationPointService $pointService): View
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
        ]);

        $filters = [
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'class_id' => !empty($validated['class_id']) ? (int) $validated['class_id'] : null,
        ];

        $summary = $pointService->getSummaryMetrics($filters);
        $charts = $pointService->getDashboardChartData($filters);
        $studentRecap = $pointService->getStudentAccumulationRecap($filters);

        $classes = SchoolClass::query()
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $selectedClass = !empty($filters['class_id'])
            ? SchoolClass::find($filters['class_id'])
            : null;

        return view('violations.dashboard', [
            'summary' => $summary,
            'charts' => $charts,
            'studentRecap' => $studentRecap,
            'filters' => $filters,
            'classes' => $classes,
            'selectedClass' => $selectedClass,
        ]);
    }
}
