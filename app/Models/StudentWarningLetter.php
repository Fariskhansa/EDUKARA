<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentWarningLetter extends Model
{
    public const TYPES = [
        'sp_wali_kelas' => 'SP Wali Kelas',
        'sp_bk' => 'SP BK',
        'sp_kesiswaan' => 'SP Kesiswaan',
        'sp_kepala_sekolah' => 'SP Kepala Sekolah',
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
            'sp_bk' => 'background:#ede9fe;color:#5b21b6;',
            'sp_kesiswaan' => 'background:#fef3c7;color:#92400e;',
            'sp_kepala_sekolah' => 'background:#fee2e2;color:#991b1b;',
            default => 'background:#f1f5f9;color:#334155;',
        };
    }

    public function getIssuerDisplayNameAttribute(): string
    {
        return $this->issuer?->teacher?->full_name ?? $this->issuer?->name ?? 'Guru';
    }
}
