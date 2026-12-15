<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminAssignmentController extends Controller
{
    private const DUTY_SETTING_KEY = 'assignments.duty_teachers';

    public function index(): View
    {
        $classes = SchoolClass::query()
            ->where('is_active', true)
            ->with(['homeroomTeacher', 'academicYear'])
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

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
