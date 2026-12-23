<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'nis',
        'nisn',
        'full_name',
        'birth_place',
        'birth_date',
        'gender',
        'status',
    ];

    protected $casts = [
        'birth_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(ClassEnrollment::class);
    }

    public function currentEnrollment(): ?ClassEnrollment
    {
        return $this->enrollments()
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->whereNull('left_at')
            ->latest('enrolled_at')
            ->first();
    }

    public function currentClass(): ?SchoolClass
    {
        return $this->currentEnrollment()?->schoolClass;
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot('relationship', 'is_primary_contact', 'verification_status', 'verified_at', 'notes')
            ->withTimestamps();
    }

    /**
     * Memeriksa apakah siswa memiliki minimal satu akun Orang Tua/Wali aktif yang terhubung.
     */
    public function hasActiveGuardian(): bool
    {
        return $this->guardians()
            ->where('guardians.is_active', true)
            ->where(function ($query) {
                $query->whereNull('guardians.user_id')
                    ->orWhereHas('user', fn ($u) => $u->where('is_active', true));
            })
            ->exists();
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AttendanceSubmission::class);
    }

    public function violations(): HasMany
    {
        return $this->hasMany(StudentViolation::class);
    }

    public function warningLetters(): HasMany
    {
        return $this->hasMany(StudentWarningLetter::class);
    }

    public function classOfficers(): HasMany
    {
        return $this->hasMany(ClassOfficer::class);
    }

    /**
     * Mengambil kelas aktif yang dipegang siswa sebagai PJ Kelas (jika ada).
     */
    public function managedClass(): ?SchoolClass
    {
        $officer = $this->classOfficers()
            ->where('position', 'pj_kelas')
            ->whereHas('schoolClass', fn ($q) => $q->where('is_active', true))
            ->with('schoolClass.academicYear')
            ->first();

        return $officer?->schoolClass;
    }
}
