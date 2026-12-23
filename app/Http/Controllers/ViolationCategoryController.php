<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ViolationCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ViolationCategoryController extends Controller
{
    /**
     * Menampilkan daftar jenis pelanggaran beserta jumlah penggunaannya.
     */
    public function index(): View
    {
        $categories = ViolationCategory::query()
            ->withCount([
                'violations as recorded_violations_count' => fn ($q) => $q->where('status', 'recorded'),
                'violations as total_usage_count',
            ])
            ->orderBy('default_points')
            ->orderBy('name')
            ->get();

        return view('violations.categories', [
            'categories' => $categories,
        ]);
    }

    /**
     * Menambahkan jenis pelanggaran baru ke master data.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('violation_categories', 'name')],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('violation_categories', 'code')],
            'severity' => ['nullable', 'in:ringan,sedang,berat'],
        ], [
            'name.required' => 'Nama pelanggaran wajib diisi.',
            'name.unique' => 'Nama jenis pelanggaran sudah terdaftar dan tidak boleh duplikat.',
            'default_points.required' => 'Bobot poin wajib diisi.',
            'default_points.integer' => 'Bobot poin harus berupa bilangan bulat.',
            'default_points.min' => 'Bobot poin tidak boleh negatif.',
            'code.unique' => 'Kode jenis pelanggaran sudah digunakan.',
        ]);

        $points = (int) $validated['default_points'];
        $name = trim((string) $validated['name']);
        $code = !empty($validated['code'])
            ? Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $validated['code']))
            : $this->generateUniqueCode($name);

        $severity = $validated['severity'] ?? $this->inferSeverity($points);

        $category = DB::transaction(function () use ($name, $validated, $points, $code, $severity) {
            $created = ViolationCategory::create([
                'code' => $code,
                'name' => $name,
                'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
                'default_points' => $points,
                'severity' => $severity,
                'is_active' => true,
            ]);

            ActivityLog::record('violation_category.created', Auth::id(), $created, [
                'code' => $created->code,
                'name' => $created->name,
                'default_points' => $created->default_points,
            ]);

            return $created;
        });

        $message = "Jenis pelanggaran '{$category->name}' ({$category->default_points} poin) berhasil ditambahkan.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'category' => $category,
            ], 201);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'jenis'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violation-categories.index')
            ->with('status', $message);
    }

    /**
     * Memperbarui nama, deskripsi, atau bobot poin jenis pelanggaran.
     * Catatan histori pelanggaran lama tetap mempertahankan snapshot poinnya masing-masing.
     */
    public function update(Request $request, ViolationCategory $category): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('violation_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('violation_categories', 'code')->ignore($category->id)],
            'severity' => ['nullable', 'in:ringan,sedang,berat'],
        ], [
            'name.required' => 'Nama pelanggaran wajib diisi.',
            'name.unique' => 'Nama jenis pelanggaran sudah digunakan oleh jenis lain.',
            'default_points.required' => 'Bobot poin wajib diisi.',
            'default_points.integer' => 'Bobot poin harus berupa bilangan bulat.',
            'default_points.min' => 'Bobot poin tidak boleh negatif.',
            'code.unique' => 'Kode jenis pelanggaran sudah digunakan.',
        ]);

        $points = (int) $validated['default_points'];

        DB::transaction(function () use ($category, $validated, $points) {
            $category->update([
                'code' => !empty($validated['code'])
                    ? Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $validated['code']))
                    : $category->code,
                'name' => trim((string) $validated['name']),
                'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
                'default_points' => $points,
                'severity' => $validated['severity'] ?? $this->inferSeverity($points),
            ]);

            ActivityLog::record('violation_category.updated', Auth::id(), $category, [
                'name' => $category->name,
                'default_points' => $category->default_points,
            ]);
        });

        $message = "Jenis pelanggaran '{$category->name}' berhasil diperbarui.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'category' => $category->fresh(),
            ]);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'jenis'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violation-categories.index')
            ->with('status', $message);
    }

    /**
     * Mengaktifkan atau menonaktifkan jenis pelanggaran secara aman tanpa menghapus histori.
     */
    public function toggleActive(Request $request, ViolationCategory $category): JsonResponse|RedirectResponse
    {
        $category->update([
            'is_active' => !$category->is_active,
        ]);

        ActivityLog::record('violation_category.toggled', Auth::id(), $category, [
            'is_active' => $category->is_active,
        ]);

        $stateLabel = $category->is_active ? 'diaktifkan kembali' : 'dinonaktifkan';
        $message = "Jenis pelanggaran '{$category->name}' berhasil {$stateLabel}.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'category' => $category,
            ]);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'jenis'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violation-categories.index')
            ->with('status', $message);
    }

    /**
     * Menghapus jenis pelanggaran hanya jika belum pernah digunakan dalam catatan pelanggaran.
     */
    public function destroy(Request $request, ViolationCategory $category): JsonResponse|RedirectResponse
    {
        if ($category->violations()->exists()) {
            $errorMsg = "Jenis pelanggaran '{$category->name}' sudah digunakan dalam catatan pelanggaran sehingga tidak dapat dihapus. Gunakan tombol Nonaktifkan untuk menjaga histori poin siswa.";

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $errorMsg,
                ], 422);
            }

            if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
                return redirect()
                    ->route('teacher.violations', ['v_tab' => 'jenis'])
                    ->withErrors(['category' => $errorMsg]);
            }

            return redirect()
                ->route('violation-categories.index')
                ->withErrors(['category' => $errorMsg]);
        }

        $name = $category->name;
        DB::transaction(function () use ($category) {
            ActivityLog::record('violation_category.deleted', Auth::id(), $category, [
                'code' => $category->code,
                'name' => $category->name,
            ]);
            $category->delete();
        });

        $message = "Jenis pelanggaran '{$name}' berhasil dihapus.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ]);
        }

        if (in_array($request->input('redirect_to'), ['teacher.violations', 'teacher.dashboard'], true)) {
            return redirect()
                ->route('teacher.violations', ['v_tab' => 'jenis'])
                ->with('status', $message);
        }

        return redirect()
            ->route('violation-categories.index')
            ->with('status', $message);
    }

    private function inferSeverity(int $points): string
    {
        if ($points <= 10) {
            return 'ringan';
        }
        if ($points <= 35) {
            return 'sedang';
        }
        return 'berat';
    }

    private function generateUniqueCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';
        foreach ($words as $word) {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $word);
            if ($clean !== '') {
                $initials .= Str::upper(substr($clean, 0, 1));
            }
        }

        $base = substr($initials !== '' ? $initials : 'JPL', 0, 6);
        if (strlen($base) < 2) {
            $base = Str::upper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'JPL', 0, 4));
        }

        $candidate = $base;
        $counter = 1;
        while (ViolationCategory::where('code', $candidate)->exists()) {
            $candidate = substr($base, 0, 16) . $counter;
            $counter++;
        }

        return $candidate;
    }
}
