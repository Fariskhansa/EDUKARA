<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ClassOfficer;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAssignmentController extends Controller
{
    private const DUTY_SETTING_KEY = 'assignments.duty_teachers';

    public function index(): View
    {
        $classes = SchoolClass::query()
            ->where('is_active', true)
            ->with([
                'homeroomTeacher',
                'academicYear',
                'officers' => fn ($q) => $q->where('position', 'pj_kelas')->with('student'),
                'enrollments' => fn ($q) => $q->whereNull('left_at')->with('student'),
            ])
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $studentsByClass = [];
        foreach ($classes as $cls) {
            $studentsByClass[$cls->id] = $cls->enrollments
                ->map(fn ($e) => $e->student)
                ->filter(fn ($st) => $st && $st->status === 'aktif')
                ->sortBy('full_name')
                ->values()
                ->map(fn ($st) => [
                    'id' => (int) $st->id,
                    'nis' => (string) $st->nis,
                    'full_name' => (string) $st->full_name,
                ])
                ->all();
        }

        $teachers = Teacher::where('is_active', true)->orderBy('full_name')->get();

        $dutyEntries = $this->getDutyTeacherEntries();
        $dutyTeacherIds = collect($dutyEntries)->pluck('teacher_id')->map(fn ($id) => (int) $id)->all();
        $dutyTeachersMap = Teacher::whereIn('id', $dutyTeacherIds)->get()->keyBy('id');

        $dutyTeachers = collect($dutyEntries)->map(function ($entry) use ($dutyTeachersMap) {
            $t = $dutyTeachersMap->get((int) ($entry['teacher_id'] ?? 0));
            return $t ? [
                'teacher' => $t,
                'notes' => $entry['notes'] ?? '',
                'assigned_at' => $entry['assigned_at'] ?? null,
            ] : null;
        })->filter()->values();

        return view('admin.assignments', [
            'classes' => $classes,
            'teachers' => $teachers,
            'studentsByClass' => $studentsByClass,
            'dutyTeachers' => $dutyTeachers,
        ]);
    }

    public function assignHomeroom(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
        ]);

        $cls = SchoolClass::findOrFail((int) $validated['class_id']);
        $teacher = !empty($validated['teacher_id']) ? Teacher::findOrFail((int) $validated['teacher_id']) : null;

        $cls->update(['homeroom_teacher_id' => $teacher?->id]);

        ActivityLog::record('admin.assignment.homeroom', Auth::id(), $cls, [
            'teacher_id' => $teacher?->id,
        ]);

        $msg = $teacher
            ? "Wali Kelas {$cls->name} ditetapkan kepada {$teacher->full_name}."
            : "Penugasan Wali Kelas {$cls->name} dikosongkan.";

        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.assignments.index')->with('status', $msg);
    }

    public function assignClassOfficer(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
        ], [
            'class_id.required' => 'Pilih kelas terlebih dahulu.',
            'student_id.required' => 'Pilih siswa dari kelas tersebut terlebih dahulu.',
        ]);

        $cls = SchoolClass::findOrFail((int) $validated['class_id']);
        $student = Student::where('id', (int) $validated['student_id'])
            ->where('status', 'aktif')
            ->firstOrFail();

        $isMember = $cls->enrollments()
            ->where('student_id', $student->id)
            ->whereNull('left_at')
            ->exists();

        if (!$isMember) {
            $err = "Siswa '{$student->full_name}' tidak terdaftar aktif di kelas {$cls->name}.";
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['student_id' => $err]);
        }

        DB::transaction(function () use ($cls, $student) {
            $pjRoleId = Role::where('name', 'pj_siswa')->value('id');
            $oldOfficers = ClassOfficer::where('class_id', $cls->id)
                ->where('position', 'pj_kelas')
                ->with('student.user')
                ->get();

            ClassOfficer::where('class_id', $cls->id)->where('position', 'pj_kelas')->delete();

            if ($pjRoleId) {
                foreach ($oldOfficers as $old) {
                    if ((int) $old->student_id === (int) $student->id) {
                        continue;
                    }
                    $oldStudent = $old->student;
                    if ($oldStudent && $oldStudent->user) {
                        $stillPjElsewhere = $oldStudent->classOfficers()
                            ->where('position', 'pj_kelas')
                            ->whereHas('schoolClass', fn ($q) => $q->where('is_active', true))
                            ->exists();
                        if (!$stillPjElsewhere) {
                            $oldStudent->user->roles()->detach($pjRoleId);
                        }
                    }
                }
            }

            ClassOfficer::updateOrCreate(
                ['class_id' => $cls->id, 'student_id' => $student->id],
                ['position' => 'pj_kelas']
            );

            $student->loadMissing('user');
            if ($pjRoleId && $student->user) {
                $student->user->roles()->syncWithoutDetaching([
                    $pjRoleId => ['assigned_by' => Auth::id(), 'assigned_at' => now()],
                ]);
            }

            ActivityLog::record('admin.assignment.class_officer', Auth::id(), $cls, [
                'student_id' => $student->id,
                'student_name' => $student->full_name,
            ]);
        });

        $msg = "PJ Siswa Kelas {$cls->name} ditetapkan kepada {$student->full_name} ({$student->nis}). Akun tersebut kini memiliki role PJ Siswa untuk mencatat absensi harian dan mengimpor data siswa kelas {$cls->name}.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.assignments.index')->with('status', $msg);
    }

    public function removeClassOfficer(Request $request, SchoolClass $schoolClass): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($schoolClass) {
            $pjRoleId = Role::where('name', 'pj_siswa')->value('id');
            $officers = ClassOfficer::where('class_id', $schoolClass->id)
                ->where('position', 'pj_kelas')
                ->with('student.user')
                ->get();

            ClassOfficer::where('class_id', $schoolClass->id)
                ->where('position', 'pj_kelas')
                ->delete();

            if ($pjRoleId) {
                foreach ($officers as $officer) {
                    $st = $officer->student;
                    if ($st && $st->user) {
                        $stillPjElsewhere = $st->classOfficers()
                            ->where('position', 'pj_kelas')
                            ->whereHas('schoolClass', fn ($q) => $q->where('is_active', true))
                            ->exists();
                        if (!$stillPjElsewhere) {
                            $st->user->roles()->detach($pjRoleId);
                        }
                    }
                }
            }

            ActivityLog::record('admin.assignment.class_officer_removed', Auth::id(), $schoolClass);
        });

        $msg = "Penugasan PJ Siswa Kelas {$schoolClass->name} telah dicabut.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.assignments.index')->with('status', $msg);
    }

    public function addDutyTeacher(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $teacher = Teacher::findOrFail((int) $validated['teacher_id']);
        $entries = collect($this->getDutyTeacherEntries())
            ->reject(fn ($e) => (int) ($e['teacher_id'] ?? 0) === (int) $teacher->id)
            ->values()
            ->all();

        $entries[] = [
            'teacher_id' => (int) $teacher->id,
            'notes' => trim((string) ($validated['notes'] ?? '')),
            'assigned_at' => now('Asia/Jakarta')->toDateTimeString(),
            'assigned_by' => Auth::id(),
        ];

        $this->saveDutyTeacherEntries($entries);
        ActivityLog::record('admin.assignment.duty_teacher_added', Auth::id(), $teacher, ['notes' => $validated['notes'] ?? '']);

        $msg = "Guru Piket '{$teacher->full_name}' berhasil ditugaskan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.assignments.index')->with('status', $msg);
    }

    public function removeDutyTeacher(Request $request, Teacher $teacher): JsonResponse|RedirectResponse
    {
        $entries = collect($this->getDutyTeacherEntries())
            ->reject(fn ($e) => (int) ($e['teacher_id'] ?? 0) === (int) $teacher->id)
            ->values()
            ->all();

        $this->saveDutyTeacherEntries($entries);
        ActivityLog::record('admin.assignment.duty_teacher_removed', Auth::id(), $teacher);

        $msg = "Penugasan Guru Piket '{$teacher->full_name}' telah dicabut.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.assignments.index')->with('status', $msg);
    }

    private function getDutyTeacherEntries(): array
    {
        $setting = SchoolSetting::where('key', self::DUTY_SETTING_KEY)->first();
        if (!$setting) {
            return [];
        }
        $val = $setting->value;
        if (is_string($val)) {
            $decoded = json_decode($val, true);
            return is_array($decoded) ? $decoded : [];
        }
        return is_array($val) ? $val : [];
    }

    private function saveDutyTeacherEntries(array $entries): void
    {
        SchoolSetting::updateOrCreate(
            ['key' => self::DUTY_SETTING_KEY],
            [
                'value' => $entries,
                'description' => 'Daftar penugasan Guru Piket SMAN Situraja',
                'is_dummy_value' => false,
                'updated_by' => Auth::id(),
            ]
        );
    }
}
