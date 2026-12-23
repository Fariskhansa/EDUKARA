<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherProfileController extends Controller
{
    public function index(): View
    {
        $user = Auth::user()->load('roles');
        $teacher = $user->teacher->load(['homeroomClasses' => fn ($q) => $q->where('is_active', true)->with('academicYear')]);
        $canViewViolation = $user->hasPermission('violation.view');

        return view('teacher.profile', [
            'user' => $user,
            'teacher' => $teacher,
            'canViewViolation' => $canViewViolation,
            'totalViolationsBadge' => $canViewViolation ? StudentViolation::where('status', 'recorded')->count() : 0,
            'activeWarningsBadge' => StudentWarningLetter::where('status', 'active')->count(),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $teacher = $user->teacher;

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'full_name.required' => 'Nama lengkap guru wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email tersebut sudah digunakan akun lain.',
            'photo.image' => 'File foto profil harus berupa gambar.',
            'photo.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto profil maksimal 2 MB.',
        ]);

        $newPhotoPath = $teacher->photo_path;

        if ($request->boolean('remove_photo')) {
            $this->deletePhotoFile($teacher->photo_path);
            $newPhotoPath = null;
        }

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $uploadDir = public_path('uploads/teachers');
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }

            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = 'teacher_' . $teacher->id . '_' . time() . '_' . Str::random(6) . '.' . $ext;
            $file->move($uploadDir, $filename);

            if ($teacher->photo_path !== null) {
                $this->deletePhotoFile($teacher->photo_path);
            }

            $newPhotoPath = 'uploads/teachers/' . $filename;
        }

        $cleanName = trim((string) $validated['full_name']);
        $cleanEmail = !empty($validated['email']) ? trim((string) $validated['email']) : null;
        $cleanPhone = isset($validated['phone']) && trim((string) $validated['phone']) !== ''
            ? trim((string) $validated['phone'])
            : null;

        DB::transaction(function () use ($teacher, $user, $cleanName, $cleanEmail, $cleanPhone, $newPhotoPath) {
            $teacher->update([
                'full_name' => $cleanName,
                'phone' => $cleanPhone,
                'photo_path' => $newPhotoPath,
            ]);

            $user->update([
                'name' => $cleanName,
                'email' => $cleanEmail,
            ]);

            ActivityLog::record('teacher.profile.updated', $user->id, $teacher, [
                'full_name' => $cleanName,
                'has_photo' => $newPhotoPath !== null,
            ]);
        });

        $msg = 'Profil guru berhasil diperbarui.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'teacher' => $teacher->fresh(),
            ], 200);
        }

        return redirect()->route('teacher.profile.index')->with('status', $msg);
    }

    public function updatePassword(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6', 'max:100', 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'new_password.required' => 'Password baru wajib diisi.',
            'new_password.min' => 'Password baru minimal 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        if (!Hash::check($validated['current_password'], (string) $user->password)) {
            $err = 'Password saat ini tidak sesuai.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->withErrors(['current_password' => $err]);
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        ActivityLog::record('teacher.profile.password_updated', $user->id, $user);

        $msg = 'Password akun berhasil diperbarui.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg], 200)
            : redirect()->route('teacher.profile.index')->with('status', $msg);
    }

    private function deletePhotoFile(?string $relativePath): void
    {
        if (empty($relativePath) || !str_starts_with($relativePath, 'uploads/teachers/')) {
            return;
        }

        $fullPath = public_path($relativePath);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
