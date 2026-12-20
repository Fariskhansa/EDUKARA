<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\ClassEnrollment;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminStudentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $classId = $request->filled('class_id') ? (int) $request->input('class_id') : null;

        $query = Student::query()
            ->with([
                'user',
                'guardians',
                'enrollments' => fn ($q) => $q->whereNull('left_at')->with('schoolClass')->latest('enrolled_at'),
            ]);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('nis', 'like', $term)
                    ->orWhere('nisn', 'like', $term)
                    ->orWhere('full_name', 'like', $term);
            });
        }

        if ($classId) {
            $query->whereHas('enrollments', fn ($eq) => $eq->where('class_id', $classId)->whereNull('left_at'));
        }

        $students = $query->orderBy('full_name')->paginate(15)->withQueryString();
        $classes = SchoolClass::where('is_active', true)->orderBy('grade_level')->orderBy('name')->get();

        return view('admin.students', [
            'students' => $students,
            'classes' => $classes,
            'filters' => [
                'search' => $search,
                'class_id' => $classId,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'nis' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('students', 'nis')],
            'nisn' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nisn')],
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:L,P'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
        ], [
            'nis.required' => 'NIS wajib diisi.',
            'nis.regex' => 'NIS hanya boleh berisi angka.',
            'nis.unique' => 'NIS sudah terdaftar.',
            'full_name.required' => 'Nama lengkap siswa wajib diisi.',
        ]);

        $student = DB::transaction(function () use ($validated) {
            // Siswa login menggunakan NIS tanpa password sesuai kebijakan EDUKARA
            $user = User::create([
                'name' => trim($validated['full_name']),
                'username' => null,
                'email' => null,
                'password' => null,
                'is_active' => true,
            ]);

            $siswaRoleId = Role::where('name', 'siswa')->value('id');
            if ($siswaRoleId) {
                $user->roles()->attach($siswaRoleId, ['assigned_by' => Auth::id(), 'assigned_at' => now()]);
            }

            $created = Student::create([
                'user_id' => $user->id,
                'nis' => trim($validated['nis']),
                'nisn' => !empty($validated['nisn']) ? trim($validated['nisn']) : null,
                'full_name' => trim($validated['full_name']),
                'gender' => $validated['gender'],
                'status' => 'aktif',
            ]);

            if (!empty($validated['class_id'])) {
                $cls = SchoolClass::findOrFail((int) $validated['class_id']);
                ClassEnrollment::create([
                    'student_id' => $created->id,
                    'class_id' => $cls->id,
                    'academic_year_id' => $cls->academic_year_id,
                    'enrolled_at' => now()->toDateString(),
                ]);
            }

            ActivityLog::record('admin.student.created', Auth::id(), $created, ['nis' => $created->nis]);

            return $created;
        });

        $msg = "Data siswa '{$student->full_name}' (NIS: {$student->nis}) dan akun login NIS berhasil dibuat.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'student' => $student], 201)
            : redirect()->route('admin.students.index')->with('status', $msg);
    }

    public function update(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'nis' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('students', 'nis')->ignore($student->id)],
            'nisn' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nisn')->ignore($student->id)],
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:L,P'],
            'status' => ['required', 'in:aktif,lulus,pindah,nonaktif'],
        ]);

        DB::transaction(function () use ($student, $validated) {
            $student->update([
                'nis' => trim($validated['nis']),
                'nisn' => !empty($validated['nisn']) ? trim($validated['nisn']) : null,
                'full_name' => trim($validated['full_name']),
                'gender' => $validated['gender'],
                'status' => $validated['status'],
            ]);

            if ($student->user) {
                $student->user->update([
                    'name' => $student->full_name,
                    'is_active' => $student->status === 'aktif',
                ]);
            }

            ActivityLog::record('admin.student.updated', Auth::id(), $student, ['status' => $student->status]);
        });

        $msg = "Data siswa '{$student->full_name}' berhasil diperbarui.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.students.index')->with('status', $msg);
    }

    public function assignClass(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
        ]);

        $schoolClass = SchoolClass::findOrFail((int) $validated['class_id']);
        $activeYearId = $schoolClass->academic_year_id ?: AcademicYear::where('is_active', true)->value('id');

        DB::transaction(function () use ($student, $schoolClass, $activeYearId) {
            ClassEnrollment::where('student_id', $student->id)
                ->whereNull('left_at')
                ->update(['left_at' => now()->toDateString()]);

            ClassEnrollment::create([
                'student_id' => $student->id,
                'class_id' => $schoolClass->id,
                'academic_year_id' => $activeYearId,
                'enrolled_at' => now()->toDateString(),
            ]);

            ActivityLog::record('admin.student.assigned_class', Auth::id(), $student, ['class_id' => $schoolClass->id]);
        });

        $msg = "Kelas siswa '{$student->full_name}' berhasil diatur ke {$schoolClass->name}.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.students.index')->with('status', $msg);
    }

    public function destroy(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        $hasHistory = $student->submissions()->exists() || $student->violations()->exists();
        if ($hasHistory) {
            $err = "Data siswa '{$student->full_name}' memiliki riwayat presensi/pelanggaran sehingga tidak dapat dihapus. Ubah status siswa menjadi Nonaktif/Pindah/Lulus melalui tombol Edit.";
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['student' => $err]);
        }

        $name = $student->full_name;
        DB::transaction(function () use ($student, $name) {
            $user = $student->user;
            $student->guardians()->detach();
            $student->enrollments()->delete();

            ActivityLog::record('admin.student.deleted', Auth::id(), $student, [
                'nis' => $student->nis,
                'name' => $name,
                'user_id' => $student->user_id,
            ]);

            $student->delete();

            if ($user) {
                $hasOtherRoleOrProfile = $user->teacher !== null
                    || $user->guardian !== null
                    || $user->hasRole(['admin_sistem', 'guru', 'wakasek_kesiswaan', 'wakasek_kurikulum', 'kepala_sekolah', 'orang_tua']);

                if (!$hasOtherRoleOrProfile && (int) $user->id !== (int) Auth::id()) {
                    $user->roles()->detach();
                    $user->delete();
                } else {
                    $siswaRoleId = Role::where('name', 'siswa')->value('id');
                    if ($siswaRoleId) {
                        $user->roles()->detach($siswaRoleId);
                    }
                }
            }
        });

        $msg = "Data siswa '{$name}' berhasil dihapus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.students.index')->with('status', $msg);
    }
}
