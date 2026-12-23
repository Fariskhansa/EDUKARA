<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\ViolationCategory;
use App\Services\ViolationPointService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentViolationController extends Controller
{
    /**
     * Halaman 1 — Data & Pencatatan Pelanggaran Siswa.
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
            ->paginate(10)
            ->withQueryString();

        $summary = $pointService->getSummaryMetrics($filters);
        $studentPointsMap = $pointService->getAllStudentPointsMap();

        $classes = SchoolClass::query()
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $activeCategories = ViolationCategory::query()
            ->where('is_active', true)
            ->orderBy('default_points')
            ->orderBy('name')
            ->get();

        $allCategories = ViolationCategory::query()
            ->orderBy('default_points')
            ->orderBy('name')
            ->get();

        $studentsRaw = Student::query()
            ->where('status', 'aktif')
            ->with(['enrollments' => fn ($q) => $q->whereNull('left_at')->with('schoolClass')->latest('enrolled_at')])
            ->orderBy('full_name')
            ->get();

        $studentOptions = $studentsRaw->map(function (Student $student) use ($studentPointsMap) {
            $enrollment = $student->enrollments->first();
            $classObj = $enrollment?->schoolClass;
            return [
                'id' => (int) $student->id,
                'nis' => (string) $student->nis,
                'full_name' => (string) $student->full_name,
                'class_id' => $classObj ? (int) $classObj->id : null,
                'class_name' => $classObj ? (string) $classObj->name : '-',
                'total_points' => (int) ($studentPointsMap[$student->id]['total_points'] ?? 0),
            ];
        })->values();

        $detailViolation = null;
        if ($request->filled('detail')) {
            $detailViolation = StudentViolation::with(['student', 'schoolClass', 'category', 'reporter.teacher'])
                ->recorded()
                ->find((int) $request->input('detail'));
        }

        return view('violations.index', [
            'violations' => $violations,
            'filters' => $filters,
            'summary' => $summary,
            'studentPointsMap' => $studentPointsMap,
            'classes' => $classes,
            'activeCategories' => $activeCategories,
            'allCategories' => $allCategories,
            'studentOptions' => $studentOptions,
            'detailViolation' => $detailViolation,
            'canCreate' => Auth::user()->hasPermission('violation.create'),
        ]);
    }

    /**
     * Menyimpan catatan pelanggaran baru secara transaksional.
     */
    public function store(Request $request, ViolationPointService $pointService): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'violation_category_id' => ['required', 'integer', 'exists:violation_categories,id'],
            'occurred_at' => ['required', 'date'],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'student_id.required' => 'Siswa wajib dipilih.',
            'student_id.exists' => 'Data siswa tidak ditemukan.',
            'violation_category_id.required' => 'Jenis pelanggaran wajib dipilih.',
            'violation_category_id.exists' => 'Jenis pelanggaran tidak valid.',
            'occurred_at.required' => 'Tanggal pelanggaran wajib diisi.',
            'occurred_at.date' => 'Format tanggal pelanggaran tidak valid.',
            'description.required' => 'Keterangan pelanggaran wajib diisi.',
            'description.max' => 'Keterangan pelanggaran maksimal 1000 karakter.',
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);
        $category = ViolationCategory::findOrFail((int) $validated['violation_category_id']);

        if (!$category->is_active) {
            throw ValidationException::withMessages([
                'violation_category_id' => 'Jenis pelanggaran yang dipilih sedang nonaktif dan tidak dapat digunakan.',
            ]);
        }

        $classId = $pointService->resolveStudentClassId($student);
        if (!$classId) {
            throw ValidationException::withMessages([
                'student_id' => 'Siswa belum terdaftar pada kelas aktif manapun.',
            ]);
        }

        // Bobot poin selalu diambil dari master jenis pelanggaran di server (guru tidak dapat memanipulasi bobot poin)
        $points = (int) $category->default_points;
        $occurredAt = $this->parseOccurredAt((string) $validated['occurred_at']);
        $description = trim((string) $validated['description']);

        $result = DB::transaction(function () use ($student, $classId, $category, $points, $occurredAt, $description, $pointService) {
            $violation = StudentViolation::create([
                'student_id' => $student->id,
                'class_id' => $classId,
                'violation_category_id' => $category->id,
                'points' => $points,
                'occurred_at' => $occurredAt,
                'description' => $description,
                'reported_by' => Auth::id(),
                'status' => 'recorded',
            ]);

            $totalPoints = $pointService->getStudentTotalPoints((int) $student->id);

            ActivityLog::record('violation.created', Auth::id(), $violation, [
                'student_id' => $student->id,
                'class_id' => $classId,
                'violation_category_id' => $category->id,
                'points' => $points,
                'student_total_points' => $totalPoints,
            ]);

            return [
                'violation' => $violation->load(['student', 'schoolClass', 'category', 'reporter.teacher']),
                'total_points' => $totalPoints,
            ];
        });

        $message = "Pelanggaran untuk {$student->full_name} berhasil dicatat (+{$points} poin). Akumulasi poin saat ini: {$result['total_points']} poin.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'violation' => $result['violation'],
                'student_total_points' => $result['total_points'],
            ], 201);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'data'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violations.index')
            ->with('status', $message);
    }

    /**
     * Menampilkan detail satu catatan pelanggaran.
     */
    public function show(Request $request, StudentViolation $violation, ViolationPointService $pointService): JsonResponse|RedirectResponse
    {
        $violation->load(['student', 'schoolClass', 'category', 'reporter.teacher']);
        $totalPoints = $pointService->getStudentTotalPoints((int) $violation->student_id);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $violation->id,
                'student_name' => $violation->student?->full_name ?? '-',
                'student_nis' => $violation->student?->nis ?? '-',
                'class_name' => $violation->schoolClass?->name ?? '-',
                'category_name' => $violation->category?->name ?? '-',
                'category_code' => $violation->category?->code ?? '-',
                'points' => (int) $violation->points,
                'student_total_points' => $totalPoints,
                'occurred_at' => $violation->occurred_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
                'occurred_date' => $violation->occurred_at?->timezone('Asia/Jakarta')->format('Y-m-d'),
                'description' => $violation->description ?? '-',
                'reporter_name' => $violation->reporter_display_name,
                'status' => $violation->status,
            ]);
        }

        return redirect()->route('violations.index', ['detail' => $violation->id]);
    }

    /**
     * Memperbarui catatan pelanggaran yang sudah tercatat.
     */
    public function update(Request $request, StudentViolation $violation, ViolationPointService $pointService): JsonResponse|RedirectResponse
    {
        if ($violation->status !== 'recorded') {
            throw ValidationException::withMessages([
                'violation' => 'Catatan pelanggaran yang sudah dibatalkan tidak dapat diubah.',
            ]);
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'violation_category_id' => ['required', 'integer', 'exists:violation_categories,id'],
            'occurred_at' => ['required', 'date'],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'student_id.required' => 'Siswa wajib dipilih.',
            'violation_category_id.required' => 'Jenis pelanggaran wajib dipilih.',
            'occurred_at.required' => 'Tanggal pelanggaran wajib diisi.',
            'description.required' => 'Keterangan pelanggaran wajib diisi.',
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);
        $newCategoryId = (int) $validated['violation_category_id'];
        $category = ViolationCategory::findOrFail($newCategoryId);

        // Bila jenis pelanggaran berubah, gunakan bobot jenis baru (wajib aktif); bila sama, pertahankan snapshot poin histori
        $points = (int) $violation->points;
        if ($newCategoryId !== (int) $violation->violation_category_id) {
            if (!$category->is_active) {
                throw ValidationException::withMessages([
                    'violation_category_id' => 'Jenis pelanggaran baru sedang nonaktif.',
                ]);
            }
            $points = (int) $category->default_points;
        }

        $classId = (int) $violation->class_id;
        if ((int) $student->id !== (int) $violation->student_id) {
            $resolvedClassId = $pointService->resolveStudentClassId($student);
            if (!$resolvedClassId) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa belum terdaftar pada kelas aktif manapun.',
                ]);
            }
            $classId = $resolvedClassId;
        }

        $occurredAt = $this->parseOccurredAt((string) $validated['occurred_at'], $violation->occurred_at);
        $description = trim((string) $validated['description']);

        $totalPoints = DB::transaction(function () use ($violation, $student, $classId, $newCategoryId, $points, $occurredAt, $description, $pointService) {
            $violation->update([
                'student_id' => $student->id,
                'class_id' => $classId,
                'violation_category_id' => $newCategoryId,
                'points' => $points,
                'occurred_at' => $occurredAt,
                'description' => $description,
            ]);

            $updatedTotal = $pointService->getStudentTotalPoints((int) $student->id);

            ActivityLog::record('violation.updated', Auth::id(), $violation, [
                'student_id' => $student->id,
                'class_id' => $classId,
                'violation_category_id' => $newCategoryId,
                'points' => $points,
                'student_total_points' => $updatedTotal,
            ]);

            return $updatedTotal;
        });

        $message = "Catatan pelanggaran {$student->full_name} berhasil diperbarui. Akumulasi poin saat ini: {$totalPoints} poin.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'violation' => $violation->fresh(['student', 'schoolClass', 'category', 'reporter.teacher']),
                'student_total_points' => $totalPoints,
            ]);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'data'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violations.index')
            ->with('status', $message);
    }

    private function extractFilters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
        ]);

        return [
            'search' => trim((string) ($validated['search'] ?? '')),
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'class_id' => !empty($validated['class_id']) ? (int) $validated['class_id'] : null,
        ];
    }

    private function parseOccurredAt(string $rawDate, ?Carbon $existing = null): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($rawDate))) {
            $base = Carbon::createFromFormat('Y-m-d', trim($rawDate), 'Asia/Jakarta');
            if ($existing) {
                return $base->setTime($existing->hour, $existing->minute, $existing->second);
            }
            $nowWib = Carbon::now('Asia/Jakarta');
            return $base->isSameDay($nowWib)
                ? $base->setTime($nowWib->hour, $nowWib->minute, $nowWib->second)
                : $base->setTime(8, 0, 0);
        }

        return Carbon::parse($rawDate, 'Asia/Jakarta');
    }
}
