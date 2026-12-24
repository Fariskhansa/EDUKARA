<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminActivityLogController extends Controller
{
    private const CATEGORY_LABELS = [
        'auth' => 'Autentikasi / Login',
        'admin' => 'Administrasi Sistem',
        'pj_siswa' => 'Absensi PJ Siswa',
        'students' => 'Data Siswa',
        'teacher' => 'Portal Guru',
        'violation' => 'Pelanggaran Siswa',
    ];

    private const ACTION_LABELS = [
        'auth.staff_login.success' => 'Login Staf Berhasil',
        'auth.teacher_login.success' => 'Login Guru Berhasil',
        'auth.student_login.success' => 'Login Siswa Berhasil',
        'auth.student_login.failed' => 'Login Siswa Gagal',
        'auth.parent_login.success' => 'Login Orang Tua Berhasil',
        'admin.user.created' => 'Tambah Pengguna',
        'admin.user.updated' => 'Ubah Pengguna',
        'admin.user.deleted' => 'Hapus Pengguna',
        'admin.student.created' => 'Tambah Siswa',
        'admin.student.updated' => 'Ubah Siswa',
        'admin.student.deleted' => 'Hapus Siswa',
        'admin.teacher.created' => 'Tambah Guru',
        'admin.teacher.updated' => 'Ubah Guru',
        'admin.teacher.deleted' => 'Hapus Guru',
        'admin.teachers.excel_imported' => 'Import Excel Guru',
        'admin.guardian.created' => 'Tambah Orang Tua',
        'admin.guardian.updated' => 'Ubah Orang Tua',
        'admin.guardian.deleted' => 'Hapus Orang Tua',
        'admin.class.created' => 'Tambah Kelas',
        'admin.class.updated' => 'Ubah Kelas',
        'admin.class.deleted' => 'Hapus Kelas',
        'admin.assignment.homeroom' => 'Atur Wali Kelas',
        'admin.assignment.class_officer' => 'Tetapkan PJ Siswa',
        'admin.assignment.class_officer_removed' => 'Hapus PJ Siswa',
        'admin.role.permissions_updated' => 'Perbarui Hak Akses Role',
        'pj_siswa.attendance.saved' => 'Simpan Absensi Kelas (PJ)',
        'students.excel_imported' => 'Import Excel Siswa',
    ];

    private const SUBJECT_LABELS = [
        'App\\Models\\User' => 'Pengguna',
        'App\\Models\\Student' => 'Siswa',
        'App\\Models\\Teacher' => 'Guru',
        'App\\Models\\Guardian' => 'Orang Tua',
        'App\\Models\\SchoolClass' => 'Kelas',
        'App\\Models\\AcademicYear' => 'Tahun Ajaran',
        'App\\Models\\Role' => 'Role',
        'App\\Models\\StudentViolation' => 'Pelanggaran',
        'App\\Models\\StudentWarningLetter' => 'Surat Peringatan (SP)',
        'App\\Models\\ViolationCategory' => 'Jenis Pelanggaran',
        'App\\Models\\AttendanceSubmission' => 'Presensi',
    ];

    /**
     * Menampilkan halaman Log Aktivitas (Audit Trail) di Panel Admin.
     */
    public function index(Request $request): View
    {
        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'category' => trim((string) $request->input('category', '')),
            'action' => trim((string) $request->input('action', '')),
            'user_id' => $request->filled('user_id') ? (int) $request->input('user_id') : null,
            'date_from' => trim((string) $request->input('date_from', '')),
            'date_to' => trim((string) $request->input('date_to', '')),
        ];

        if (!array_key_exists($filters['category'], self::CATEGORY_LABELS)) {
            $filters['category'] = '';
        }
        if ($filters['date_from'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'])) {
            $filters['date_from'] = '';
        }
        if ($filters['date_to'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'])) {
            $filters['date_to'] = '';
        }
        if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_to'] < $filters['date_from']) {
            $filters['date_to'] = $filters['date_from'];
        }

        $query = ActivityLog::with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('action', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhere('subject_type', 'like', $term)
                    ->orWhere('properties', 'like', $term)
                    ->orWhereHas('user', function ($uq) use ($term) {
                        $uq->where('name', 'like', $term)
                            ->orWhere('username', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
            });
        }

        if ($filters['category'] !== '') {
            $query->where('action', 'like', $filters['category'] . '.%');
        }

        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $logs = $query->paginate(20)->withQueryString();

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
        $stats = [
            'total' => ActivityLog::count(),
            'today' => ActivityLog::whereDate('created_at', $todayWib)->count(),
            'auth_count' => ActivityLog::where('action', 'like', 'auth.%')->count(),
            'admin_count' => ActivityLog::where('action', 'like', 'admin.%')->count(),
        ];

        $distinctActions = ActivityLog::select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all();

        $actorIds = ActivityLog::whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();

        $actors = empty($actorIds)
            ? collect()
            : User::whereIn('id', $actorIds)->orderBy('name')->get(['id', 'name', 'username']);

        return view('admin.activity-logs', [
            'logs' => $logs,
            'filters' => $filters,
            'stats' => $stats,
            'categories' => self::CATEGORY_LABELS,
            'distinctActions' => $distinctActions,
            'actors' => $actors,
        ]);
    }

    /**
     * Mengubah kode action teknis menjadi label Bahasa Indonesia yang mudah dibaca.
     */
    public static function formatActionLabel(string $action): string
    {
        if (isset(self::ACTION_LABELS[$action])) {
            return self::ACTION_LABELS[$action];
        }

        $clean = str_replace(['.', '_'], ' ', $action);
        return ucwords(trim($clean));
    }

    /**
     * Mengubah nama class model & ID menjadi label objek yang ramah pengguna.
     */
    public static function formatSubjectLabel(?string $subjectType, ?int $subjectId): string
    {
        if (!$subjectType) {
            return '—';
        }

        $label = self::SUBJECT_LABELS[$subjectType] ?? class_basename($subjectType);
        return $subjectId ? "{$label} #{$subjectId}" : $label;
    }

    /**
     * Menentukan class badge berdasarkan kategori action.
     */
    public static function actionBadgeClass(string $action): string
    {
        if (str_contains($action, 'failed') || str_contains($action, 'deleted') || str_contains($action, 'removed')) {
            return 'v-badge--berat';
        }
        if (str_starts_with($action, 'admin.')) {
            return 'v-badge--class';
        }
        if (str_starts_with($action, 'auth.')) {
            return 'v-badge--active';
        }
        return 'v-badge--sedang';
    }
}
