<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * Menampilkan Dashboard Administrasi Sistem EDUKARA berdasarkan data aktual database.
     */
    public function index(): View
    {
        $stats = [
            'total_users' => User::count(),
            'total_students' => Student::count(),
            'total_teachers' => Teacher::count(),
            'total_guardians' => Guardian::count(),
            'total_classes' => SchoolClass::where('is_active', true)->count(),
            'active_accounts' => User::where('is_active', true)->count(),
            'inactive_accounts' => User::where('is_active', false)->count(),
        ];

        $activeAcademicYear = AcademicYear::where('is_active', true)->first();

        $roleDistribution = Role::withCount('users')
            ->orderByDesc('users_count')
            ->get();

        $recentActivities = ActivityLog::with('user')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('admin.dashboard', [
            'stats' => $stats,
            'activeAcademicYear' => $activeAcademicYear,
            'roleDistribution' => $roleDistribution,
            'recentActivities' => $recentActivities,
        ]);
    }
}
