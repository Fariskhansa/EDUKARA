<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\SchoolSetting;
use App\Models\StudentViolation;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminTeacherController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $query = Teacher::query()->with(['user.roles', 'homeroomClasses']);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                    ->orWhere('nip', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhereHas('user', fn ($uq) => $uq->where('email', 'like', $term));
            });
        }

        $teachers = $query->orderBy('full_name')->paginate(15)->withQueryString();

        return view('admin.teachers', [
            'teachers' => $teachers,
            'search' => $search,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', Rule::unique('teachers', 'nip')],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ], [
            'nip.required' => 'NIP guru wajib diisi.',
            'nip.unique' => 'NIP guru sudah terdaftar.',
            'full_name.required' => 'Nama lengkap guru wajib diisi.',
        ]);

        $teacher = DB::transaction(function () use ($validated) {
            $username = 'guru_' . preg_replace('/[^0-9]/', '', (string) $validated['nip']);
            if (User::where('username', $username)->exists()) {
                $username .= '_' . (User::max('id') + 1);
            }

            $user = User::create([
                'name' => trim($validated['full_name']),
                'username' => substr($username, 0, 60),
                'email' => !empty($validated['email']) ? trim($validated['email']) : null,
                'password' => Hash::make(!empty($validated['password']) ? $validated['password'] : 'situraja123'),
                'is_active' => true,
            ]);

            $guruRoleId = Role::where('name', 'guru')->value('id');
            if ($guruRoleId) {
                $user->roles()->attach($guruRoleId, ['assigned_by' => Auth::id(), 'assigned_at' => now()]);
            }

            $created = Teacher::create([
                'user_id' => $user->id,
                'nip' => trim($validated['nip']),
                'full_name' => trim($validated['full_name']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => true,
            ]);

            ActivityLog::record('admin.teacher.created', Auth::id(), $created, ['nip' => $created->nip]);

            return $created;
        });

        $msg = "Data guru '{$teacher->full_name}' (NIP: {$teacher->nip}) berhasil ditambahkan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'teacher' => $teacher], 201)
            : redirect()->route('admin.teachers.index')->with('status', $msg);
    }

    public function update(Request $request, Teacher $teacher): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', Rule::unique('teachers', 'nip')->ignore($teacher->id)],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($teacher->user_id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $teacher->is_active;

        DB::transaction(function () use ($teacher, $validated, $isActive) {
            $teacher->update([
                'nip' => trim($validated['nip']),
                'full_name' => trim($validated['full_name']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => $isActive,
            ]);

            if ($teacher->user) {
                $teacher->user->update([
                    'name' => $teacher->full_name,
                    'email' => !empty($validated['email']) ? trim($validated['email']) : null,
                    'is_active' => $isActive,
                ]);
            }

            ActivityLog::record('admin.teacher.updated', Auth::id(), $teacher, ['is_active' => $isActive]);
        });

        $msg = "Data guru '{$teacher->full_name}' berhasil diperbarui.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.teachers.index')->with('status', $msg);
    }

    public function downloadTemplate(TeacherExcelImportService $importService): Response
    {
        $binary = $importService->generateTemplateXlsx();
        $filename = 'Template_Import_Guru.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function importExcel(Request $request, TeacherExcelImportService $importService): JsonResponse|RedirectResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ], [
            'excel_file.required' => 'Silakan pilih file Excel (.xlsx) atau CSV terlebih dahulu.',
            'excel_file.mimes' => 'Format file harus .xlsx atau .csv.',
            'excel_file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $result = $importService->importTeachers(
                $request->file('excel_file'),
                (int) Auth::id()
            );
        } catch (\Throwable $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withErrors(['excel_file' => $e->getMessage()]);
        }

        $msg = "Import data guru selesai: {$result['created']} guru baru ditambahkan, {$result['updated']} data guru diperbarui"
            . ($result['failed'] > 0 ? ", {$result['failed']} catatan/baris dilewati." : '.');

        if ($request->expectsJson()) {
            return response()->json(['message' => $msg, 'summary' => $result], 200);
        }

        return redirect()
            ->route('admin.teachers.index')
            ->with('status', $msg)
            ->with('import_warnings', $result['errors']);
    }

    public function destroy(Request $request, Teacher $teacher): JsonResponse|RedirectResponse
    {
        if ((int) $teacher->user_id === (int) Auth::id()) {
            $err = 'Anda tidak dapat menghapus data guru milik akun Anda sendiri.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['teacher' => $err]);
        }

        $isHomeroom = $teacher->homeroomClasses()->exists();
        $hasReportedViolations = $teacher->user_id
            ? StudentViolation::where('reported_by', $teacher->user_id)->exists()
            : false;

        if ($isHomeroom || $hasReportedViolations) {
            $err = "Data guru '{$teacher->full_name}' masih terhubung dengan kelas wali atau riwayat pencatatan pelanggaran sehingga tidak dapat dihapus. Gunakan tombol Edit untuk menonaktifkan akun.";
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['teacher' => $err]);
        }

        $name = $teacher->full_name;
        DB::transaction(function () use ($teacher, $name) {
            $user = $teacher->user;

            // Bersihkan dari daftar Guru Piket bila terdaftar
            $dutyIds = SchoolSetting::get('assignments.duty_teachers', []);
            if (is_string($dutyIds)) {
                $dutyIds = json_decode($dutyIds, true) ?: [];
            }
            if (is_array($dutyIds) && in_array($teacher->id, array_map('intval', $dutyIds), true)) {
                $filtered = array_values(array_filter(array_map('intval', $dutyIds), fn ($id) => $id !== (int) $teacher->id));
                SchoolSetting::set('assignments.duty_teachers', $filtered, Auth::id(), 'Daftar ID guru yang bertugas sebagai Guru Piket');
            }

            ActivityLog::record('admin.teacher.deleted', Auth::id(), $teacher, [
                'nip' => $teacher->nip,
                'name' => $name,
                'user_id' => $teacher->user_id,
            ]);

            $teacher->delete();

            if ($user) {
                $hasOtherRoleOrProfile = $user->student !== null
                    || $user->guardian !== null
                    || $user->hasRole(['admin_sistem', 'orang_tua', 'siswa']);

                if (!$hasOtherRoleOrProfile && (int) $user->id !== (int) Auth::id()) {
                    $user->roles()->detach();
                    $user->delete();
                } else {
                    $guruRoleId = Role::where('name', 'guru')->value('id');
                    if ($guruRoleId) {
                        $user->roles()->detach($guruRoleId);
                    }
                }
            }
        });

        $msg = "Data guru '{$name}' berhasil dihapus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.teachers.index')->with('status', $msg);
    }
}
