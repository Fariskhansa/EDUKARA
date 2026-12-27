<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ClassOfficer;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $roleId = $request->filled('role_id') ? (int) $request->input('role_id') : null;
        $status = $request->input('status');

        $query = User::query()
            ->with(['roles', 'student', 'teacher', 'guardian']);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhereHas('student', fn ($sq) => $sq->where('nis', 'like', $term)->orWhere('full_name', 'like', $term))
                    ->orWhereHas('teacher', fn ($tq) => $tq->where('nip', 'like', $term)->orWhere('full_name', 'like', $term));
            });
        }

        if ($roleId) {
            $query->whereHas('roles', fn ($rq) => $rq->where('roles.id', $roleId));
        }

        if ($status === '1' || $status === '0') {
            $query->where('is_active', $status === '1');
        }

        $users = $query->orderBy('id')->paginate(15)->withQueryString();
        $roles = Role::orderBy('id')->get();

        return view('admin.users', [
            'users' => $users,
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'role_id' => $roleId,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:60', Rule::unique('users', 'username')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'nis' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('students', 'nis')],
            'nip' => ['nullable', 'string', 'max:30', Rule::unique('teachers', 'nip')],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'role_id.required' => 'Role pengguna wajib dipilih.',
            'username.unique' => 'Username sudah digunakan.',
            'email.unique' => 'Email sudah terdaftar.',
            'nis.unique' => 'NIS sudah terdaftar.',
            'nip.unique' => 'NIP sudah terdaftar.',
        ]);

        $role = Role::findOrFail((int) $validated['role_id']);

        if (in_array($role->name, ['siswa', 'pj_siswa'], true) && empty($validated['nis'])) {
            return back()->withInput()->withErrors(['nis' => 'NIS wajib diisi saat membuat akun dengan role Siswa / PJ Siswa.']);
        }
        if (in_array($role->name, ['guru', 'wali_kelas', 'guru_bk', 'wakasek_kurikulum', 'wakasek_kesiswaan', 'kepala_sekolah'], true) && empty($validated['nip'])) {
            return back()->withInput()->withErrors(['nip' => 'NIP wajib diisi saat membuat akun Guru / Wali Kelas / Guru BK / Pimpinan Sekolah.']);
        }

        $user = DB::transaction(function () use ($validated, $role) {
            $isStudentRole = in_array($role->name, ['siswa', 'pj_siswa'], true);
            $rawPassword = null;
            if (!$isStudentRole) {
                $defaultPass = $role->name === 'admin_sistem' ? 'admin123' : 'situraja123';
                $rawPassword = !empty($validated['password']) ? (string) $validated['password'] : $defaultPass;
            }

            $created = User::create([
                'name' => trim($validated['name']),
                'username' => !empty($validated['username']) ? trim($validated['username']) : null,
                'email' => !empty($validated['email']) ? trim($validated['email']) : null,
                'password' => $rawPassword ? Hash::make($rawPassword) : null,
                'is_active' => true,
            ]);

            $created->roles()->attach($role->id, [
                'assigned_by' => Auth::id(),
                'assigned_at' => now(),
            ]);

            if ($role->name === 'pj_siswa') {
                $siswaRoleId = Role::where('name', 'siswa')->value('id');
                if ($siswaRoleId) {
                    $created->roles()->syncWithoutDetaching([
                        $siswaRoleId => ['assigned_by' => Auth::id(), 'assigned_at' => now()],
                    ]);
                }
            }

            if ($isStudentRole) {
                Student::create([
                    'user_id' => $created->id,
                    'nis' => trim((string) $validated['nis']),
                    'full_name' => trim($validated['name']),
                    'gender' => 'L',
                    'status' => 'aktif',
                ]);
            } elseif (in_array($role->name, ['guru', 'wali_kelas', 'guru_bk', 'wakasek_kurikulum', 'wakasek_kesiswaan', 'kepala_sekolah'], true)) {
                Teacher::create([
                    'user_id' => $created->id,
                    'nip' => trim((string) $validated['nip']),
                    'full_name' => trim($validated['name']),
                    'phone' => $validated['phone'] ?? null,
                    'is_active' => true,
                ]);
            } elseif ($role->name === 'orang_tua') {
                Guardian::create([
                    'user_id' => $created->id,
                    'full_name' => trim($validated['name']),
                    'phone' => $validated['phone'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'is_active' => true,
                ]);
            }

            ActivityLog::record('admin.user.created', Auth::id(), $created, [
                'role' => $role->name,
            ]);

            return $created;
        });

        $msg = "Akun pengguna '{$user->name}' berhasil ditambahkan.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg, 'user' => $user->load('roles')], 201);
        }

        return redirect()->route('admin.users.index')->with('status', $msg);
    }

    public function update(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:60', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'username.unique' => 'Username sudah digunakan akun lain.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar pada akun lain.',
            'role_ids.required' => 'Pilih minimal 1 role untuk pengguna.',
            'role_ids.min' => 'Pilih minimal 1 role untuk pengguna.',
        ]);

        $newRoleIds = array_map('intval', $validated['role_ids']);
        $adminRoleId = Role::where('name', 'admin_sistem')->value('id');

        if ((int) $user->id === (int) Auth::id() && $adminRoleId && !in_array((int) $adminRoleId, $newRoleIds, true)) {
            $err = 'Anda tidak dapat mencabut role Administrator Sistem dari akun Anda sendiri.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['role_ids' => $err]);
        }

        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $user->is_active;
        if ((int) $user->id === (int) Auth::id() && !$isActive) {
            $err = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['is_active' => $err]);
        }

        DB::transaction(function () use ($user, $validated, $newRoleIds, $isActive) {
            $user->update([
                'name' => trim($validated['name']),
                'username' => !empty($validated['username']) ? trim($validated['username']) : null,
                'email' => !empty($validated['email']) ? trim($validated['email']) : null,
                'is_active' => $isActive,
            ]);

            $syncPayload = [];
            foreach ($newRoleIds as $rid) {
                $syncPayload[$rid] = ['assigned_by' => Auth::id(), 'assigned_at' => now()];
            }
            $user->roles()->sync($syncPayload);
            $user->unsetRelation('roles');

            // Sinkronisasi pencabutan role pj_siswa dengan tabel class_officers agar tidak terpasang ulang otomatis
            $pjRoleId = Role::where('name', 'pj_siswa')->value('id');
            if ($pjRoleId && $user->student && !in_array((int) $pjRoleId, $newRoleIds, true)) {
                ClassOfficer::where('student_id', $user->student->id)
                    ->where('position', 'pj_kelas')
                    ->delete();
            }

            // Sinkronisasi pencabutan role wali_kelas dengan penugasan homeroom_teacher_id pada kelas aktif
            $waliRoleId = Role::where('name', 'wali_kelas')->value('id');
            if ($waliRoleId && $user->teacher && !in_array((int) $waliRoleId, $newRoleIds, true)) {
                SchoolClass::where('homeroom_teacher_id', $user->teacher->id)
                    ->where('is_active', true)
                    ->update(['homeroom_teacher_id' => null]);
            }

            if ($user->teacher) {
                $user->teacher->update(['full_name' => $user->name, 'is_active' => $isActive]);
            }
            if ($user->guardian) {
                $user->guardian->update(['full_name' => $user->name, 'email' => $user->email, 'is_active' => $isActive]);
            }
            if ($user->student) {
                $user->student->update(['full_name' => $user->name]);
            }

            ActivityLog::record('admin.user.updated', Auth::id(), $user, ['roles' => $newRoleIds, 'is_active' => $isActive]);
        });

        $msg = "Data pengguna '{$user->name}' berhasil diperbarui.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg]);
        }

        $returnUrl = trim((string) $request->input('_return_url', ''));
        $baseUsersUrl = url('/admin/pengguna');
        $isSafeReturn = $returnUrl !== ''
            && (str_starts_with($returnUrl, $baseUsersUrl) || str_starts_with($returnUrl, '/admin/pengguna'));

        return $isSafeReturn
            ? redirect()->to($returnUrl)->with('status', $msg)
            : redirect()->route('admin.users.index')->with('status', $msg);
    }

    public function toggleStatus(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ((int) $user->id === (int) Auth::id()) {
            $err = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['user' => $err]);
        }

        $newState = !$user->is_active;
        DB::transaction(function () use ($user, $newState) {
            $user->update(['is_active' => $newState]);
            if ($user->teacher) {
                $user->teacher->update(['is_active' => $newState]);
            }
            if ($user->guardian) {
                $user->guardian->update(['is_active' => $newState]);
            }
            ActivityLog::record('admin.user.toggled', Auth::id(), $user, ['is_active' => $newState]);
        });

        $label = $newState ? 'diaktifkan' : 'dinonaktifkan';
        $msg = "Akun '{$user->name}' berhasil {$label}.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'is_active' => $newState])
            : redirect()->route('admin.users.index')->with('status', $msg);
    }

    public function resetCredentials(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($user->hasRole(['siswa', 'pj_siswa']) && !$user->hasRole(['guru', 'wali_kelas', 'guru_bk', 'admin_sistem', 'wakasek_kurikulum', 'wakasek_kesiswaan', 'kepala_sekolah'])) {
            $user->update(['password' => null]);
            ActivityLog::record('admin.user.reset_credentials', Auth::id(), $user, ['method' => 'nis_only']);
            $msg = "Kredensial siswa '{$user->name}' disinkronkan (login menggunakan NIS tanpa password).";
        } else {
            $defaultPass = $user->hasRole('admin_sistem') ? 'admin123' : 'situraja123';
            $user->update(['password' => Hash::make($defaultPass)]);
            ActivityLog::record('admin.user.reset_credentials', Auth::id(), $user, ['method' => 'default_password']);
            $msg = "Password akun '{$user->name}' berhasil direset ke kredensial standar ({$defaultPass}).";
        }

        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.users.index')->with('status', $msg);
    }

    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ((int) $user->id === (int) Auth::id()) {
            $err = 'Anda tidak dapat menghapus akun Anda sendiri.';
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['user' => $err]);
        }

        $hasHistory = false;
        if ($user->student && ($user->student->submissions()->exists() || $user->student->violations()->exists() || $user->student->warningLetters()->exists())) {
            $hasHistory = true;
        }
        if ($user->teacher && ($user->teacher->homeroomClasses()->exists() || StudentViolation::where('reported_by', $user->id)->exists())) {
            $hasHistory = true;
        }

        if ($hasHistory) {
            $err = "Akun '{$user->name}' memiliki data historis presensi/pelanggaran/kelas sehingga tidak dapat dihapus. Gunakan tombol Nonaktifkan.";
            return $request->expectsJson()
                ? response()->json(['message' => $err], 422)
                : back()->withErrors(['user' => $err]);
        }

        $name = $user->name;
        DB::transaction(function () use ($user) {
            ActivityLog::record('admin.user.deleted', Auth::id(), $user, ['name' => $user->name]);

            if ($user->guardian) {
                $user->guardian->students()->detach();
                $user->guardian->delete();
            }
            if ($user->student) {
                $user->student->guardians()->detach();
                $user->student->enrollments()->delete();
                $user->student->delete();
            }
            if ($user->teacher) {
                $user->teacher->delete();
            }

            $user->roles()->detach();
            $user->delete();
        });

        $msg = "Akun pengguna '{$name}' berhasil dihapus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.users.index')->with('status', $msg);
    }
}
