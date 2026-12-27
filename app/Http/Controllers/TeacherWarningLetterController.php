<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceSubmission;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
use App\Services\ViolationPointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherWarningLetterController extends Controller
{
    public function index(Request $request, ViolationPointService $pointService): View
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        if (!StudentWarningLetter::canUserView($user)) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Surat Peringatan (SP).');
        }

        $allowedSpTypes = StudentWarningLetter::allowedTypesForUser($user);
        $canIssueAnySp = !empty($allowedSpTypes);
        $homeroomClassIds = $teacher
            ? $teacher->homeroomClasses()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];
        $isSp1Only = (array_keys($allowedSpTypes) === ['sp_wali_kelas']);

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'class_id' => $request->filled('class_id') ? (int) $request->input('class_id') : null,
            'sp_type' => (string) $request->input('sp_type', ''),
            'status' => (string) $request->input('status', ''),
        ];

        $query = StudentWarningLetter::query()
            ->with(['student', 'schoolClass', 'issuer.teacher']);

        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('reason', 'like', $term)
                    ->orWhere('letter_number', 'like', $term)
                    ->orWhere('summons_location', 'like', $term)
                    ->orWhereHas('student', fn ($sq) => $sq->where('full_name', 'like', $term)->orWhere('nis', 'like', $term));
            });
        }

        if (!empty($filters['class_id'])) {
            $query->where('class_id', $filters['class_id']);
        }

        if (array_key_exists($filters['sp_type'], StudentWarningLetter::TYPES)) {
            $query->where('sp_type', $filters['sp_type']);
        } else {
            $filters['sp_type'] = '';
        }

        if (in_array($filters['status'], ['active', 'resolved'], true)) {
            $query->where('status', $filters['status']);
        } else {
            $filters['status'] = '';
        }

        $warningLetters = $query
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('issued_date')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        $allCountsRaw = StudentWarningLetter::query()
            ->selectRaw('sp_type, status, COUNT(*) as cnt')
            ->groupBy('sp_type', 'status')
            ->get();

        $summary = [
            'total' => 0,
            'active' => 0,
            'resolved' => 0,
            'by_type' => [
                'sp_wali_kelas' => 0,
                'sp_kesiswaan' => 0,
                'sp_kepala_sekolah' => 0,
            ],
        ];
        foreach ($allCountsRaw as $row) {
            $cnt = (int) $row->cnt;
            $summary['total'] += $cnt;
            if ($row->status === 'active') {
                $summary['active'] += $cnt;
            } else {
                $summary['resolved'] += $cnt;
            }
            if (isset($summary['by_type'][$row->sp_type])) {
                $summary['by_type'][$row->sp_type] += $cnt;
            }
        }

        $classes = SchoolClass::with([
            'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
        ])
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $studentPointsMap = $pointService->getAllStudentPointsMap();

        // Hitung jumlah keterlambatan terverifikasi per siswa (attendance_type = 'terlambat' atau is_late = true)
        $lateCountsMap = AttendanceSubmission::query()
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->where('attendance_type', 'terlambat')
                    ->orWhere('is_late', true);
            })
            ->selectRaw('student_id, COUNT(*) as late_total')
            ->groupBy('student_id')
            ->pluck('late_total', 'student_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Hitung jumlah Alpa terverifikasi per siswa
        $alpaCountsMap = AttendanceSubmission::query()
            ->where('status', '!=', 'pending')
            ->where(function ($q) {
                $q->where('attendance_type', 'alpa')
                    ->orWhere('status', 'rejected');
            })
            ->selectRaw('student_id, COUNT(*) as alpa_total')
            ->groupBy('student_id')
            ->pluck('alpa_total', 'student_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Jika pengguna hanya berwenang menerbitkan SP 1 (Wali Kelas), batasi opsi siswa ke kelas perwaliannya
        $optionClasses = ($isSp1Only && !empty($homeroomClassIds))
            ? $classes->whereIn('id', $homeroomClassIds)
            : $classes;

        $studentOptions = $optionClasses
            ->flatMap(function ($cls) use ($studentPointsMap, $lateCountsMap, $alpaCountsMap) {
                return $cls->enrollments
                    ->map(fn ($e) => $e->student)
                    ->filter(fn ($st) => $st && $st->status === 'aktif')
                    ->map(function ($st) use ($cls, $studentPointsMap, $lateCountsMap, $alpaCountsMap) {
                        return [
                            'id' => (int) $st->id,
                            'nis' => (string) $st->nis,
                            'full_name' => (string) $st->full_name,
                            'class_id' => (int) $cls->id,
                            'class_name' => (string) $cls->name,
                            'total_points' => (int) ($studentPointsMap[$st->id]['total_points'] ?? 0),
                            'late_count' => (int) ($lateCountsMap[$st->id] ?? 0),
                            'alpa_count' => (int) ($alpaCountsMap[$st->id] ?? 0),
                        ];
                    });
            })
            ->unique('id')
            ->sortBy('full_name')
            ->values();

        // Siswa yang terlambat lebih dari 3 kali (pengingat cepat penerbitan SP)
        $lateAlertStudents = $studentOptions
            ->filter(fn ($opt) => $opt['late_count'] > 3)
            ->sortByDesc('late_count')
            ->values();

        // Siswa yang Alpa >= 3 kali (pengingat cepat penerbitan SP)
        $alpaAlertStudents = $studentOptions
            ->filter(fn ($opt) => $opt['alpa_count'] >= 3)
            ->sortByDesc('alpa_count')
            ->values();

        $canViewViolation = $user->hasPermission('violation.view');

        return view('teacher.warnings', [
            'teacher' => $teacher,
            'user' => $user,
            'classes' => $classes,
            'filters' => $filters,
            'warningLetters' => $warningLetters,
            'summary' => $summary,
            'spTypes' => StudentWarningLetter::TYPES,
            'allowedSpTypes' => $allowedSpTypes,
            'canIssueAnySp' => $canIssueAnySp,
            'isSp1Only' => $isSp1Only,
            'homeroomClassIds' => $homeroomClassIds,
            'studentOptions' => $studentOptions,
            'lateAlertStudents' => $lateAlertStudents,
            'alpaAlertStudents' => $alpaAlertStudents,
            'canViewViolation' => $canViewViolation,
            'totalViolationsBadge' => $canViewViolation ? StudentViolation::where('status', 'recorded')->count() : 0,
            'activeWarningsBadge' => $summary['active'],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $allowedSpTypes = StudentWarningLetter::allowedTypesForUser($user);

        if (empty($allowedSpTypes)) {
            abort(403, 'Role Anda tidak memiliki kewenangan menerbitkan Surat Peringatan (SP).');
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'sp_type' => ['required', 'string', Rule::in(array_keys($allowedSpTypes))],
            'letter_number' => ['nullable', 'string', 'max:80'],
            'issued_date' => ['required', 'date'],
            'summons_date' => ['nullable', 'date', 'after_or_equal:issued_date'],
            'summons_time' => ['nullable', 'string', 'max:30'],
            'summons_location' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:1500'],
            'evidence_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'student_id.required' => 'Siswa wajib dipilih.',
            'sp_type.required' => 'Jenis SP wajib dipilih.',
            'sp_type.in' => 'Anda hanya berwenang menerbitkan: ' . implode(', ', $allowedSpTypes) . '.',
            'issued_date.required' => 'Tanggal penerbitan SP wajib diisi.',
            'summons_date.after_or_equal' => 'Tanggal pemanggilan tidak boleh lebih awal dari tanggal SP.',
            'reason.required' => 'Keterangan/alasan SP wajib diisi.',
            'evidence_file.mimes' => 'File bukti SP harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'evidence_file.max' => 'Ukuran file bukti SP maksimal 5 MB.',
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);
        $studentCurrentClass = $student->currentClass();

        // Pembatasan kelas perwalian khusus Wali Kelas (hanya memiliki kewenangan SP 1)
        $isSp1Only = ($validated['sp_type'] === 'sp_wali_kelas')
            && !array_key_exists('sp_kesiswaan', $allowedSpTypes)
            && !array_key_exists('sp_kepala_sekolah', $allowedSpTypes);

        if ($isSp1Only) {
            $homeroomClassIds = $user->teacher
                ? $user->teacher->homeroomClasses()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];
            if (!empty($homeroomClassIds) && (!$studentCurrentClass || !in_array((int) $studentCurrentClass->id, $homeroomClassIds, true))) {
                $errMsg = 'Wali Kelas hanya dapat menerbitkan SP 1 untuk siswa di kelas perwaliannya.';
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 403);
                }
                return back()->withInput()->withErrors(['student_id' => $errMsg]);
            }
        }

        $evidencePath = $this->storeEvidenceFile($request, $student, (string) $validated['issued_date']);

        $warning = DB::transaction(function () use ($validated, $student, $studentCurrentClass, $evidencePath) {
            $created = StudentWarningLetter::create([
                'student_id' => $student->id,
                'class_id' => $studentCurrentClass?->id,
                'sp_type' => $validated['sp_type'],
                'letter_number' => !empty($validated['letter_number']) ? trim((string) $validated['letter_number']) : null,
                'issued_date' => $validated['issued_date'],
                'summons_date' => $validated['summons_date'] ?? null,
                'summons_time' => !empty($validated['summons_time']) ? trim((string) $validated['summons_time']) : null,
                'summons_location' => !empty($validated['summons_location']) ? trim((string) $validated['summons_location']) : null,
                'reason' => trim((string) $validated['reason']),
                'evidence_path' => $evidencePath,
                'status' => 'active',
                'issued_by' => Auth::id(),
            ]);

            ActivityLog::record('teacher.warning_letter.created', Auth::id(), $created, [
                'student_id' => $student->id,
                'sp_type' => $created->sp_type,
                'summons_date' => $created->summons_date?->toDateString(),
            ]);

            return $created;
        });

        $msg = "{$warning->type_label} untuk siswa '{$student->full_name}' berhasil diterbitkan dan otomatis tampil di Dashboard Siswa & Portal Orang Tua.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'warning_letter' => $warning->load(['student', 'schoolClass']),
            ], 201);
        }

        return redirect()->route('teacher.warnings.index')->with('status', $msg);
    }

    public function update(Request $request, StudentWarningLetter $warningLetter): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $allowedSpTypes = StudentWarningLetter::allowedTypesForUser($user);

        if (!array_key_exists($warningLetter->sp_type, $allowedSpTypes)) {
            abort(403, 'Anda tidak berwenang mengubah jenis SP ini.');
        }

        $validated = $request->validate([
            'sp_type' => ['required', 'string', Rule::in(array_keys($allowedSpTypes))],
            'letter_number' => ['nullable', 'string', 'max:80'],
            'issued_date' => ['required', 'date'],
            'summons_date' => ['nullable', 'date', 'after_or_equal:issued_date'],
            'summons_time' => ['nullable', 'string', 'max:30'],
            'summons_location' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:1500'],
            'status' => ['nullable', 'in:active,resolved'],
            'evidence_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'sp_type.in' => 'Anda hanya berwenang mengelola: ' . implode(', ', $allowedSpTypes) . '.',
            'summons_date.after_or_equal' => 'Tanggal pemanggilan tidak boleh lebih awal dari tanggal SP.',
            'evidence_file.mimes' => 'File bukti SP harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'evidence_file.max' => 'Ukuran file bukti SP maksimal 5 MB.',
        ]);

        $warningLetter->loadMissing('student');
        $newEvidencePath = $warningLetter->evidence_path;

        if ($request->hasFile('evidence_file') && $warningLetter->student) {
            $this->deleteEvidenceFile($warningLetter->evidence_path);
            $newEvidencePath = $this->storeEvidenceFile($request, $warningLetter->student, (string) $validated['issued_date']);
        }

        $warningLetter->update([
            'sp_type' => $validated['sp_type'],
            'letter_number' => !empty($validated['letter_number']) ? trim((string) $validated['letter_number']) : null,
            'issued_date' => $validated['issued_date'],
            'summons_date' => $validated['summons_date'] ?? null,
            'summons_time' => !empty($validated['summons_time']) ? trim((string) $validated['summons_time']) : null,
            'summons_location' => !empty($validated['summons_location']) ? trim((string) $validated['summons_location']) : null,
            'reason' => trim((string) $validated['reason']),
            'status' => $validated['status'] ?? $warningLetter->status,
            'evidence_path' => $newEvidencePath,
        ]);

        ActivityLog::record('teacher.warning_letter.updated', Auth::id(), $warningLetter, [
            'sp_type' => $warningLetter->sp_type,
            'status' => $warningLetter->status,
        ]);

        $msg = "Data {$warningLetter->type_label} untuk '{$warningLetter->student?->full_name}' berhasil diperbarui.";

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg, 'warning_letter' => $warningLetter->fresh()])
            : redirect()->route('teacher.warnings.index')->with('status', $msg);
    }

    public function toggleStatus(Request $request, StudentWarningLetter $warningLetter): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $allowedSpTypes = StudentWarningLetter::allowedTypesForUser($user);

        if (!array_key_exists($warningLetter->sp_type, $allowedSpTypes)) {
            abort(403, 'Anda tidak berwenang mengubah status jenis SP ini.');
        }

        $newStatus = $warningLetter->status === 'active' ? 'resolved' : 'active';
        $warningLetter->update(['status' => $newStatus]);

        ActivityLog::record('teacher.warning_letter.toggled', Auth::id(), $warningLetter, [
            'status' => $newStatus,
        ]);

        $label = $newStatus === 'resolved' ? 'ditandai Selesai' : 'diaktifkan kembali';
        $msg = "{$warningLetter->type_label} berhasil {$label}.";

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg, 'status' => $newStatus])
            : redirect()->route('teacher.warnings.index')->with('status', $msg);
    }

    public function destroy(Request $request, StudentWarningLetter $warningLetter): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $allowedSpTypes = StudentWarningLetter::allowedTypesForUser($user);

        if (!array_key_exists($warningLetter->sp_type, $allowedSpTypes)) {
            abort(403, 'Anda tidak berwenang menghapus jenis SP ini.');
        }

        $name = $warningLetter->student?->full_name ?? '-';
        $typeLabel = $warningLetter->type_label;

        DB::transaction(function () use ($warningLetter) {
            $this->deleteEvidenceFile($warningLetter->evidence_path);
            ActivityLog::record('teacher.warning_letter.deleted', Auth::id(), $warningLetter, [
                'student_id' => $warningLetter->student_id,
                'sp_type' => $warningLetter->sp_type,
            ]);
            $warningLetter->delete();
        });

        $msg = "{$typeLabel} untuk '{$name}' berhasil dihapus.";

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg])
            : redirect()->route('teacher.warnings.index')->with('status', $msg);
    }

    private function storeEvidenceFile(Request $request, Student $student, string $issuedDate): ?string
    {
        if (!$request->hasFile('evidence_file')) {
            return null;
        }

        $file = $request->file('evidence_file');
        $uploadDir = public_path('uploads/sp');
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $safeNis = preg_replace('/[^0-9A-Za-z]/', '', (string) $student->nis) ?: 'siswa';
        $safeName = 'sp_' . $safeNis . '_' . $issuedDate . '_' . Str::random(8) . '.' . $ext;
        $file->move($uploadDir, $safeName);

        return 'uploads/sp/' . $safeName;
    }

    private function deleteEvidenceFile(?string $relativePath): void
    {
        if (empty($relativePath) || !str_starts_with($relativePath, 'uploads/sp/')) {
            return;
        }

        $fullPath = public_path($relativePath);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
