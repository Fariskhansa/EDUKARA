<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\AttendanceSubmission;
use App\Models\SchoolClass;
use App\Models\StudentViolation;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminClassController extends Controller
{
    public function index(Request $request): View
    {
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->input('academic_year_id') : null;

        $query = SchoolClass::query()
            ->with([
                'academicYear',
                'homeroomTeacher',
                'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
            ]);

        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        }

        $classes = $query->orderByDesc('is_active')->orderBy('grade_level')->orderBy('name')->get();
        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('starts_on')->get();
        $teachers = Teacher::where('is_active', true)->orderBy('full_name')->get();

        return view('admin.classes', [
            'classes' => $classes,
            'academicYears' => $academicYears,
            'teachers' => $teachers,
            'selectedYearId' => $academicYearId,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'grade_level' => ['required', 'in:10,11,12'],
            'name' => ['required', 'string', 'max:50'],
            'program' => ['nullable', 'string', 'max:50'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
        ]);

        $exists = SchoolClass::where('academic_year_id', $validated['academic_year_id'])
            ->where('name', trim($validated['name']))
            ->exists();

        if ($exists) {
            $err = 'Nama kelas sudah ada pada tahun ajaran yang dipilih.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withInput()->withErrors(['name' => $err]);
        }

        $cls = SchoolClass::create([
            'academic_year_id' => (int) $validated['academic_year_id'],
            'grade_level' => (string) $validated['grade_level'],
            'name' => trim($validated['name']),
            'program' => !empty($validated['program']) ? trim($validated['program']) : 'Umum',
            'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
            'is_active' => true,
        ]);

        ActivityLog::record('admin.class.created', Auth::id(), $cls, ['name' => $cls->name]);

        $msg = "Kelas '{$cls->name}' berhasil ditambahkan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'class' => $cls], 201)
            : redirect()->route('admin.classes.index')->with('status', $msg);
    }

    public function update(Request $request, SchoolClass $schoolClass): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'grade_level' => ['required', 'in:10,11,12'],
            'name' => ['required', 'string', 'max:50'],
            'program' => ['nullable', 'string', 'max:50'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $schoolClass->update([
            'academic_year_id' => (int) $validated['academic_year_id'],
            'grade_level' => (string) $validated['grade_level'],
            'name' => trim($validated['name']),
            'program' => !empty($validated['program']) ? trim($validated['program']) : 'Umum',
            'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $schoolClass->is_active,
        ]);

        ActivityLog::record('admin.class.updated', Auth::id(), $schoolClass);

        $msg = "Data kelas '{$schoolClass->name}' berhasil diperbarui.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.classes.index')->with('status', $msg);
    }

    public function destroy(Request $request, SchoolClass $schoolClass): JsonResponse|RedirectResponse
    {
        $hasDependent = $schoolClass->enrollments()->exists()
            || AttendanceSubmission::where('class_id', $schoolClass->id)->exists()
            || StudentViolation::where('class_id', $schoolClass->id)->exists();

        if ($hasDependent) {
            $err = "Kelas '{$schoolClass->name}' masih memiliki siswa terdaftar atau data historis presensi/pelanggaran sehingga tidak dapat dihapus.";
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['class' => $err]);
        }

        $name = $schoolClass->name;
        ActivityLog::record('admin.class.deleted', Auth::id(), $schoolClass, ['name' => $name]);
        $schoolClass->delete();

        $msg = "Kelas '{$name}' berhasil dihapus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.classes.index')->with('status', $msg);
    }

    public function storeAcademicYear(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_years', 'name')],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ]);

        $year = AcademicYear::create([
            'name' => trim($validated['name']),
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'is_active' => false,
        ]);

        ActivityLog::record('admin.academic_year.created', Auth::id(), $year);

        $msg = "Tahun ajaran '{$year->name}' berhasil ditambahkan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'academic_year' => $year], 201)
            : redirect()->route('admin.classes.index')->with('status', $msg);
    }

    public function activateAcademicYear(Request $request, AcademicYear $academicYear): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($academicYear) {
            AcademicYear::query()->update(['is_active' => false]);
            $academicYear->update(['is_active' => true]);
            ActivityLog::record('admin.academic_year.activated', Auth::id(), $academicYear);
        });

        $msg = "Tahun ajaran aktif diubah menjadi '{$academicYear->name}'.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->back()->with('status', $msg);
    }
}
