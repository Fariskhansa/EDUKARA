<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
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
}
