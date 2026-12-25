<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SchoolClass;
use App\Models\StudentViolation;
use App\Services\ViolationExcelExportService;
use App\Services\ViolationPointService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ViolationReportController extends Controller
{
    /**
     * Halaman 2 — Laporan Pelanggaran Siswa (FR-16).
     */
    public function index(Request $request, ViolationPointService $pointService): View
    {
        $filters = $this->extractFilters($request);

        $query = StudentViolation::query()
            ->with(['student', 'schoolClass', 'category', 'reporter.teacher']);

        $pointService->applyFilters($query, $filters);

        $violations = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $summary = $pointService->getSummaryMetrics($filters);
        $studentRecap = $pointService->getStudentAccumulationRecap($filters);

        $classes = SchoolClass::query()
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $selectedClass = !empty($filters['class_id'])
            ? SchoolClass::find($filters['class_id'])
            : null;

        return view('violations.report', [
            'violations' => $violations,
            'studentRecap' => $studentRecap,
            'summary' => $summary,
            'filters' => $filters,
            'classes' => $classes,
            'selectedClass' => $selectedClass,
            'canExport' => Auth::user()->hasPermission('report.export'),
        ]);
    }

    /**
     * FR-17 — Ekspor Laporan Pelanggaran ke file Excel (.xlsx) sesuai filter aktif.
     */
    public function export(
        Request $request,
        ViolationPointService $pointService,
        ViolationExcelExportService $excelService
    ): Response {
        $filters = $this->extractFilters($request);

        $query = StudentViolation::query()
            ->with(['student', 'schoolClass', 'category', 'reporter.teacher']);

        $pointService->applyFilters($query, $filters);

        $violations = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        $summary = $pointService->getSummaryMetrics($filters);
        $studentRecap = $pointService->getStudentAccumulationRecap($filters);

        $selectedClass = !empty($filters['class_id'])
            ? SchoolClass::find($filters['class_id'])
            : null;

        $user = Auth::user();
        $exporterName = $user->teacher?->full_name ?? $user->name ?? 'Petugas';

        $xlsxBinary = $excelService->generateXlsx(
            violations: $violations,
            studentRecap: $studentRecap,
            summary: $summary,
            schoolClass: $selectedClass,
            startDate: $filters['start_date'],
            endDate: $filters['end_date'],
            exportedByName: $exporterName,
            gradeLevel: $filters['grade_level'],
            month: $filters['month']
        );

        $fileName = $excelService->buildFileName(
            schoolClass: $selectedClass,
            startDate: $filters['start_date'],
            endDate: $filters['end_date'],
            gradeLevel: $filters['grade_level'],
            month: $filters['month']
        );

        ActivityLog::record('report.violation_exported', Auth::id(), $selectedClass, [
            'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'],
            'month' => $filters['month'],
            'grade_level' => $filters['grade_level'],
            'class_id' => $filters['class_id'],
            'total_rows' => $violations->count(),
            'file_name' => $fileName,
        ]);

        return response($xlsxBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function extractFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'grade_level' => ['nullable', 'integer', 'in:10,11,12'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
        ]);

        return [
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'month' => $validated['month'] ?? null,
            'grade_level' => !empty($validated['grade_level']) ? (int) $validated['grade_level'] : null,
            'class_id' => !empty($validated['class_id']) ? (int) $validated['class_id'] : null,
        ];
    }
}
