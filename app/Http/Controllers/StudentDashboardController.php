<?php

namespace App\Http\Controllers;

use App\Models\AttendancePeriod;
use App\Models\AttendanceSession;
use App\Models\AttendanceSubmission;
use App\Models\ClassQrCode;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StudentDashboardController extends Controller
{
    public const SCHOOL_NAME = 'SMAN SITURAJA';
    public const SCHOOL_STREET = 'JL. KAUM NO. 14 SITURAJA';
    public const SCHOOL_ADDRESS = 'JL. KAUM NO. 14 SITURAJA - SUMEDANG 45371, Situraja, Kec. Situraja, Kab. Sumedang, Jawa Barat, 45371';
    public const DEFAULT_LAT = -6.8640;
    public const DEFAULT_LNG = 108.0325;
    public const DEFAULT_RADIUS_M = 150.0;
    public const LATE_CUTOFF_TIME = '06:30:00';
    public const TEST_MODE_NEARBY_LOCATION = false;

    /**
     * Menampilkan Action-First Dashboard Siswa.
     *
     * Memprioritaskan status absensi hari ini dan tindakan utama siswa,
     * dengan statistik serta profil sebagai informasi pendukung sekunder.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $student = $user->student;

        // Ambil kelas aktif siswa pada tahun ajaran berjalan
        $currentClass = $student->currentClass();

        // Ambil nama depan untuk sapaan akrab & ramah
        $nameParts = explode(' ', trim($student->full_name));
        $firstName = $nameParts[0] ?? $student->full_name;

        // Cek status kehadiran hari ini (zona waktu WIB)
        $now = now()->timezone('Asia/Jakarta');
        $today = $now->toDateString();
        $todaySubmission = $student->submissions()
            ->whereDate('submitted_at', $today)
            ->latest('submitted_at')
            ->first();

        // Format tanggal hari ini dalam Bahasa Indonesia ringkas (Contoh: "Selasa, 17 Nov 2026")
        $currentDateFormatted = $now->locale('id')->translatedFormat('l, d M Y');
        $academicYearShort = 'TA ' . ($currentClass?->academicYear?->name ?? '2026/2027');
        // Jika format academic year mengandung kata "Tahun Ajaran" atau semester, sederhanakan jadi "TA 2026/2027"
        $academicYearShort = preg_replace('/^(Tahun Ajaran|TA)\s*/i', 'TA ', $academicYearShort);
        // Ambil bagian tahun ajaran saja misal TA 2026/2027
        if (preg_replace('/^(TA\s*\d{4}\/\d{4}).*$/i', '$1', $academicYearShort, -1, $matched)) {
            if ($matched) {
                $academicYearShort = preg_replace('/^(TA\s*\d{4}\/\d{4}).*$/i', '$1', $academicYearShort);
            }
        }

        // Data riil kedisiplinan & absensi dari database
        $violationsCount = $student->violations()->where('status', 'recorded')->count();
        $totalViolationPoints = (int) $student->violations()->where('status', 'recorded')->sum('points');
        $recentViolations = $student->violations()
            ->with('category')
            ->where('status', 'recorded')
            ->latest('occurred_at')
            ->take(5)
            ->get();

        $attendanceCount = $student->submissions()->count();
        $recentAttendance = $student->submissions()
            ->latest('submitted_at')
            ->take(5)
            ->get();

        // Sapaan waktu
        $hour = (int) $now->format('H');
        if ($hour >= 5 && $hour < 11) {
            $greetingTime = 'Selamat Pagi';
        } elseif ($hour >= 11 && $hour < 15) {
            $greetingTime = 'Selamat Siang';
        } elseif ($hour >= 15 && $hour < 18) {
            $greetingTime = 'Selamat Sore';
        } else {
            $greetingTime = 'Selamat Malam';
        }

        $schoolGps = $this->getSchoolGpsConfig();
        $schoolProfile = SchoolSetting::schoolProfile();

        return view('student.dashboard', [
            'student' => $student,
            'user' => $user,
            'firstName' => $firstName,
            'currentClass' => $currentClass,
            'todaySubmission' => $todaySubmission,
            'currentDateFormatted' => $currentDateFormatted,
            'academicYearShort' => $academicYearShort,
            'violationsCount' => $violationsCount,
            'totalViolationPoints' => $totalViolationPoints,
            'recentViolations' => $recentViolations,
            'attendanceCount' => $attendanceCount,
            'recentAttendance' => $recentAttendance,
            'greetingTime' => $greetingTime,
            'schoolConfig' => [
                'name' => self::TEST_MODE_NEARBY_LOCATION ? 'AREA SEKITAR ANDA (MODE TEST — ' . $schoolProfile['name'] . ')' : $schoolProfile['name'],
                'street' => $schoolProfile['address'],
                'address' => self::TEST_MODE_NEARBY_LOCATION
                    ? 'Mode Test Area Sekitar Aktif (Default: ' . $schoolProfile['address'] . ')'
                    : $schoolProfile['address'],
                'lat' => $schoolGps['lat'],
                'lng' => $schoolGps['lng'],
                'radius_m' => $schoolGps['radius_m'],
                'late_cutoff' => substr(self::LATE_CUTOFF_TIME, 0, 5),
                'test_mode_nearby' => self::TEST_MODE_NEARBY_LOCATION,
                'server_time_iso' => $now->toIso8601String(),
                'server_timestamp_ms' => $now->getTimestamp() * 1000,
                'server_time_display' => $now->format('H:i:s'),
            ],
        ]);
    }

    /**
     * Memproses pengajuan absensi siswa dengan alur:
     * 1. Ambil & validasi koordinat GPS terhadap lokasi SMAN Situraja.
     * 2. Ambil waktu dari server (Asia/Jakarta).
     * 3. Tentukan status kehadiran (<= 06:30 Hadir Tepat Waktu, > 06:30 Terlambat).
     * 4. Simpan data presensi ke database.
     */
    public function submitAttendance(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ], [
            'latitude.required' => 'Koordinat lokasi GPS wajib diaktifkan untuk melakukan absensi.',
            'longitude.required' => 'Koordinat lokasi GPS wajib diaktifkan untuk melakukan absensi.',
        ]);

        $user = Auth::user();
        $student = $user->student;

        // 1. Ambil waktu resmi dari server (WIB)
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();

        // Cek apakah sudah melakukan absensi yang sah/menunggu pada hari ini
        $existingToday = $student->submissions()
            ->whereDate('submitted_at', $today)
            ->whereIn('status', ['accepted', 'pending'])
            ->first();

        if ($existingToday) {
            $dupMsg = 'Presensi kehadiran hari ini sudah tercatat di sistem.';
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $dupMsg,
                ], 422);
            }
            return redirect()->route('student.dashboard')->withErrors(['gps' => $dupMsg]);
        }

        // 2. Validasi titik GPS terhadap lokasi SMAN Situraja (atau area sekitar saat mode test aktif)
        $schoolGps = $this->getSchoolGpsConfig();
        $studentLat = (float) $validated['latitude'];
        $studentLng = (float) $validated['longitude'];

        if (self::TEST_MODE_NEARBY_LOCATION && $request->boolean('use_nearby_test')) {
            $distanceMeters = 0.0;
        } else {
            $distanceMeters = $this->calculateDistanceMeters(
                $studentLat,
                $studentLng,
                $schoolGps['lat'],
                $schoolGps['lng']
            );
        }

        if ($distanceMeters > $schoolGps['radius_m']) {
            $roundedDist = (int) round($distanceMeters);
            $maxRadius = (int) round($schoolGps['radius_m']);
            $activeSchoolName = SchoolSetting::schoolProfile()['name'];
            $outMsg = "Lokasi tidak valid / berada di luar area sekolah {$activeSchoolName} (terdeteksi {$roundedDist} meter dari titik sekolah, batas radius {$maxRadius} meter). Tidak bisa melakukan absensi.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $outMsg,
                    'distance_m' => $distanceMeters,
                    'max_radius_m' => $schoolGps['radius_m'],
                ], 422);
            }

            return redirect()->route('student.dashboard')->withErrors(['gps' => $outMsg]);
        }

        // 3. Tentukan status kehadiran berdasarkan waktu server (batas pukul 06.30 WIB)
        $cutoff = Carbon::parse($today . ' ' . self::LATE_CUTOFF_TIME, 'Asia/Jakarta');
        $isLate = $now->gt($cutoff);

        // 4. Siapkan relasi sesi absensi harian & simpan data presensi ke database
        $currentClass = $student->currentClass();
        $classId = $currentClass ? $currentClass->id : (SchoolClass::first()?->id ?? 1);

        $period = AttendancePeriod::where('is_active', true)->first()
            ?? AttendancePeriod::firstOrCreate(
                ['name' => 'Masuk'],
                [
                    'opens_at' => '06:00:00',
                    'closes_at' => '12:00:00',
                    'late_after' => self::LATE_CUTOFF_TIME,
                    'active_days' => [1, 2, 3, 4, 5],
                    'is_active' => true,
                ]
            );

        $session = AttendanceSession::firstOrCreate(
            [
                'attendance_period_id' => $period->id,
                'session_date' => $today,
            ],
            [
                'opens_at' => $today . ' ' . ($period->opens_at ?? '06:00:00'),
                'closes_at' => $today . ' ' . ($period->closes_at ?? '12:00:00'),
                'late_after' => $today . ' ' . self::LATE_CUTOFF_TIME,
                'status' => 'open',
            ]
        );

        $qrCode = ClassQrCode::firstOrCreate(
            [
                'class_id' => $classId,
                'is_active' => true,
            ],
            [
                'token' => Str::random(32),
                'generated_by' => $user->id,
                'generated_at' => $now,
            ]
        );

        $submission = AttendanceSubmission::create([
            'uuid' => (string) Str::uuid(),
            'student_id' => $student->id,
            'class_id' => $classId,
            'attendance_session_id' => $session->id,
            'class_qr_code_id' => $qrCode->id,
            'submitted_at' => $now,
            'latitude' => $studentLat,
            'longitude' => $studentLng,
            'gps_accuracy_m' => isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
            'gps_captured_at_client' => $now,
            'distance_from_school_m' => $distanceMeters,
            'street_name' => self::SCHOOL_STREET,
            'address' => self::SCHOOL_ADDRESS,
            'geofence_flag' => 'inside',
            'attendance_type' => $isLate ? 'terlambat' : 'hadir',
            'is_late' => $isLate,
            'status' => 'accepted',
            'lock_version' => 0,
            'idempotency_key' => hash('sha256', $student->id . '|' . $today . '|' . Str::uuid()),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $statusLabel = $isLate ? 'Terlambat' : 'Hadir (Tepat Waktu)';
        $successMsg = $isLate
            ? "Presensi tercatat pada pukul {$now->format('H:i')} WIB dengan status Terlambat (melewati batas 06.30 WIB)."
            : "Presensi berhasil dicatat pada pukul {$now->format('H:i')} WIB dengan status Hadir (Tepat Waktu).";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'data' => [
                    'id' => $submission->id,
                    'status_kehadiran' => $statusLabel,
                    'is_late' => $isLate,
                    'submitted_at' => $now->format('H:i:s') . ' WIB',
                    'distance_m' => $distanceMeters,
                    'address' => $submission->address,
                ],
            ], 201);
        }

        return redirect()->route('student.dashboard')->with('status', $successMsg);
    }

    /**
     * Memproses pengajuan Izin, Sakit, atau Dispensasi Lomba oleh siswa:
     * - Sakit & Izin: cukup tanggal dan alasan (notes).
     * - Dispensasi Lomba: tanggal, alasan (notes), dan wajib unggah file surat dispensasi.
     */
    public function submitPermission(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'permission_type' => ['required', 'in:sakit,izin,dispensasi'],
            'date' => ['required', 'date'],
            'notes' => ['required', 'string', 'max:500'],
            'dispensation_file' => [
                'required_if:permission_type,dispensasi',
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:5120',
            ],
        ], [
            'permission_type.required' => 'Jenis pengajuan wajib dipilih.',
            'date.required' => 'Tanggal pengajuan izin wajib diisi.',
            'notes.required' => 'Alasan atau keterangan wajib diisi.',
            'dispensation_file.required_if' => 'File surat dispensasi wajib diunggah untuk pengajuan Dispensasi Lomba.',
            'dispensation_file.mimes' => 'File surat dispensasi harus berformat PDF, JPG, JPEG, atau PNG.',
            'dispensation_file.max' => 'Ukuran file surat dispensasi maksimal 5 MB.',
        ]);

        $user = Auth::user();
        $student = $user->student;
        $now = Carbon::now('Asia/Jakarta');
        $targetDate = Carbon::parse($validated['date'], 'Asia/Jakarta')->toDateString();

        $attachmentPath = null;
        if ($validated['permission_type'] === 'dispensasi' && $request->hasFile('dispensation_file')) {
            $file = $request->file('dispensation_file');
            $uploadDir = public_path('uploads/dispensasi');
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $safeName = 'dispensasi_' . $student->nis . '_' . $targetDate . '_' . Str::random(8) . '.' . $ext;
            $file->move($uploadDir, $safeName);
            $attachmentPath = 'uploads/dispensasi/' . $safeName;
        }

        $attendanceType = $validated['permission_type'] === 'sakit' ? 'sakit' : 'izin';
        $finalNotes = $validated['permission_type'] === 'dispensasi'
            ? '[Dispensasi Lomba] ' . trim($validated['notes'])
            : trim($validated['notes']);

        $currentClass = $student->currentClass();
        $classId = $currentClass ? $currentClass->id : (SchoolClass::first()?->id ?? 1);

        $period = AttendancePeriod::where('is_active', true)->first()
            ?? AttendancePeriod::firstOrCreate(
                ['name' => 'Masuk'],
                [
                    'opens_at' => '06:00:00',
                    'closes_at' => '12:00:00',
                    'late_after' => self::LATE_CUTOFF_TIME,
                    'active_days' => [1, 2, 3, 4, 5],
                    'is_active' => true,
                ]
            );

        $session = AttendanceSession::firstOrCreate(
            [
                'attendance_period_id' => $period->id,
                'session_date' => $targetDate,
            ],
            [
                'opens_at' => $targetDate . ' ' . ($period->opens_at ?? '06:00:00'),
                'closes_at' => $targetDate . ' ' . ($period->closes_at ?? '12:00:00'),
                'late_after' => $targetDate . ' ' . self::LATE_CUTOFF_TIME,
                'status' => 'open',
            ]
        );

        $qrCode = ClassQrCode::firstOrCreate(
            [
                'class_id' => $classId,
                'is_active' => true,
            ],
            [
                'token' => Str::random(32),
                'generated_by' => $user->id,
                'generated_at' => $now,
            ]
        );

        $existing = AttendanceSubmission::where('student_id', $student->id)
            ->whereDate('submitted_at', $targetDate)
            ->latest('submitted_at')
            ->first();

        $submittedAt = $targetDate === $now->toDateString()
            ? $now
            : Carbon::parse($targetDate . ' 06:15:00', 'Asia/Jakarta');

        if ($existing) {
            $existing->update([
                'class_id' => $classId,
                'attendance_session_id' => $session->id,
                'attendance_type' => $attendanceType,
                'is_late' => false,
                'status' => 'accepted',
                'notes' => $finalNotes,
                'attachment_path' => $attachmentPath ?? $existing->attachment_path,
                'lock_version' => $existing->lock_version + 1,
            ]);
            $submission = $existing;
        } else {
            $submission = AttendanceSubmission::create([
                'uuid' => (string) Str::uuid(),
                'student_id' => $student->id,
                'class_id' => $classId,
                'attendance_session_id' => $session->id,
                'class_qr_code_id' => $qrCode->id,
                'submitted_at' => $submittedAt,
                'latitude' => self::DEFAULT_LAT,
                'longitude' => self::DEFAULT_LNG,
                'gps_accuracy_m' => null,
                'gps_captured_at_client' => $now,
                'distance_from_school_m' => 0.0,
                'street_name' => self::SCHOOL_STREET,
                'address' => self::SCHOOL_ADDRESS,
                'geofence_flag' => 'inside',
                'attendance_type' => $attendanceType,
                'is_late' => false,
                'status' => 'accepted',
                'notes' => $finalNotes,
                'attachment_path' => $attachmentPath,
                'lock_version' => 0,
                'idempotency_key' => hash('sha256', $student->id . '|' . $targetDate . '|' . Str::uuid()),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        $typeLabels = [
            'sakit' => 'Sakit',
            'izin' => 'Izin Keperluan',
            'dispensasi' => 'Dispensasi Lomba',
        ];
        $formattedDate = Carbon::parse($targetDate, 'Asia/Jakarta')->locale('id')->translatedFormat('d M Y');
        $label = $typeLabels[$validated['permission_type']] ?? 'Izin';
        $msg = "Pengajuan {$label} untuk tanggal {$formattedDate} berhasil dikirim dan tercatat di sistem.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'data' => [
                    'id' => $submission->id,
                    'attendance_type' => $submission->attendance_type,
                    'notes' => $submission->notes,
                    'attachment_path' => $submission->attachment_path,
                ],
            ], 201);
        }

        return redirect()->route('student.dashboard')->with('status', $msg);
    }

    /**
     * Mengambil konfigurasi titik pusat GPS & radius toleransi SMAN Situraja.
     */
    private function getSchoolGpsConfig(): array
    {
        $center = SchoolSetting::get('gps.school_center', [
            'lat' => self::DEFAULT_LAT,
            'lng' => self::DEFAULT_LNG,
        ]);

        if (is_string($center)) {
            $decoded = json_decode($center, true);
            if (is_array($decoded)) {
                $center = $decoded;
            }
        }

        $lat = isset($center['lat']) ? (float) $center['lat'] : self::DEFAULT_LAT;
        $lng = isset($center['lng']) ? (float) $center['lng'] : self::DEFAULT_LNG;
        $radius = (float) SchoolSetting::get('gps.radius_m', self::DEFAULT_RADIUS_M);

        return [
            'lat' => $lat,
            'lng' => $lng,
            'radius_m' => $radius > 0 ? $radius : self::DEFAULT_RADIUS_M,
        ];
    }

    /**
     * Menghitung jarak Haversine dalam satuan meter antara dua koordinat GPS.
     */
    private function calculateDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusM = 6371000.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadiusM * $c, 2);
    }
}
