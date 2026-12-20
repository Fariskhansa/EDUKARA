<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminGuardianController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $query = Guardian::query()->with(['user', 'students']);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhereHas('students', fn ($sq) => $sq->where('full_name', 'like', $term)->orWhere('nis', 'like', $term));
            });
        }

        $guardians = $query->orderBy('full_name')->paginate(15)->withQueryString();
        $students = Student::where('status', 'aktif')->orderBy('full_name')->get(['id', 'nis', 'full_name']);

        return view('admin.guardians', [
            'guardians' => $guardians,
            'students' => $students,
            'search' => $search,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'relationship' => ['nullable', 'in:ayah,ibu,wali,lainnya'],
        ], [
            'full_name.required' => 'Nama lengkap orang tua wajib diisi.',
            'email.unique' => 'Email sudah terdaftar pada akun pengguna lain.',
        ]);

        $guardian = DB::transaction(function () use ($validated) {
            $roleId = Role::where('name', 'orang_tua')->value('id');
            $username = 'ortu' . (User::max('id') + 1);

            $user = User::create([
                'name' => trim($validated['full_name']),
                'username' => $username,
                'email' => !empty($validated['email']) ? trim($validated['email']) : null,
                'password' => Hash::make('situraja123'),
                'is_active' => true,
            ]);

            if ($roleId) {
                $user->roles()->attach($roleId, ['assigned_by' => Auth::id(), 'assigned_at' => now()]);
            }

            $created = Guardian::create([
                'user_id' => $user->id,
                'full_name' => trim($validated['full_name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'is_active' => true,
            ]);

            if (!empty($validated['student_id'])) {
                $created->students()->syncWithoutDetaching([
                    (int) $validated['student_id'] => [
                        'relationship' => $validated['relationship'] ?? 'wali',
                        'is_primary_contact' => true,
                        'verification_status' => 'verified',
                        'verified_by' => Auth::id(),
                        'verified_at' => now(),
                    ],
                ]);
            }

            ActivityLog::record('admin.guardian.created', Auth::id(), $created, ['user_id' => $user->id]);

            return $created;
        });

        $msg = "Data orang tua '{$guardian->full_name}' berhasil ditambahkan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'guardian' => $guardian->load('students')], 201)
            : redirect()->route('admin.guardians.index')->with('status', $msg);
    }

    public function update(Request $request, Guardian $guardian): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($guardian->user_id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $guardian->is_active;

        DB::transaction(function () use ($guardian, $validated, $isActive) {
            $guardian->update([
                'full_name' => trim($validated['full_name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'is_active' => $isActive,
            ]);

            if ($guardian->user) {
                $guardian->user->update([
                    'name' => $guardian->full_name,
                    'email' => $guardian->email,
                    'is_active' => $isActive,
                ]);
            }

            ActivityLog::record('admin.guardian.updated', Auth::id(), $guardian);
        });

        $msg = "Data orang tua '{$guardian->full_name}' berhasil diperbarui.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.guardians.index')->with('status', $msg);
    }

    public function attachStudent(Request $request, Guardian $guardian): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'relationship' => ['required', 'in:ayah,ibu,wali,lainnya'],
            'is_primary_contact' => ['nullable', 'boolean'],
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);

        $guardian->students()->syncWithoutDetaching([
            $student->id => [
                'relationship' => $validated['relationship'],
                'is_primary_contact' => (bool) ($validated['is_primary_contact'] ?? false),
                'verification_status' => 'verified',
                'verified_by' => Auth::id(),
                'verified_at' => now(),
            ],
        ]);

        ActivityLog::record('admin.guardian.attached_student', Auth::id(), $guardian, [
            'student_id' => $student->id,
            'relationship' => $validated['relationship'],
        ]);

        $msg = "Hubungan orang tua '{$guardian->full_name}' dengan siswa '{$student->full_name}' berhasil disimpan.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.guardians.index')->with('status', $msg);
    }

    public function detachStudent(Request $request, Guardian $guardian, Student $student): JsonResponse|RedirectResponse
    {
        $guardian->students()->detach($student->id);

        ActivityLog::record('admin.guardian.detached_student', Auth::id(), $guardian, [
            'student_id' => $student->id,
        ]);

        $msg = "Hubungan '{$guardian->full_name}' dengan siswa '{$student->full_name}' telah diputus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.guardians.index')->with('status', $msg);
    }

    public function destroy(Request $request, Guardian $guardian): JsonResponse|RedirectResponse
    {
        $name = $guardian->full_name;

        DB::transaction(function () use ($guardian, $name) {
            $user = $guardian->user;
            $guardian->students()->detach();

            ActivityLog::record('admin.guardian.deleted', Auth::id(), $guardian, [
                'name' => $name,
                'user_id' => $guardian->user_id,
            ]);

            $guardian->delete();

            if ($user) {
                $hasOtherRoleOrProfile = $user->student !== null
                    || $user->teacher !== null
                    || $user->hasRole(['admin_sistem', 'guru', 'wakasek_kesiswaan', 'wakasek_kurikulum', 'kepala_sekolah', 'siswa']);

                if (!$hasOtherRoleOrProfile && (int) $user->id !== (int) Auth::id()) {
                    $user->roles()->detach();
                    $user->delete();
                } else {
                    $ortuRoleId = Role::where('name', 'orang_tua')->value('id');
                    if ($ortuRoleId) {
                        $user->roles()->detach($ortuRoleId);
                    }
                }
            }
        });

        $msg = "Data orang tua '{$name}' berhasil dihapus.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.guardians.index')->with('status', $msg);
    }
}
