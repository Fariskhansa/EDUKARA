<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\SchoolSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSettingController extends Controller
{
    public function index(): View
    {
        $settings = SchoolSetting::whereIn('key', ['school.name', 'school.address', 'school.logo_path'])
            ->get()
            ->keyBy('key');

        $schoolName = $this->unwrapSetting($settings->get('school.name')?->value, 'SMA Negeri Situraja');
        $schoolAddress = $this->unwrapSetting($settings->get('school.address')?->value, 'Jl. Kaum No. 14 Situraja, Sumedang 45371, Jawa Barat');
        $schoolLogo = $this->unwrapSetting($settings->get('school.logo_path')?->value, 'assets/images/logo-sma-situraja.png');

        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('starts_on')->get();

        return view('admin.settings', [
            'schoolName' => $schoolName,
            'schoolAddress' => $schoolAddress,
            'schoolLogo' => $schoolLogo,
            'academicYears' => $academicYears,
            'adminUser' => Auth::user(),
        ]);
    }

    public function updateSchool(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_name' => ['required', 'string', 'max:150'],
            'school_address' => ['required', 'string', 'max:500'],
            'active_academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'school_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        DB::transaction(function () use ($request, $validated) {
            SchoolSetting::updateOrCreate(
                ['key' => 'school.name'],
                ['value' => trim($validated['school_name']), 'description' => 'Nama resmi sekolah', 'updated_by' => Auth::id()]
            );

            SchoolSetting::updateOrCreate(
                ['key' => 'school.address'],
                ['value' => trim($validated['school_address']), 'description' => 'Alamat resmi sekolah', 'updated_by' => Auth::id()]
            );

            if ($request->hasFile('school_logo')) {
                $file = $request->file('school_logo');
                $filename = 'logo-school-' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('assets/images'), $filename);
                SchoolSetting::updateOrCreate(
                    ['key' => 'school.logo_path'],
                    ['value' => 'assets/images/' . $filename, 'description' => 'Path logo sekolah', 'updated_by' => Auth::id()]
                );
            }

            if (!empty($validated['active_academic_year_id'])) {
                AcademicYear::query()->update(['is_active' => false]);
                AcademicYear::where('id', (int) $validated['active_academic_year_id'])->update(['is_active' => true]);
            }

            ActivityLog::record('admin.settings.school_updated', Auth::id(), null, ['school_name' => $validated['school_name']]);
        });

        return redirect()->route('admin.settings.index')->with('status', 'Pengaturan informasi sekolah dan tahun ajaran aktif berhasil disimpan.');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:60', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'new_password' => ['nullable', 'string', 'min:6', 'confirmed'],
        ]);

        $payload = [
            'name' => trim($validated['name']),
            'username' => trim($validated['username']),
            'email' => !empty($validated['email']) ? trim($validated['email']) : null,
        ];

        if (!empty($validated['new_password'])) {
            $payload['password'] = Hash::make($validated['new_password']);
        }

        $user->update($payload);
        ActivityLog::record('admin.settings.profile_updated', $user->id, $user);

        return redirect()->route('admin.settings.index')->with('status', 'Profil akun Administrator berhasil diperbarui.');
    }

    private function unwrapSetting(mixed $val, string $default): string
    {
        if (is_string($val) && trim($val, '" ') !== '') {
            return trim($val, '"');
        }
        return $default;
    }
}
