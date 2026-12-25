<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentWarningLetter extends Model
{
    public const TYPES = [
        'sp_wali_kelas' => 'SP 1 — SP Wali Kelas',
        'sp_kesiswaan' => 'SP 2 — SP Kesiswaan',
        'sp_kepala_sekolah' => 'SP 3 — SP Kepala Sekolah',
    ];

    protected $fillable = [
        'student_id',
        'class_id',
        'sp_type',
        'letter_number',
        'issued_date',
        'summons_date',
        'summons_time',
        'summons_location',
        'reason',
        'evidence_path',
        'status',
        'issued_by',
    ];

    protected $casts = [
        'issued_date' => 'date',
        'summons_date' => 'date',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->sp_type] ?? $this->sp_type;
    }

    public function getTypeBadgeStyleAttribute(): string
    {
        return match ($this->sp_type) {
            'sp_wali_kelas' => 'background:#e0f2fe;color:#075985;',
            'sp_kesiswaan' => 'background:#fef3c7;color:#92400e;',
            'sp_kepala_sekolah' => 'background:#fee2e2;color:#991b1b;',
            default => 'background:#f1f5f9;color:#334155;',
        };
    }

    public function getIssuerDisplayNameAttribute(): string
    {
        return $this->issuer?->teacher?->full_name ?? $this->issuer?->name ?? 'Guru';
    }

    /**
     * Daftar jenis SP yang berwenang diterbitkan/dikelola oleh pengguna berdasarkan role/permission/perwalian.
     *
     * @return array<string, string>
     */
    public static function allowedTypesForUser(User $user): array
    {
        $allowed = [];

        $hasActiveHomeroom = $user->teacher
            ? $user->teacher->homeroomClasses()->where('is_active', true)->exists()
            : false;

        if ($user->hasPermission('warning.issue_sp1') || $user->hasRole('wali_kelas') || $hasActiveHomeroom) {
            $allowed['sp_wali_kelas'] = self::TYPES['sp_wali_kelas'];
        }

        if ($user->hasPermission('warning.issue_sp2') || $user->hasRole('guru_bk') || $user->hasRole('wakasek_kesiswaan')) {
            $allowed['sp_kesiswaan'] = self::TYPES['sp_kesiswaan'];
        }

        if ($user->hasPermission('warning.issue_sp3') || $user->hasRole('kepala_sekolah')) {
            $allowed['sp_kepala_sekolah'] = self::TYPES['sp_kepala_sekolah'];
        }

        return $allowed;
    }

    /**
     * Apakah pengguna berhak membuka halaman daftar Surat Peringatan (SP).
     */
    public static function canUserView(User $user): bool
    {
        return $user->hasPermission('warning.view') || !empty(self::allowedTypesForUser($user));
    }
}
